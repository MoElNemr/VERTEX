<?php

namespace App\Services;

use App\Models\SystemSetting;
use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class TikTokOAuthService
{
    public const BASE_SCOPES = [
        'user.info.basic',
    ];

    public const OPTIONAL_SCOPES = [
        'user.info.profile',
        'im.chat',
        'comment.list',
    ];

    public const SCOPES = [
        'user.info.basic',
    ];

    public function getClientKey(): ?string
    {
        return SystemSetting::get('tiktok_client_key')
            ?: config('services.tiktok.client_key');
    }

    public function getClientSecret(): ?string
    {
        return SystemSetting::get('tiktok_client_secret')
            ?: config('services.tiktok.client_secret');
    }

    public function getDefaultRedirectUri(): string
    {
        return config('services.tiktok.redirect_uri') ?: route('tiktok.callback');
    }

    /**
     * @return array<int, string>
     */
    public function getScopes(): array
    {
        $scopes = self::SCOPES;
        $configured = SystemSetting::get('tiktok_scopes') ?: config('services.tiktok.scopes');

        if (is_string($configured) && trim($configured) !== '') {
            $extra = array_values(array_filter(array_map('trim', explode(',', $configured))));
            $scopes = array_values(array_unique(array_merge($scopes, $extra)));
        } elseif (is_array($configured) && ! empty($configured)) {
            $extra = array_values(array_filter(array_map('trim', $configured)));
            $scopes = array_values(array_unique(array_merge($scopes, $extra)));
        }

        return $scopes;
    }

    /**
     * Generate a cryptographically random PKCE code verifier (RFC 7636).
     */
    public function generateCodeVerifier(): string
    {
        return Str::random(64);
    }

    /**
     * Compute the S256 PKCE code challenge from a code verifier.
     */
    public function generateCodeChallenge(string $codeVerifier): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'), '=');
    }

    /**
     * Build TikTok OAuth v2 authorization redirect URL.
     */
    public function getAuthorizationUrl(string $state, ?string $redirectUri = null, ?string $codeChallenge = null): string
    {
        $params = [
            'client_key' => $this->getClientKey(),
            'scope' => implode(',', $this->getScopes()),
            'response_type' => 'code',
            'redirect_uri' => $redirectUri ?: $this->getDefaultRedirectUri(),
            'state' => $state,
        ];

        if (! empty($codeChallenge)) {
            $params['code_challenge'] = $codeChallenge;
            $params['code_challenge_method'] = 'S256';
        }

        return 'https://www.tiktok.com/v2/auth/authorize/?'.http_build_query($params);
    }

    /**
     * Exchange authorization code for initial access and refresh tokens.
     *
     * @throws Exception
     */
    public function exchangeCodeForToken(string $code, ?string $redirectUri = null, ?string $codeVerifier = null): array
    {
        $payload = [
            'client_key' => $this->getClientKey(),
            'client_secret' => $this->getClientSecret(),
            'code' => $code,
            'grant_type' => 'authorization_code',
            'redirect_uri' => $redirectUri ?: $this->getDefaultRedirectUri(),
        ];

        if (! empty($codeVerifier)) {
            $payload['code_verifier'] = $codeVerifier;
        }

        $response = Http::asForm()->timeout(15)->post('https://open.tiktokapis.com/v2/oauth/token/', $payload);

        if (! $response->successful()) {
            $errorMsg = $response->json('message') ?? $response->json('error_description') ?? 'Failed to exchange TikTok code for token.';
            Log::error('TikTokOAuthService exchangeCodeForToken error', [
                'status' => $response->status(),
                'body' => $response->json(),
            ]);
            throw new Exception($errorMsg);
        }

        $data = $response->json();
        // TikTok returns payload under 'data' or top level
        $tokenData = $data['data'] ?? $data;

        if (empty($tokenData['access_token'])) {
            throw new Exception('Invalid token payload received from TikTok: '.json_encode($data));
        }

        return $tokenData;
    }

    /**
     * Refresh an expired access token using the rotated refresh token.
     *
     * @throws Exception
     */
    public function refreshToken(string $refreshToken): array
    {
        $response = Http::asForm()->timeout(15)->post('https://open.tiktokapis.com/v2/oauth/token/', [
            'client_key' => $this->getClientKey(),
            'client_secret' => $this->getClientSecret(),
            'grant_type' => 'refresh_token',
            'refresh_token' => $refreshToken,
        ]);

        if (! $response->successful()) {
            $errorMsg = $response->json('error_description') ?? $response->json('message') ?? 'Failed to refresh TikTok access token.';
            Log::error('TikTokOAuthService refreshToken error', [
                'status' => $response->status(),
                'body' => $response->json(),
            ]);
            throw new Exception($errorMsg);
        }

        $data = $response->json();
        $errorCode = $data['error']['code'] ?? $data['error'] ?? null;
        if (is_string($errorCode) && $errorCode !== '' && $errorCode !== 'ok') {
            $errorMsg = $data['error']['message'] ?? $data['error_description'] ?? $errorCode;
            Log::error('TikTokOAuthService refreshToken API error', ['body' => $data]);
            throw new Exception($errorMsg);
        }

        $tokenData = $data['data'] ?? $data;
        if (empty($tokenData['access_token'])) {
            throw new Exception('Invalid refresh token payload received from TikTok.');
        }

        return $tokenData;
    }

    /**
     * Fetch user info from TikTok Open API with graceful fallback when profile scope is missing.
     */
    public function getUserInfo(string $accessToken): array
    {
        $response = Http::withToken($accessToken)
            ->timeout(10)
            ->get('https://open.tiktokapis.com/v2/user/info/', [
                'fields' => 'open_id,union_id,avatar_url,display_name,username',
            ]);

        $errorCode = $response->json('error.code');
        if ($response->successful() && (empty($errorCode) || $errorCode === 'ok')) {
            $data = $response->json();
            $user = $data['data']['user'] ?? $data['data'] ?? [];
            if (! empty($user)) {
                return $user;
            }
        }

        Log::warning('TikTok getUserInfo full fields failed, retrying basic fields', [
            'status' => $response->status(),
            'body' => $response->json(),
        ]);

        $fallbackResponse = Http::withToken($accessToken)
            ->timeout(10)
            ->get('https://open.tiktokapis.com/v2/user/info/', [
                'fields' => 'open_id,avatar_url,display_name',
            ]);

        $fallbackErrorCode = $fallbackResponse->json('error.code');
        if (! $fallbackResponse->successful() || (! empty($fallbackErrorCode) && $fallbackErrorCode !== 'ok')) {
            Log::warning('TikTok getUserInfo basic fallback failed', [
                'status' => $fallbackResponse->status(),
                'body' => $fallbackResponse->json(),
            ]);

            return [];
        }

        $fallbackData = $fallbackResponse->json();

        return $fallbackData['data']['user'] ?? $fallbackData['data'] ?? [];
    }
}
