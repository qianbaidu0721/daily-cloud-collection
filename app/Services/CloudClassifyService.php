<?php

namespace App\Services;

use App\Models\CloudType;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class CloudClassifyService
{
    public function __construct(
        private readonly AiModelConfigService $aiModelConfigService
    ) {}

    /**
     * 使用后台选定的视觉模型识别云型。
     *
     * @return array{
     *     cloud_type: string,
     *     code: string,
     *     confidence: float,
     *     candidates: list<array{cloud_type: string, code: string, confidence: float}>,
     *     hint: string|null,
     *     source: string
     * }
     */
    public function classify(UploadedFile $image): array
    {
        $types = CloudType::query()
            ->where('is_active', true)
            ->orderBy('sort')
            ->get(['name', 'code', 'description']);

        if ($types->isEmpty()) {
            return $this->fallbackResult('未配置可用云类型');
        }

        $aiConfig = $this->aiModelConfigService->current();
        $apiKey = $aiConfig['api_key'];

        if (blank($apiKey)) {
            Log::warning('AI model API key not configured, skip cloud classify', [
                'provider' => $aiConfig['provider'],
                'model' => $aiConfig['model'],
            ]);

            return $this->fallbackResult('未配置识别服务');
        }

        $typeCatalog = $types->map(fn (CloudType $t): string => sprintf(
            '- code=%s, name=%s, desc=%s',
            $t->code,
            $t->name,
            $t->description ?: '无'
        ))->implode("\n");

        $allowedCodes = $types->pluck('code')->all();
        $codeToName = $types->pluck('name', 'code')->all();

        $mime = $image->getMimeType() ?: 'image/jpeg';
        $base64 = base64_encode((string) file_get_contents($image->getRealPath()));
        $dataUrl = 'data:'.$mime.';base64,'.$base64;

        $prompt = <<<PROMPT
你是气象云图分类助手。请根据图片判断主要云型，只能从下列 code 中选择一个：

{$typeCatalog}

规则：
1. 只输出一个 JSON 对象，不要 markdown，不要其它文字
2. JSON 字段：
   - code: 上述 code 之一（字符串）
   - confidence: 0~1 的小数，表示把握
   - hint: 不超过 20 字的中文说明（可为空字符串）
   - candidates: 最多 2 个备选，每项含 code 与 confidence
3. 看不清、非天空、多云混杂难以判断时，code 用 other，并降低 confidence
PROMPT;

        $payload = [
            'model' => $aiConfig['model'],
            'messages' => [
                [
                    'role' => 'user',
                    'content' => [
                        [
                            'type' => 'image_url',
                            'image_url' => ['url' => $dataUrl],
                        ],
                        [
                            'type' => 'text',
                            'text' => $prompt,
                        ],
                    ],
                ],
            ],
        ];
        if ($aiConfig['provider'] === 'dashscope') {
            $payload['enable_thinking'] = (bool) config('dashscope.enable_thinking', false);
        }

        try {
            $response = Http::withToken($apiKey)
                ->timeout((int) config('dashscope.timeout', 30))
                ->acceptJson()
                ->withoutRedirecting()
                ->post(rtrim($aiConfig['base_url'], '/').'/chat/completions', $payload);
        } catch (ConnectionException $e) {
            Log::warning('AI model classify connection failed', [
                'provider' => $aiConfig['provider'],
                'model' => $aiConfig['model'],
                'exception_type' => get_class($e),
            ]);

            return $this->fallbackResult('识别服务连接失败');
        }

        if (! $response->successful()) {
            Log::warning('AI model classify request failed', [
                'provider' => $aiConfig['provider'],
                'model' => $aiConfig['model'],
                'status' => $response->status(),
            ]);

            return $this->fallbackResult('识别服务暂时不可用');
        }

        $content = data_get($response->json(), 'choices.0.message.content');

        if (is_array($content)) {
            $textParts = [];
            foreach ($content as $part) {
                if (is_string($part)) {
                    $textParts[] = $part;
                } elseif (is_array($part) && isset($part['text'])) {
                    $textParts[] = (string) $part['text'];
                }
            }
            $content = implode('', $textParts);
        }

        if (! is_string($content) || trim($content) === '') {
            Log::warning('AI model classify empty content', [
                'provider' => $aiConfig['provider'],
                'model' => $aiConfig['model'],
            ]);

            return $this->fallbackResult('识别结果为空');
        }

        $parsed = $this->parseModelJson($content);

        if ($parsed === null) {
            Log::warning('AI model classify JSON parse failed', [
                'provider' => $aiConfig['provider'],
                'model' => $aiConfig['model'],
            ]);

            return $this->fallbackResult('识别结果解析失败');
        }

        $code = strtolower(trim((string) ($parsed['code'] ?? '')));

        if (! in_array($code, $allowedCodes, true)) {
            $code = 'other';
            if (! isset($codeToName[$code])) {
                $first = $types->first();
                $code = (string) $first->code;
            }
        }

        $confidence = $this->normalizeConfidence($parsed['confidence'] ?? 0.5);
        $hint = trim((string) ($parsed['hint'] ?? ''));
        if (mb_strlen($hint) > 40) {
            $hint = mb_substr($hint, 0, 40);
        }

        $candidates = [];
        $rawCandidates = $parsed['candidates'] ?? [];
        if (is_array($rawCandidates)) {
            foreach ($rawCandidates as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $cCode = strtolower(trim((string) ($item['code'] ?? '')));
                if (! in_array($cCode, $allowedCodes, true) || ! isset($codeToName[$cCode])) {
                    continue;
                }
                $candidates[] = [
                    'cloud_type' => $codeToName[$cCode],
                    'code' => $cCode,
                    'confidence' => $this->normalizeConfidence($item['confidence'] ?? 0),
                ];
                if (count($candidates) >= 2) {
                    break;
                }
            }
        }

        $primary = [
            'cloud_type' => $codeToName[$code],
            'code' => $code,
            'confidence' => $confidence,
        ];

        if ($candidates === [] || ($candidates[0]['code'] ?? '') !== $code) {
            array_unshift($candidates, $primary);
            $candidates = array_slice($candidates, 0, 2);
        }

        return [
            'cloud_type' => $primary['cloud_type'],
            'code' => $primary['code'],
            'confidence' => $primary['confidence'],
            'candidates' => $candidates,
            'hint' => $hint !== '' ? $hint : null,
            'source' => 'auto',
            'threshold' => (float) config('dashscope.confidence_threshold', 0.7),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function parseModelJson(string $content): ?array
    {
        $text = trim($content);
        $text = preg_replace('/^```(?:json)?\s*/i', '', $text) ?? $text;
        $text = preg_replace('/\s*```$/', '', $text) ?? $text;
        $text = trim($text);

        if (preg_match('/\{.*\}/s', $text, $matches)) {
            $text = $matches[0];
        }

        $decoded = json_decode($text, true);

        return is_array($decoded) ? $decoded : null;
    }

    private function normalizeConfidence(mixed $value): float
    {
        if (! is_numeric($value)) {
            return 0.5;
        }

        $n = (float) $value;
        if ($n > 1 && $n <= 100) {
            $n = $n / 100;
        }

        return round(max(0, min(1, $n)), 4);
    }

    /**
     * @return array{
     *     cloud_type: string,
     *     code: string,
     *     confidence: float,
     *     candidates: list<array{cloud_type: string, code: string, confidence: float}>,
     *     hint: string|null,
     *     source: string,
     *     threshold: float
     * }
     */
    private function fallbackResult(string $hint): array
    {
        $other = CloudType::query()
            ->where('is_active', true)
            ->where('code', 'other')
            ->first();

        if ($other === null) {
            $other = CloudType::query()
                ->where('is_active', true)
                ->orderBy('sort')
                ->first();
        }

        $name = $other?->name ?? '其他';
        $code = $other?->code ?? 'other';

        return [
            'cloud_type' => $name,
            'code' => $code,
            'confidence' => 0.0,
            'candidates' => [
                [
                    'cloud_type' => $name,
                    'code' => $code,
                    'confidence' => 0.0,
                ],
            ],
            'hint' => $hint,
            'source' => 'fallback',
            'threshold' => (float) config('dashscope.confidence_threshold', 0.7),
        ];
    }
}
