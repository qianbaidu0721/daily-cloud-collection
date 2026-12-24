<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use RuntimeException;

class WechatService
{
    /**
     * 获取小程序全局 access_token（带缓存）
     *
     * @throws RuntimeException
     */
    public function getAccessToken(bool $forceRefresh = false): string
    {
        $cacheKey = 'wechat:access_token:'.(string) config('wechat.app_id');

        if (! $forceRefresh) {
            $cached = Cache::store('file')->get($cacheKey);
            if (is_string($cached) && $cached !== '') {
                return $cached;
            }
        }

        $appId = config('wechat.app_id');
        $secret = config('wechat.secret');

        if (blank($appId) || blank($secret)) {
            throw new RuntimeException('微信小程序凭证未配置');
        }

        try {
            $response = Http::timeout(10)
                ->retry(1, 200, throw: false)
                ->get('https://api.weixin.qq.com/cgi-bin/token', [
                    'grant_type' => 'client_credential',
                    'appid' => $appId,
                    'secret' => $secret,
                ]);
        } catch (ConnectionException $e) {
            Log::warning('WeChat access_token connection failed', [
                'message' => $e->getMessage(),
            ]);

            throw new RuntimeException('微信服务连接失败');
        }

        $payload = $response->json();

        if (! is_array($payload) || empty($payload['access_token'])) {
            Log::warning('WeChat access_token request failed', [
                'status' => $response->status(),
                'body' => mb_substr($response->body(), 0, 500),
            ]);

            throw new RuntimeException('获取微信 access_token 失败');
        }

        $token = (string) $payload['access_token'];
        $expiresIn = (int) ($payload['expires_in'] ?? 7200);
        $ttl = min((int) config('wechat.access_token_ttl', 7000), max(60, $expiresIn - 200));

        Cache::store('file')->put($cacheKey, $token, $ttl);

        return $token;
    }

    /**
     * 校验消息推送签名
     */
    public function verifySignature(string $signature, string $timestamp, string $nonce): bool
    {
        $token = trim((string) config('wechat.msg_token'));

        if ($token === '' || $signature === '' || $timestamp === '' || $nonce === '') {
            return false;
        }

        $parts = [$token, $timestamp, $nonce];
        sort($parts, SORT_STRING);

        return hash_equals(sha1(implode('', $parts)), $signature);
    }

    /**
     * 带 access_token 发起 JSON POST；token 失效时刷新一次重试
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function postJson(string $path, array $payload): array
    {
        $attempt = function (bool $refresh) use ($path, $payload): array {
            $token = $this->getAccessToken($refresh);
            $url = 'https://api.weixin.qq.com'.$path.'?access_token='.urlencode($token);

            $response = Http::timeout((int) config('wechat.sec_check_timeout', 8))
                ->acceptJson()
                ->asJson()
                ->post($url, $payload);

            $data = $response->json();

            return is_array($data) ? $data : [];
        };

        try {
            $data = $attempt(false);
        } catch (ConnectionException $e) {
            Log::warning('WeChat API connection failed', [
                'path' => $path,
                'message' => $e->getMessage(),
            ]);

            throw new RuntimeException('微信服务连接失败');
        }

        $errcode = (int) ($data['errcode'] ?? 0);

        if (in_array($errcode, [40001, 42001], true)) {
            Cache::store('file')->forget('wechat:access_token:'.(string) config('wechat.app_id'));
            try {
                $data = $attempt(true);
            } catch (ConnectionException $e) {
                throw new RuntimeException('微信服务连接失败');
            }
        }

        return $data;
    }

    /** @return array<string, mixed> */
    public function postMedia(string $path, UploadedFile $media): array
    {
        $token = $this->getAccessToken();
        $response = Http::timeout((int) config('wechat.sec_check_timeout', 8))
            ->attach('media', file_get_contents($media->getRealPath()), $media->getClientOriginalName())
            ->post('https://api.weixin.qq.com'.$path.'?access_token='.urlencode($token));

        $data = $response->json();

        return is_array($data) ? $data : [];
    }
}
