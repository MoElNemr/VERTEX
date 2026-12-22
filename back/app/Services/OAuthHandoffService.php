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

    /**
     * تشخيص أخطاء مزوّد OAuth وتحويلها إلى رسائل عربية واضحة وقابلة للتنفيذ.
     */
    public function diagnoseProviderError(
        string $provider,
        ?string $errorCode = null,
        ?string $errorMessage = null,
        ?string $errorDescription = null
    ): string {
        $normalizedProvider = strtolower(trim($provider));
        $haystack = strtolower(trim(implode(' ', array_filter([
            $errorCode,
            $errorMessage,
            $errorDescription,
        ]))));

        if ($normalizedProvider === 'meta' || $normalizedProvider === 'facebook') {
            if (str_contains($haystack, 'redirect_uri') || str_contains($haystack, 'url blocked') || str_contains($haystack, "can't load url") || $errorCode === '191') {
                return 'رابط إعادة التوجيه (Redirect URI) غير متطابق مع الإعدادات في لوحة تطبيق Meta. أضف الرابط المطابق ضمن Valid OAuth Redirect URIs.';
            }

            if (str_contains($haystack, 'invalid_scope') || str_contains($haystack, 'invalid scopes') || str_contains($haystack, 'permissions error') || str_contains($haystack, 'scope')) {
                return 'أحد نطاقات الصلاحيات (Scopes) غير معتمد في تطبيق Meta. استخدم Facebook Login for Business config_id أو فعّل وضع التطوير / عدّل meta_scopes من لوحة الإدارة العليا.';
            }

            if (str_contains($haystack, 'app not active') || str_contains($haystack, 'app not set up') || str_contains($haystack, 'development mode')) {
                return 'تطبيق Meta في وضع التطوير (Development Mode). أضف الحساب ضمن Testers أو حوّل التطبيق إلى Live Mode بعد مراجعة التطبيق.';
            }

            if (str_contains($haystack, 'access_denied') || str_contains($haystack, 'user_denied') || str_contains($haystack, 'cancelled') || str_contains($haystack, 'canceled')) {
                return 'تم إلغاء أو رفض منح الصلاحيات من Meta. يرجى إعادة المحاولة والموافقة على الصلاحيات المطلوبة.';
            }

            if (str_contains($haystack, 'invalid verification code') || str_contains($haystack, 'code has been used') || str_contains($haystack, 'code expired')) {
                return 'انتهت صلاحية رمز التفويض من Meta أو استُخدم مسبقاً. يرجى إعادة بدء عملية الربط.';
            }

            if (str_contains($haystack, 'appsecret') || str_contains($haystack, 'client_secret') || str_contains($haystack, 'invalid client')) {
                return 'بيانات اعتماد تطبيق Meta (App ID / App Secret) غير صحيحة. تحقق منها في لوحة الإدارة العليا.';
            }
        }

        if ($normalizedProvider === 'tiktok') {
            if (str_contains($haystack, 'redirect_uri')) {
                return 'رابط إعادة التوجيه (Redirect URI) غير متطابق مع إعدادات TikTok Login Kit. أضف الرابط المطابق تماماً في لوحة مطوري TikTok.';
            }

            if (str_contains($haystack, 'scope_not_authorized') || str_contains($haystack, 'invalid_scope') || str_contains($haystack, 'scope')) {
                return 'نطاقات الصلاحيات المطلوبة غير معتمدة لتطبيق TikTok. اقتصر على user.info.basic أو فعّل فقط النطاقات المعتمدة من لوحة الإدارة العليا.';
            }

            if (str_contains($haystack, 'invalid_client') || str_contains($haystack, 'client_key') || str_contains($haystack, 'client_secret')) {
                return 'بيانات اعتماد تطبيق TikTok (Client Key / Client Secret) غير صحيحة. تحقق منها في لوحة الإدارة العليا.';
            }

            if (str_contains($haystack, 'sandbox') || str_contains($haystack, 'not approved') || str_contains($haystack, 'review')) {
                return 'تطبيق TikTok في وضع التجربة (Sandbox). أضف الحساب ضمن Target Users أو أكمل مراجعة التطبيق.';
            }

            if (str_contains($haystack, 'code_verifier') || str_contains($haystack, 'pkce')) {
                return 'فشل التحقق من رمز PKCE مع TikTok. يرجى إعادة بدء عملية الربط من البداية.';
            }

            if (str_contains($haystack, 'access_denied') || str_contains($haystack, 'user_denied') || str_contains($haystack, 'cancelled') || str_contains($haystack, 'canceled')) {
                return 'تم إلغاء أو رفض منح الصلاحيات من TikTok. يرجى إعادة المحاولة والموافقة على الصلاحيات المطلوبة.';
            }
        }

        if ($normalizedProvider === 'google') {
            if (str_contains($haystack, 'redirect_uri_mismatch') || str_contains($haystack, 'redirect_uri')) {
                return 'رابط إعادة التوجيه (Redirect URI) غير متطابق مع Google Cloud Console. أضف الرابط المطابق ضمن Authorized redirect URIs.';
            }

            if (str_contains($haystack, 'invalid_client') || str_contains($haystack, 'unauthorized_client')) {
                return 'بيانات اعتماد Google (Client ID / Client Secret) غير صحيحة. تحقق منها في لوحة الإدارة العليا.';
            }

            if (str_contains($haystack, 'access_denied')) {
                return 'تم رفض تسجيل الدخول عبر Google. إذا كان التطبيق في وضع Testing، أضف بريدك ضمن Test Users في Google OAuth Consent Screen.';
            }

            if (str_contains($haystack, 'invalid_scope') || str_contains($haystack, 'scope')) {
                return 'نطاقات الصلاحيات في Google OAuth غير صحيحة. تأكد من تفعيل openid و email و profile في شاشة الموافقة.';
            }
        }

        $fallbackDetail = trim((string) ($errorDescription ?: $errorMessage ?: $errorCode ?: ''));

        return $fallbackDetail !== ''
            ? "تعذر إتمام الربط عبر {$provider}: {$fallbackDetail}"
            : "تعذر إتمام الربط عبر {$provider}. يرجى التحقق من إعدادات التطبيق والمحاولة مرة أخرى.";
    }
}
