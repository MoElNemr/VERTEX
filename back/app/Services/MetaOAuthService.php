<?php

namespace App\Services;

use App\Models\Business;
use App\Models\FacebookAccount;
use App\Models\InstagramAccount;
use App\Models\SystemSetting;
use App\Models\TeamMember;
use App\Models\User;
use Exception;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class MetaOAuthService
{
    public const GRAPH_VERSION = 'v21.0';

    public const LOGIN_SCOPES = [
        'public_profile',
        'email',
    ];

    public const DEV_SCOPES = [
        'public_profile',
        'email',
        'pages_show_list',
    ];

    public const SCOPES = [
        'pages_show_list',
        'pages_read_engagement',
        'pages_manage_metadata',
        'pages_messaging',
        'instagram_basic',
        'instagram_manage_messages',
        'instagram_manage_comments',
        'public_profile',
        'email',
    ];

    /**
     * Build the cache key for temporary discovered Meta pages.
     */
    public static function accountsCacheKey(User|TeamMember $actor, int $businessId): string
    {
        $actorSegment = $actor instanceof TeamMember ? 'team_'.$actor->id : (string) $actor->id;

        return "meta_oauth_accounts:{$actorSegment}:{$businessId}";
    }

    /**
     * Build the cache key for temporary Meta OAuth user metadata.
     */
    public static function metaCacheKey(User|TeamMember $actor, int $businessId): string
    {
        $actorSegment = $actor instanceof TeamMember ? 'team_'.$actor->id : (string) $actor->id;

        return "meta_oauth_meta:{$actorSegment}:{$businessId}";
    }

    /**
     * Get configured Meta client/app ID.
     */
    public function getClientId(): ?string
    {
        return SystemSetting::get('meta_app_id')
            ?: config('services.meta.client_id')
            ?: config('services.meta.app_id');
    }

    /**
     * Get configured Meta client/app secret.
     */
    public function getClientSecret(): ?string
    {
        return SystemSetting::get('meta_app_secret')
            ?: config('services.meta.client_secret')
            ?: config('services.meta.app_secret');
    }

    /**
     * Get configured Facebook Login for Business config_id.
     */
    public function getConfigId(): ?string
    {
        $configId = trim((string) (SystemSetting::get('meta_config_id') ?: config('services.meta.config_id') ?: ''));

        return $configId !== '' ? $configId : null;
    }

    /**
     * Get configured Meta OAuth mode ('development' or 'production').
     */
    public function getOAuthMode(): string
    {
        $mode = strtolower(trim((string) SystemSetting::get('meta_oauth_mode', 'production')));

        return $mode === 'development' ? 'development' : 'production';
    }

    /**
     * Get default redirect URI.
     */
    public function getDefaultRedirectUri(): string
    {
        return config('services.meta.redirect_uri')
            ?: route('meta.callback');
    }

    /**
     * Get configured permission scopes.
     *
     * @return array<int, string>
     */
    public function getScopes(): array
    {
        $settingScopes = SystemSetting::get('meta_scopes');
        $parsedSetting = $this->parseScopes($settingScopes);
        if (! empty($parsedSetting)) {
            return $parsedSetting;
        }

        $configScopes = $this->parseScopes(config('services.meta.scopes'));
        if (! empty($configScopes)) {
            return $configScopes;
        }

        if ($this->getOAuthMode() === 'development') {
            return self::DEV_SCOPES;
        }

        return self::SCOPES;
    }

    /**
     * Parse scopes from a comma-separated string or array.
     *
     * @return array<int, string>
     */
    protected function parseScopes(mixed $raw): array
    {
        if (is_string($raw) && trim($raw) !== '') {
            return array_values(array_unique(array_filter(array_map('trim', explode(',', $raw)))));
        }

        if (is_array($raw) && ! empty($raw)) {
            return array_values(array_unique(array_filter(array_map(
                fn (mixed $item): string => trim((string) $item),
                $raw
            ))));
        }

        return [];
    }

    /**
     * Build the Meta OAuth dialog redirect URL.
     * When meta_config_id is configured (and explicit scopes are not forced), passes config_id instead of raw scope.
     *
     * @param  array<int, string>|null  $scopes
     */
    public function getAuthorizationUrl(
        string $state,
        ?string $redirectUri = null,
        ?array $scopes = null,
        bool $rerequest = true,
        ?bool $useConfigId = null
    ): string {
        $clientId = $this->getClientId();
        $targetRedirectUri = $redirectUri ?: $this->getDefaultRedirectUri();
        $configId = $this->getConfigId();
        $shouldUseConfigId = $useConfigId ?? ($scopes === null && $configId !== null);

        $params = [
            'client_id' => $clientId,
            'redirect_uri' => $targetRedirectUri,
            'state' => $state,
            'response_type' => 'code',
        ];

        if ($shouldUseConfigId && $configId !== null) {
            $params['config_id'] = $configId;
        } else {
            $effectiveScopes = $scopes ?? $this->getScopes();
            $params['scope'] = implode(',', $effectiveScopes);
        }

        if ($rerequest) {
            $params['auth_type'] = 'rerequest';
        }

        return 'https://www.facebook.com/'.self::GRAPH_VERSION.'/dialog/oauth?'.http_build_query($params);
    }

    /**
     * Get configured HTTP client with SSL verification handling for local dev.
     */
    protected function httpClient(int $timeout = 15): PendingRequest
    {
        $request = Http::timeout($timeout);

        if (app()->environment('local', 'testing') && empty(ini_get('curl.cainfo'))) {
            $request->withoutVerifying();
        }

        return $request;
    }

    /**
     * Exchange authorization code for short-lived user token.
     *
     * @return array{access_token: string, token_type?: string, expires_in?: int}
     *
     * @throws Exception
     */
    public function exchangeCodeForToken(string $code, ?string $redirectUri = null): array
    {
        $targetRedirectUri = $redirectUri ?: $this->getDefaultRedirectUri();

        $response = $this->httpClient(15)->get('https://graph.facebook.com/'.self::GRAPH_VERSION.'/oauth/access_token', [
            'client_id' => $this->getClientId(),
            'client_secret' => $this->getClientSecret(),
            'redirect_uri' => $targetRedirectUri,
            'code' => $code,
        ]);

        if (! $response->successful()) {
            $errorMsg = $response->json('error.message') ?? 'Failed to exchange authorization code for token.';
            Log::error('MetaOAuthService exchangeCodeForToken error', [
                'status' => $response->status(),
                'response' => $response->json(),
            ]);
            throw new Exception($errorMsg);
        }

        return $response->json();
    }

    /**
     * Exchange short-lived user token for long-lived user token (~60 days).
     *
     * @return array{access_token: string, token_type?: string, expires_in?: int}
     *
     * @throws Exception
     */
    public function exchangeForLongLivedToken(string $shortLivedToken): array
    {
        $response = $this->httpClient(15)->get('https://graph.facebook.com/'.self::GRAPH_VERSION.'/oauth/access_token', [
            'grant_type' => 'fb_exchange_token',
            'client_id' => $this->getClientId(),
            'client_secret' => $this->getClientSecret(),
            'fb_exchange_token' => $shortLivedToken,
        ]);

        if (! $response->successful()) {
            $errorMsg = $response->json('error.message') ?? 'Failed to upgrade to long-lived token.';
            Log::error('MetaOAuthService exchangeForLongLivedToken error', [
                'status' => $response->status(),
                'response' => $response->json(),
            ]);
            throw new Exception($errorMsg);
        }

        return $response->json();
    }

    /**
     * Fetch user profile (ID, Name, Email, Picture).
     *
     * @return array{id: string, name?: string, email?: string, picture?: array}
     *
     * @throws Exception
     */
    public function getUserProfile(string $userAccessToken): array
    {
        $response = $this->httpClient(10)
            ->withToken($userAccessToken)
            ->get('https://graph.facebook.com/'.self::GRAPH_VERSION.'/me', [
                'fields' => 'id,name,email,picture.type(large)',
            ]);

        if (! $response->successful()) {
            $errorMsg = $response->json('error.message') ?? 'Failed to retrieve Meta user profile.';
            throw new Exception($errorMsg);
        }

        return $response->json();
    }

    /**
     * Discover manageable accounts with linked Instagram business account details.
     * Supports pagination up to 5 pages.
     *
     * @return array<int, array<string, mixed>>
     *
     * @throws Exception
     */
    public function getManageableAccounts(string $longLivedToken): array
    {
        $fields = 'id,name,category,access_token,picture{url},tasks,instagram_business_account{id,username,name,profile_picture_url}';
        $accounts = [];
        $url = 'https://graph.facebook.com/'.self::GRAPH_VERSION.'/me/accounts';
        $params = [
            'fields' => $fields,
            'limit' => 100,
        ];
        $pages = 0;

        do {
            $response = $this->httpClient(15)
                ->withToken($longLivedToken)
                ->get($url, $params);

            if (! $response->successful()) {
                $errorMsg = $response->json('error.message') ?? 'Failed to retrieve manageable Meta accounts.';
                Log::error('MetaOAuthService getManageableAccounts error', [
                    'status' => $response->status(),
                    'response' => $response->json(),
                ]);
                throw new Exception($errorMsg);
            }

            $data = $response->json('data') ?? [];
            $accounts = array_merge($accounts, $data);
            $url = $response->json('paging.next');
            $params = [];
            $pages++;
        } while (! empty($url) && $pages < 5);

        return $accounts;
    }

    /**
     * Automatically subscribe the Facebook Page to webhook topics.
     */
    public function subscribePageWebhook(string $pageId, string $pageAccessToken): bool
    {
        $response = $this->httpClient(10)
            ->withToken($pageAccessToken)
            ->post('https://graph.facebook.com/'.self::GRAPH_VERSION."/{$pageId}/subscribed_apps", [
                'subscribed_fields' => 'messages,messaging_postbacks,message_reads,message_echoes,feed',
            ]);

        if (! $response->successful() || $response->json('success') === false) {
            Log::warning("Failed to subscribe webhook for Page {$pageId}", [
                'status' => $response->status(),
                'response' => $response->json(),
                'body' => $response->body(),
            ]);

            return false;
        }

        return true;
    }

    /**
     * Parse and verify a signed_request from Meta.
     */
    public function parseSignedRequest(string $signedRequest): ?array
    {
        if (! str_contains($signedRequest, '.')) {
            return null;
        }

        [$encodedSig, $encodedPayload] = explode('.', $signedRequest, 2);

        $secret = $this->getClientSecret();
        if (! $secret) {
            return null;
        }

        $sig = $this->base64UrlDecode($encodedSig);
        $expectedSig = hash_hmac('sha256', $encodedPayload, $secret, true);

        if (! hash_equals($sig, $expectedSig)) {
            Log::warning('Meta signed_request signature verification failed.');

            return null;
        }

        $payload = json_decode($this->base64UrlDecode($encodedPayload), true);

        return is_array($payload) ? $payload : null;
    }

    /**
     * Persist selected Facebook Page and optional Instagram Business account from temporary Redis cache.
     *
     * @return array{ok: bool, status: string, message: string, warning?: string}
     */
    public function persistSelectedAccount(
        Business $business,
        User|TeamMember $actor,
        string $pageId,
        bool $connectInstagram = false
    ): array {
        $accountsKey = self::accountsCacheKey($actor, $business->id);
        $metaKey = self::metaCacheKey($actor, $business->id);

        $accounts = Cache::get($accountsKey);
        if (! is_array($accounts) || empty($accounts)) {
            return [
                'ok' => false,
                'status' => 'expired',
                'message' => 'انتهت صلاحية جلسة الاختيار. يرجى تسجيل الدخول بحساب ميتا مجددًا.',
            ];
        }

        $selectedPage = null;
        foreach ($accounts as $acc) {
            if (isset($acc['id']) && (string) $acc['id'] === $pageId) {
                $selectedPage = $acc;
                break;
            }
        }

        if (! $selectedPage) {
            return [
                'ok' => false,
                'status' => 'not_found',
                'message' => 'الصفحة المختارة غير موجودة ضمن الحسابات المصرح بها.',
            ];
        }

        $existingFb = FacebookAccount::withoutGlobalScopes()
            ->where('page_id', $selectedPage['id'])
            ->where('business_id', '!=', $business->id)
            ->first();

        if ($existingFb) {
            return [
                'ok' => false,
                'status' => 'conflict',
                'message' => 'هذه الصفحة مربوطة بالفعل بمتجر آخر في المنصة. يرجى فصلها من المتجر الآخر أولاً.',
            ];
        }

        if ($connectInstagram && ! empty($selectedPage['instagram_business_account']['id'])) {
            $igId = $selectedPage['instagram_business_account']['id'];
            $existingIg = InstagramAccount::withoutGlobalScopes()
                ->where('instagram_business_id', $igId)
                ->where('business_id', '!=', $business->id)
                ->first();

            if ($existingIg) {
                return [
                    'ok' => false,
                    'status' => 'conflict',
                    'message' => 'حساب إنستجرام هذا مربوط بالفعل بمتجر آخر في المنصة. يرجى فصله من المتجر الآخر أولاً.',
                ];
            }
        }

        $metaInfo = Cache::get($metaKey, []);
        $metaUserId = $metaInfo['meta_user_id'] ?? null;
        $grantedScopes = $metaInfo['meta_granted_scopes'] ?? self::SCOPES;

        $pageAccessToken = $selectedPage['access_token'];
        $pageAvatar = $selectedPage['picture']['data']['url'] ?? null;

        DB::transaction(function () use (
            $business,
            $selectedPage,
            $pageAccessToken,
            $pageAvatar,
            $metaUserId,
            $grantedScopes,
            $connectInstagram
        ): void {
            $business->facebookAccount()->updateOrCreate(
                ['business_id' => $business->id],
                [
                    'page_id' => $selectedPage['id'],
                    'page_name' => $selectedPage['name'] ?? 'Facebook Page',
                    'meta_user_id' => $metaUserId,
                    'page_access_token' => $pageAccessToken,
                    'token_type' => 'oauth',
                    'token_expires_at' => null,
                    'avatar_url' => $pageAvatar,
                    'granted_scopes' => $grantedScopes,
                    'status' => 'connected',
                ]
            );

            if ($connectInstagram && ! empty($selectedPage['instagram_business_account'])) {
                $ig = $selectedPage['instagram_business_account'];

                $business->instagramAccount()->updateOrCreate(
                    ['business_id' => $business->id],
                    [
                        'instagram_business_id' => $ig['id'],
                        'username' => $ig['username'] ?? null,
                        'meta_user_id' => $metaUserId,
                        'linked_facebook_page_id' => $selectedPage['id'],
                        'access_token' => $pageAccessToken,
                        'token_type' => 'oauth',
                        'token_expires_at' => null,
                        'avatar_url' => $ig['profile_picture_url'] ?? null,
                        'granted_scopes' => $grantedScopes,
                        'status' => 'connected',
                    ]
                );
            } else {
                $business->instagramAccount()?->delete();
            }
        });

        $webhookSubscribed = $this->subscribePageWebhook((string) $selectedPage['id'], (string) $pageAccessToken);

        Cache::forget($accountsKey);
        Cache::forget($metaKey);

        if (! $webhookSubscribed) {
            $warningMsg = 'تم ربط الصفحة، لكن فشل الاشتراك التلقائي في الـ Webhook. تحقق من صلاحيات تطبيق Meta.';

            return [
                'ok' => true,
                'status' => 'warning',
                'message' => $warningMsg,
                'warning' => $warningMsg,
            ];
        }

        return [
            'ok' => true,
            'status' => 'success',
            'message' => 'تم ربط القنوات المختارة عبر ميتا بنجاح!',
        ];
    }

    /**
     * Helper to decode Base64-URL encoded strings.
     */
    protected function base64UrlDecode(string $input): string
    {
        $remainder = strlen($input) % 4;
        if ($remainder) {
            $padLen = 4 - $remainder;
            $input .= str_repeat('=', $padLen);
        }

        return base64_decode(strtr($input, '-_', '+/')) ?: '';
    }
}
