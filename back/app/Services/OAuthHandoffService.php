<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * إدارة حالة OAuth ورموز التسليم لمرة واحدة عبر Redis للويب والموبايل (Deep Link).
 */
class OAuthHandoffService
{
    /**
     * تخزين حالة OAuth المؤقتة في Redis لمدة 10 دقائق.
     *
     * @param  array<string, mixed>  $payload
     */
    public function storeState(array $payload): string
    {
        $state = Str::random(40);
        Cache::put("oauth_state:{$state}", $payload, now()->addMinutes(10));

        return $state;
    }

    /**
     * استرجاع وحذف حالة OAuth من Redis مرة واحدة.
     *
     * @return array<string, mixed>|null
     */
    public function pullState(?string $state): ?array
    {
        if (! is_string($state) || trim($state) === '') {
            return null;
        }

        $data = Cache::pull("oauth_state:{$state}");

        return is_array($data) ? $data : null;
    }

    /**
     * إنشاء رمز تسليم لمرة واحدة لمدة 60 ثانية.
     *
     * @param  array<string, mixed>  $payload
     */
    public function createHandoff(array $payload): string
    {
        $code = Str::random(48);
        Cache::put("oauth_handoff:{$code}", $payload, now()->addSeconds(60));

        return $code;
    }

    /**
     * استهلاك رمز التسليم لمرة واحدة.
     *
     * @return array<string, mixed>|null
     */
    public function consumeHandoff(string $code): ?array
    {
        $trimmed = trim($code);
        if ($trimmed === '') {
            return null;
        }

        $data = Cache::pull("oauth_handoff:{$trimmed}");

        return is_array($data) ? $data : null;
    }

    /**
     * بناء رابط العودة للويب أو لتطبيق الموبايل via Deep Link.
     */
    public function buildRedirectUrl(string $client, string $code): string
    {
        if ($client === 'mobile') {
            return 'vertex://oauth/callback?code='.urlencode($code);
        }

        $frontendUrl = rtrim((string) config('services.frontend_url', 'http://localhost:5173'), '/');

        return "{$frontendUrl}/oauth/callback?code=".urlencode($code);
    }
}
