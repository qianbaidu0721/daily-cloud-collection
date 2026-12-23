<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Concerns\ApiResponse;
use App\Http\Requests\CloudClassifyRequest;
use App\Http\Requests\CloudUploadRequest;
use App\Models\Cloud;
use App\Models\User;
use App\Services\CloudCardService;
use App\Services\CloudClassifyService;
use App\Services\LocationService;
use App\Services\WechatContentSecurityService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class CloudController extends Controller
{
    use ApiResponse;

    private const MOOD_LABELS = [1 => 'emo', 2 => '一般', 3 => '平静', 4 => '开心', 5 => '超开心'];

    public function __construct(
        private readonly LocationService $locationService,
        private readonly CloudCardService $cloudCardService,
        private readonly CloudClassifyService $cloudClassifyService,
        private readonly WechatContentSecurityService $contentSecurityService
    ) {}

    /**
     * 使用管理后台配置的视觉模型识别云型。
     */
    public function classify(CloudClassifyRequest $request): JsonResponse
    {
        /** @var UploadedFile $image */
        $image = $request->file('image');

        try {
            $result = $this->cloudClassifyService->classify($image);
        } catch (\Throwable $e) {
            Log::error('Cloud classify unexpected error', [
                'user_id' => $request->user()?->id,
                'message' => $e->getMessage(),
            ]);

            return $this->error('识别失败，请稍后重试或手动选择', 5003, 500);
        }

        return $this->success($result, '识别完成');
    }

    /**
     * 上传云朵图片并保存记录
     *
     * @param  CloudUploadRequest  $request
     * @return JsonResponse
     */
    public function upload(CloudUploadRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $collectDate = $request->input('collect_date');

        if (Cloud::where('user_id', $user->id)->whereDate('collect_date', $collectDate)->exists()) {
            return $this->error('今天已经收集过云朵啦，明天再来吧~', 4001);
        }

        $note = trim((string) $request->input('note', ''));
        if ($note !== '') {
            $textCheck = $this->contentSecurityService->checkText($note, (string) $user->openid);
            if (! $textCheck['ok']) {
                return $this->error(
                    $textCheck['message'] ?? '备注含有敏感内容，请修改后再提交',
                    4004
                );
            }
        }

        $makePublic = config('features.social_enabled', true) && $request->boolean('is_public');
        $caption = $makePublic ? $this->normalizePublicCaption($request->input('public_caption')) : null;
        if ($caption !== null && ($failure = $this->checkPublicCaption($caption, $user))) {
            return $failure;
        }
        $publicMood = $makePublic && $request->filled('public_mood') ? $request->integer('public_mood') : null;

        $this->ensurePublicStorageReady();

        /** @var UploadedFile $image */
        $image = $request->file('image');
        $date = Carbon::createFromFormat('Y-m-d', $collectDate);
        $directory = sprintf(
            'clouds/%s/%s/%s',
            $date->format('Y'),
            $date->format('m'),
            $date->format('d')
        );

        Storage::disk('public')->makeDirectory($directory);

        $extension = strtolower($image->getClientOriginalExtension() ?: $image->guessExtension() ?: 'jpg');
        $filename = sprintf('%s_%s.%s', $user->id, Str::random(8), $extension);
        $relativePath = $directory.'/'.$filename;

        $storedPath = Storage::disk('public')->putFileAs($directory, $image, $filename);

        if ($storedPath === false) {
            Log::error('Cloud image storage failed', [
                'user_id' => $user->id,
                'path' => $relativePath,
            ]);

            return $this->error('图片存储失败，请稍后重试', 5001, 500);
        }

        try {
            $locationCity = $this->resolveLocationCity($request);

            $cloud = DB::transaction(function () use ($user, $request, $relativePath, $collectDate, $locationCity, $note, $makePublic, $caption, $publicMood): Cloud {
                $payload = [
                    'user_id' => $user->id,
                    'image_path' => $relativePath,
                    'mood' => (int) $request->input('mood'),
                    'mood_label' => $request->input('mood_label'),
                    'location_city' => $locationCity,
                    'location_lat' => $request->input('location_lat'),
                    'location_lng' => $request->input('location_lng'),
                    'note' => $note !== '' ? $note : null,
                    'cloud_type' => $request->input('cloud_type'),
                    'collect_date' => $collectDate,
                    'is_public' => $makePublic,
                ];

                if ($caption !== null) {
                    $payload['public_caption'] = $caption;
                }
                if ($publicMood !== null) {
                    $payload['public_mood'] = $publicMood;
                }

                if (Schema::hasColumn('clouds', 'cloud_type_source')) {
                    $payload['cloud_type_source'] = $request->input('cloud_type_source');
                    $payload['cloud_type_confidence'] = $request->input('cloud_type_confidence');
                }

                if ($this->hasSecCheckColumn()) {
                    $payload['sec_check_status'] = $this->contentSecurityService->enabled()
                        ? 'pending'
                        : 'skipped';
                }

                $cloud = Cloud::create($payload);

                $user->increment('total_days');

                return $cloud;
            });
        } catch (QueryException $e) {
            Storage::disk('public')->delete($relativePath);

            if ($this->isDuplicateEntryException($e)) {
                return $this->error('今天已经收集过云朵啦，明天再来吧~', 4001);
            }

            Log::error('Cloud record creation failed', [
                'user_id' => $user->id,
                'message' => $e->getMessage(),
            ]);

            return $this->error('保存失败，请稍后重试', 5002, 500);
        } catch (\Throwable $e) {
            Storage::disk('public')->delete($relativePath);

            Log::error('Cloud upload unexpected error', [
                'user_id' => $user->id,
                'message' => $e->getMessage(),
            ]);

            return $this->error('保存失败，请稍后重试', 5002, 500);
        }

        $this->dispatchMediaSecCheck($cloud->fresh(), $user);

        return $this->success(
            $this->formatCloud($cloud->fresh()),
            '收集成功！☁️'
        );
    }

    /**
     * 查询今日是否已上传云朵
     *
     * @param  Request  $request
     * @return JsonResponse
     */
    public function today(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $today = Carbon::today()->format('Y-m-d');

        $cloud = Cloud::where('user_id', $user->id)
            ->whereDate('collect_date', $today)
            ->first();

        return $this->success([
            'uploaded' => $cloud !== null,
            'collect_date' => $today,
            'cloud' => $cloud ? $this->formatCloud($cloud) : null,
        ]);
    }

    /**
     * 获取用户云朵列表（分页，15 条/页，按日期倒序）
     *
     * @param  Request  $request
     * @return JsonResponse
     */
    public function listClouds(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $paginator = Cloud::where('user_id', $user->id)
            ->orderByDesc('collect_date')
            ->orderByDesc('id')
            ->paginate(15);

        $items = collect($paginator->items())
            ->map(fn (Cloud $cloud): array => $this->formatCloud($cloud))
            ->values()
            ->all();

        return $this->success([
            'items' => $items,
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    /**
     * 获取指定月份的云朵日历数据
     *
     * @param  Request  $request
     * @return JsonResponse
     */
    public function calendar(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $year = (int) $request->query('year', now()->year);
        $month = (int) $request->query('month', now()->month);

        if ($year < 1970 || $year > 2100 || $month < 1 || $month > 12) {
            return $this->error('年月参数无效', 40010);
        }

        $start = Carbon::create($year, $month, 1)->startOfDay();
        $end = $start->copy()->endOfMonth();

        $clouds = Cloud::where('user_id', $user->id)
            ->whereBetween('collect_date', [$start->toDateString(), $end->toDateString()])
            ->orderBy('collect_date')
            ->get();

        $records = [];
        foreach ($clouds as $cloud) {
            $dateKey = $cloud->collect_date->format('Y-m-d');
            $records[$dateKey] = $this->formatCloud($cloud);
        }

        return $this->success([
            'year' => $year,
            'month' => $month,
            'total_days' => count($records),
            'records' => $records,
        ]);
    }

    /**
     * 查看单条云朵详情
     *
     * @param  Request  $request
     * @param  int  $id
     * @return JsonResponse
     */
    public function detail(Request $request, int $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $cloud = Cloud::where('user_id', $user->id)->where('id', $id)->first();

        if ($cloud === null) {
            return $this->error('云朵记录不存在', 40401, 404);
        }

        return $this->success($this->formatCloud($cloud));
    }

    /**
     * 生成云朵分享卡片图片
     */
    public function generateCard(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'cloud_id' => ['required', 'integer', 'min:1'],
            'force' => ['nullable', 'boolean'],
        ]);

        $cloud = Cloud::where('user_id', $user->id)
            ->where('id', $validated['cloud_id'])
            ->first();

        if ($cloud === null) {
            return $this->error('云朵记录不存在', 40401, 404);
        }

        try {
            $this->ensurePublicStorageReady();
            Storage::disk('public')->makeDirectory('clouds/cards/'.$user->id);

            $relativePath = $this->cloudCardService->generate(
                $cloud,
                (bool) ($validated['force'] ?? false)
            );

            return $this->success([
                'cloud_id' => $cloud->id,
                'card_path' => $relativePath,
                'card_url' => Storage::disk('public')->url($relativePath).'?v='.(int) config('cloud.card_version', 1),
            ], '卡片生成成功');
        } catch (\Throwable $e) {
            Log::error('Cloud card generation failed', [
                'cloud_id' => $cloud->id,
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);

            return $this->error('卡片生成失败，请稍后重试', 5002, 500);
        }
    }

    /**
     * 广场：共享云朵列表（分页）
     */
    public function publicPlaza(Request $request): JsonResponse
    {
        $validated = $request->validate(['mood' => ['sometimes', 'integer', 'between:1,5']]);

        try {
            $query = $this->plazaQuery();
            if (isset($validated['mood'])) {
                $mood = (int) $validated['mood'];
                $query->where(fn (Builder $query) => $query->where('public_mood', $mood)
                    ->orWhere(fn (Builder $query) => $query->whereNull('public_mood')->where('mood', $mood)));
            }

            $paginator = $query
                ->orderByDesc('collect_date')
                ->orderByDesc('id')
                ->paginate(15);

            $items = collect($paginator->items())
                ->map(fn (Cloud $cloud): array => $this->formatPublicCloud($cloud))
                ->values()
                ->all();

            return $this->success([
                'items' => $items,
                'pagination' => [
                    'current_page' => $paginator->currentPage(),
                    'last_page' => $paginator->lastPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                ],
            ]);
        } catch (QueryException $e) {
            Log::error('Plaza list query failed', ['message' => $e->getMessage()]);

            return $this->error(
                '广场加载失败，请确认已执行数据库迁移（php artisan migrate）',
                5003,
                500
            );
        } catch (\Throwable $e) {
            Log::error('Plaza list failed', ['message' => $e->getMessage()]);

            return $this->error('广场加载失败，请稍后重试', 5003, 500);
        }
    }

    /**
     * 广场：共享云朵详情（只读，不含备注）
     */
    public function publicDetail(Request $request, int $id): JsonResponse
    {
        try {
            $cloud = $this->plazaQuery()
                ->where('id', $id)
                ->first();
        } catch (QueryException $e) {
            Log::error('Plaza detail query failed', ['message' => $e->getMessage()]);

            return $this->error(
                '广场加载失败，请确认已执行数据库迁移（php artisan migrate）',
                5003,
                500
            );
        }

        if ($cloud === null) {
            return $this->error('云朵不存在或未共享', 40401, 404);
        }

        return $this->success($this->formatPublicCloud($cloud));
    }

    /**
     * 切换单条云朵共享状态
     */
    public function updateVisibility(Request $request, int $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'is_public' => ['required', 'boolean'],
            'public_caption' => ['sometimes', 'nullable', 'string', 'max:160'],
            'public_mood' => ['sometimes', 'nullable', 'integer', 'between:1,5'],
        ], [
            'public_caption.max' => '广场简介不能超过 160 字',
            'public_mood.between' => '请选择有效的广场心情',
        ]);

        $cloud = Cloud::where('user_id', $user->id)->where('id', $id)->first();

        if ($cloud === null) {
            return $this->error('云朵记录不存在', 40401, 404);
        }

        $makePublic = (bool) $validated['is_public'];

        if (
            $makePublic
            && $this->hasSecCheckColumn()
            && in_array((string) $cloud->sec_check_status, ['risky', 'review'], true)
        ) {
            return $this->error('内容未通过安全审核，无法共享到广场', 4005);
        }

        $changes = ['is_public' => $makePublic];
        if ($makePublic && array_key_exists('public_caption', $validated)) {
            $caption = $this->normalizePublicCaption($validated['public_caption']);
            if ($caption !== null && $caption !== $cloud->public_caption && ($failure = $this->checkPublicCaption($caption, $user))) {
                return $failure;
            }
            $changes['public_caption'] = $caption;
        }
        if ($makePublic && array_key_exists('public_mood', $validated)) {
            $changes['public_mood'] = $validated['public_mood'];
        }

        $cloud->update($changes);

        return $this->success(
            $this->formatCloud($cloud->fresh()),
            $cloud->is_public
                ? ($cloud->sec_check_status === 'pending' ? '已提交，照片审核通过后将在广场显示' : '广场分享已保存')
                : '已设为仅自己可见'
        );
    }

    /**
     * 一键将本人全部私有云朵设为共享
     */
    public function batchShare(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $request->validate([
            'scope' => ['required', 'in:all'],
        ]);

        $query = Cloud::where('user_id', $user->id)->where('is_public', false);

        if ($this->hasSecCheckColumn()) {
            $query->whereNotIn('sec_check_status', ['risky', 'review']);
        }

        $updatedCount = $query->update(['is_public' => true]);

        return $this->success(
            ['updated_count' => $updatedCount],
            $updatedCount > 0 ? "已共享 {$updatedCount} 朵云" : '没有可共享的私有云朵'
        );
    }

    /**
     * 广场可见云朵查询（兼容未迁移 sec_check 字段的环境）
     */
    private function plazaQuery(): Builder
    {
        $query = Cloud::query()->where('is_public', true);

        if ($this->hasSecCheckColumn()) {
            $query->whereIn('sec_check_status', ['pass', 'skipped']);
        }

        return $query;
    }

    private function normalizePublicCaption(?string $caption): ?string
    {
        $value = trim($caption ?? '');

        return $value === '' ? null : $value;
    }

    private function checkPublicCaption(string $caption, User $user): ?JsonResponse
    {
        $check = $this->contentSecurityService->checkText($caption, (string) $user->openid, 4);
        if ($check['ok'] && $check['suggest'] === 'pass') {
            return null;
        }

        return match ($check['suggest']) {
            'review', 'risky' => $this->error('广场简介未通过内容审核，请修改后重试', 4004),
            default => $this->error('暂时无法审核广场简介，请稍后重试，也可以先不填写', 50301, 503),
        };
    }

    private function hasSecCheckColumn(): bool
    {
        static $ready = null;

        if ($ready === null) {
            try {
                $ready = Schema::hasColumn('clouds', 'sec_check_status');
            } catch (\Throwable) {
                $ready = false;
            }
        }

        return $ready;
    }

    /**
     * 格式化云朵记录输出（本人可见，含私有字段）
     */
    private function formatCloud(Cloud $cloud): array
    {
        $collectDate = $cloud->collect_date;

        return [
            'id' => $cloud->id,
            'image_path' => $cloud->image_path,
            'image_url' => Storage::disk('public')->url($cloud->image_path),
            'mood' => $cloud->mood,
            'mood_label' => $cloud->mood_label,
            'location_city' => $cloud->location_city,
            'location_lat' => $cloud->location_lat,
            'location_lng' => $cloud->location_lng,
            'note' => $cloud->note,
            'public_caption' => $cloud->public_caption,
            'public_mood' => $cloud->public_mood,
            'cloud_type' => $cloud->cloud_type,
            'cloud_type_source' => $cloud->cloud_type_source,
            'cloud_type_confidence' => $cloud->cloud_type_confidence !== null
                ? (float) $cloud->cloud_type_confidence
                : null,
            'sec_check_status' => $cloud->sec_check_status ?? 'skipped',
            'collect_date' => $collectDate
                ? (is_string($collectDate) ? $collectDate : $collectDate->format('Y-m-d'))
                : null,
            'is_public' => (bool) $cloud->is_public,
            'created_at' => $cloud->created_at?->toDateTimeString(),
            'updated_at' => $cloud->updated_at?->toDateTimeString(),
        ];
    }

    /**
     * 格式化广场云朵（匿名，不含备注与坐标）
     *
     * @return array<string, mixed>
     */
    private function formatPublicCloud(Cloud $cloud): array
    {
        $collectDate = $cloud->collect_date;
        $mood = $cloud->public_mood ?? $cloud->mood;

        return [
            'id' => $cloud->id,
            'image_url' => Storage::disk('public')->url($cloud->image_path),
            'mood' => $mood,
            'mood_label' => self::MOOD_LABELS[$mood] ?? null,
            'public_caption' => $cloud->public_caption,
            'location_city' => $cloud->location_city,
            'cloud_type' => $cloud->cloud_type,
            'collect_date' => $collectDate
                ? (is_string($collectDate) ? $collectDate : $collectDate->format('Y-m-d'))
                : null,
            'author_label' => '某位云友',
        ];
    }

    /**
     * 提交图片异步内容安全检测
     */
    private function dispatchMediaSecCheck(Cloud $cloud, User $user): void
    {
        if (! $this->hasSecCheckColumn() || ! $this->contentSecurityService->enabled()) {
            return;
        }

        $path = Storage::disk('public')->url($cloud->image_path);
        $imageUrl = str_starts_with($path, 'http') ? $path : url($path);

        $result = $this->contentSecurityService->checkMediaAsync(
            $imageUrl,
            (string) $user->openid,
            2
        );

        if (! $result['ok'] || blank($result['trace_id'])) {
            Log::warning('Cloud media sec check submit failed', [
                'cloud_id' => $cloud->id,
                'message' => $result['message'],
            ]);

            return;
        }

        $cloud->update([
            'sec_check_trace_id' => $result['trace_id'],
            'sec_check_status' => 'pending',
        ]);
    }

    /**
     * 确保 public 存储目录存在
     */
    private function ensurePublicStorageReady(): void
    {
        $publicRoot = storage_path('app/public');

        if (! is_dir($publicRoot)) {
            mkdir($publicRoot, 0755, true);
        }

        Storage::disk('public')->makeDirectory('clouds');
        Storage::disk('public')->makeDirectory('clouds/cards');

        $cardsRoot = storage_path('app/public/clouds/cards');
        if (! is_dir($cardsRoot)) {
            mkdir($cardsRoot, 0755, true);
        }
    }

    /**
     * 判断是否为唯一约束冲突异常
     */
    private function isDuplicateEntryException(QueryException $e): bool
    {
        return str_contains($e->getMessage(), 'Duplicate entry')
            || $e->getCode() === '23000';
    }

    /**
     * 解析 location_city：前端未传时根据经纬度逆解析
     */
    private function resolveLocationCity(CloudUploadRequest $request): ?string
    {
        $locationCity = $request->input('location_city');

        if (filled($locationCity)) {
            return $locationCity;
        }

        if (! $request->filled('location_lat') || ! $request->filled('location_lng')) {
            return null;
        }

        return $this->locationService->resolveCityName(
            (float) $request->input('location_lat'),
            (float) $request->input('location_lng')
        );
    }
}
