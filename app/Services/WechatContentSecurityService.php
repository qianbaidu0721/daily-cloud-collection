<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use RuntimeException;

class WechatContentSecurityService
{
    public function __construct(
        private readonly WechatService $wechatService
    ) {}

    public function enabled(): bool
    {
        return (bool) config('wechat.sec_check_enabled', true)
            && filled(config('wechat.app_id'))
            && filled(config('wechat.secret'));
    }

    /**
     * 文本内容安全识别（同步）
     *
     * @see https://developers.weixin.qq.com/miniprogram/dev/server/API/sec-center/sec-check/api_msgseccheck.html
     *
     * @return array{ok: bool, suggest: string, label: int|null, trace_id: string|null, message: string|null}
     */
    public function checkText(string $content, string $openid, ?int $scene = null): array
    {
        $content = trim($content);

        if ($content === '') {
            return [
                'ok' => true,
                'suggest' => 'pass',
                'label' => 100,
                'trace_id' => null,
                'message' => null,
            ];
        }

        if (! $this->enabled()) {
            return [
                'ok' => true,
                'suggest' => 'skipped',
                'label' => null,
                'trace_id' => null,
                'message' => null,
            ];
        }

        $scene = $scene ?? (int) config('wechat.sec_check_scene', 4);

        try {
            $data = $this->wechatService->postJson('/wxa/msg_sec_check', [
                'content' => mb_substr($content, 0, 2500),
                'version' => 2,
                'scene' => $scene,
                'openid' => $openid,
            ]);
        } catch (RuntimeException $e) {
            Log::warning('WeChat msgSecCheck failed', ['message' => $e->getMessage()]);

            return [
                'ok' => false,
                'suggest' => 'error',
                'label' => null,
                'trace_id' => null,
                'message' => '内容安全检测暂时不可用，请稍后重试',
            ];
        }

        $errcode = (int) ($data['errcode'] ?? -1);

        if ($errcode !== 0) {
            Log::warning('WeChat msgSecCheck error', [
                'errcode' => $errcode,
                'errmsg' => $data['errmsg'] ?? null,
            ]);

            return [
                'ok' => false,
                'suggest' => 'error',
                'label' => null,
                'trace_id' => $data['trace_id'] ?? null,
                'message' => $this->mapTextError($errcode),
            ];
        }

        $suggest = strtolower((string) data_get($data, 'result.suggest', 'error'));
        $label = data_get($data, 'result.label');

        return [
            'ok' => $suggest === 'pass',
            'suggest' => $suggest,
            'label' => is_numeric($label) ? (int) $label : null,
            'trace_id' => isset($data['trace_id']) ? (string) $data['trace_id'] : null,
            'message' => $suggest === 'pass' ? null : '备注含有敏感内容，请修改后再提交',
        ];
    }

    /**
     * 多媒体内容安全识别（异步），返回 trace_id
     *
     * @see https://developers.weixin.qq.com/miniprogram/dev/server/API/sec-center/sec-check/api_mediacheckasync.html
     *
     * @return array{ok: bool, trace_id: string|null, message: string|null}
     */
    public function checkMediaAsync(string $mediaUrl, string $openid, int $mediaType = 2, ?int $scene = null): array
    {
        if (! $this->enabled()) {
            return [
                'ok' => true,
                'trace_id' => null,
                'message' => null,
            ];
        }

        $scene = $scene ?? (int) config('wechat.sec_check_scene', 4);

        try {
            $data = $this->wechatService->postJson('/wxa/media_check_async', [
                'media_url' => $mediaUrl,
                'media_type' => $mediaType,
                'version' => 2,
                'scene' => $scene,
                'openid' => $openid,
            ]);
        } catch (RuntimeException $e) {
            Log::warning('WeChat mediaCheckAsync failed', ['message' => $e->getMessage()]);

            return [
                'ok' => false,
                'trace_id' => null,
                'message' => $e->getMessage(),
            ];
        }

        $errcode = (int) ($data['errcode'] ?? -1);

        if ($errcode !== 0) {
            Log::warning('WeChat mediaCheckAsync error', [
                'errcode' => $errcode,
                'errmsg' => $data['errmsg'] ?? null,
                'media_url' => $mediaUrl,
            ]);

            return [
                'ok' => false,
                'trace_id' => null,
                'message' => (string) ($data['errmsg'] ?? 'media check failed'),
            ];
        }

        return [
            'ok' => true,
            'trace_id' => isset($data['trace_id']) ? (string) $data['trace_id'] : null,
            'message' => null,
        ];
    }

    private function mapTextError(int $errcode): string
    {
        return match ($errcode) {
            40003, 43104 => '用户身份校验失败，请重新打开小程序后再试',
            61010 => '登录态已过期，请重新打开小程序后再试',
            44991, 45009 => '检测过于频繁，请稍后再试',
            default => '内容安全检测失败，请稍后重试',
        };
    }
}
