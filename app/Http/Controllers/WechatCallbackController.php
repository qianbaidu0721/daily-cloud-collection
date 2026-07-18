<?php

namespace App\Http\Controllers;

use App\Models\Cloud;
use App\Services\WechatService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

class WechatCallbackController extends Controller
{
    public function __construct(
        private readonly WechatService $wechatService
    ) {}

    /**
     * 微信消息推送：GET 校验 / POST 事件（含 wxa_media_check）
     */
    public function __invoke(Request $request): Response
    {
        $signature = (string) $request->query('signature', '');
        $timestamp = (string) $request->query('timestamp', '');
        $nonce = (string) $request->query('nonce', '');
        $echostr = (string) $request->query('echostr', '');

        // 浏览器直接打开（无微信校验参数）→ 健康探测，不视为失败
        if ($signature === '' && $timestamp === '' && $nonce === '' && $echostr === '') {
            $token = trim((string) config('wechat.msg_token', ''));

            $lines = [
                'wechat callback ok',
                'token_configured='.($token !== '' ? 'yes' : 'no'),
                'token_length='.strlen($token),
                'app_id_configured='.(filled(config('wechat.app_id')) ? 'yes' : 'no'),
            ];

            return response(implode("\n", $lines), 200)
                ->header('Content-Type', 'text/plain; charset=utf-8');
        }

        if (! $this->wechatService->verifySignature($signature, $timestamp, $nonce)) {
            Log::warning('WeChat callback signature invalid', [
                'has_token' => filled(config('wechat.msg_token')),
                'has_signature' => $signature !== '',
                'method' => $request->method(),
            ]);

            return response('invalid signature', 403)
                ->header('Content-Type', 'text/plain; charset=utf-8');
        }

        if ($request->isMethod('GET')) {
            // 微信要求原样返回 echostr 明文，不要包 JSON
            return response($echostr, 200)
                ->header('Content-Type', 'text/plain; charset=utf-8');
        }

        $payload = $this->parsePayload($request);

        if ($payload !== null) {
            $this->handleEvent($payload);
        }

        return response('success', 200)
            ->header('Content-Type', 'text/plain; charset=utf-8');
    }

    /**
     * @return array<string, mixed>|null
     */
    private function parsePayload(Request $request): ?array
    {
        $json = $request->json()->all();
        if ($json !== []) {
            return $json;
        }

        $raw = $request->getContent();
        if ($raw === '') {
            return null;
        }

        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            return $decoded;
        }

        // 兼容 XML 明文模式
        $prev = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($raw, 'SimpleXMLElement', LIBXML_NOCDATA);
        libxml_use_internal_errors($prev);

        if ($xml === false) {
            Log::warning('WeChat callback payload parse failed', [
                'body' => mb_substr($raw, 0, 300),
            ]);

            return null;
        }

        $array = json_decode(json_encode($xml, JSON_UNESCAPED_UNICODE), true);

        return is_array($array) ? $array : null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function handleEvent(array $payload): void
    {
        $event = strtolower((string) ($payload['Event'] ?? $payload['event'] ?? ''));

        if ($event !== 'wxa_media_check') {
            return;
        }

        $traceId = (string) ($payload['trace_id'] ?? $payload['traceId'] ?? '');
        if ($traceId === '') {
            return;
        }

        $suggest = strtolower((string) data_get($payload, 'result.suggest', 'pass'));
        $label = data_get($payload, 'result.label');

        $cloud = Cloud::query()->where('sec_check_trace_id', $traceId)->first();

        if ($cloud === null) {
            Log::info('WeChat media check callback cloud not found', [
                'trace_id' => $traceId,
                'suggest' => $suggest,
            ]);

            return;
        }

        $status = match ($suggest) {
            'risky' => 'risky',
            'review' => 'review',
            default => 'pass',
        };

        $updates = [
            'sec_check_status' => $status,
            'sec_check_label' => is_numeric($label) ? (int) $label : null,
        ];

        // 违规内容取消公开，避免出现在广场
        if (in_array($status, ['risky', 'review'], true) && $cloud->is_public) {
            $updates['is_public'] = false;
        }

        $cloud->update($updates);

        // 严重违规可删除图片文件（仍保留记录便于用户查看提示）
        if ($status === 'risky') {
            Log::warning('Cloud image marked risky by WeChat', [
                'cloud_id' => $cloud->id,
                'trace_id' => $traceId,
                'label' => $label,
            ]);
        }
    }
}
