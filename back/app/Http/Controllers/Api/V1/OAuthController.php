<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\User;
use App\Services\BootstrapService;
use App\Services\GoogleAuthService;
use App\Services\MetaOAuthService;
use App\Services\OAuthHandoffService;
use App\Services\TikTokOAuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OAuthController extends Controller
{
    public function __construct(
        protected GoogleAuthService $googleAuthService,
        protected MetaOAuthService $metaOAuthService,
        protected TikTokOAuthService $tiktokOAuthService,
        protected OAuthHandoffService $handoffService,
        protected BootstrapService $bootstrapService
    ) {}

    /**
     * Generate stateless Google OAuth login URL.
     */
    public function googleUrl(Request $request): JsonResponse
    {
        if (! $this->googleAuthService->isEnabled() || ! $this->googleAuthService->getClientId()) {
            return response()->json([
                'message' => 'تسجيل الدخول عبر Google غير مهيأ حالياً. يرجى إدخال بيانات الاعتماد من لوحة التحكم.',
            ], 422);
        }

        $client = $request->query('client') === 'mobile' ? 'mobile' : 'web';
        $state = $this->handoffService->storeState([
            'flow' => 'google_login',
            'client' => $client,
        ]);

        return response()->json([
            'data' => [
                'url' => $this->googleAuthService->getAuthorizationUrl($state),
            ],
        ]);
    }

    /**
     * Generate stateless Facebook OAuth login URL.
     */
    public function facebookUrl(Request $request): JsonResponse
    {
        if (empty($this->metaOAuthService->getClientId()) || empty($this->metaOAuthService->getClientSecret())) {
            return response()->json([
                'message' => 'إعدادات تطبيق ميتا غير مهيأة حالياً.',
            ], 422);
        }

        $client = $request->query('client') === 'mobile' ? 'mobile' : 'web';
        $state = $this->handoffService->storeState([
            'flow' => 'facebook_login',
            'client' => $client,
        ]);

        $redirectUri = route('auth.facebook.callback');
        $url = $this->metaOAuthService->getAuthorizationUrl(
            $state,
            $redirectUri,
            MetaOAuthService::LOGIN_SCOPES,
            false
        );

        return response()->json([
            'data' => [
                'url' => $url,
            ],
        ]);
    }

    /**
     * Generate stateless Meta Channel OAuth URL for a business.
     */
    public function metaChannelUrl(Request $request, Business $business): JsonResponse
    {
        $this->authorizeActor('manageChannels', $business, $request);

        if (empty($this->metaOAuthService->getClientId()) || empty($this->metaOAuthService->getClientSecret())) {
            return response()->json([
                'message' => 'إعدادات تطبيق ميتا (App ID / App Secret) غير مهيأة حالياً. يرجى إضافتها من لوحة الإدارة العليا أولاً.',
            ], 422);
        }

        $actor = $this->resolveActor($request);
        $client = $request->input('client') === 'mobile' ? 'mobile' : 'web';

        $state = $this->handoffService->storeState([
            'flow' => 'meta_channel',
            'client' => $client,
            'business_id' => $business->id,
            'actor_type' => $actor::class,
            'actor_id' => $actor->id,
        ]);

        return response()->json([
            'data' => [
                'url' => $this->metaOAuthService->getAuthorizationUrl($state),
            ],
        ]);
    }

    /**
     * Generate stateless TikTok Channel OAuth PKCE URL for a business.
     */
    public function tiktokChannelUrl(Request $request, Business $business): JsonResponse
    {
        $this->authorizeActor('manageChannels', $business, $request);

        if (empty($this->tiktokOAuthService->getClientKey()) || empty($this->tiktokOAuthService->getClientSecret())) {
            return response()->json([
                'message' => 'إعدادات تطبيق تيك توك (Client Key / Secret) غير مهيأة حالياً. يرجى إضافتها من لوحة الإدارة العليا أولاً.',
            ], 422);
        }

        $actor = $this->resolveActor($request);
        $client = $request->input('client') === 'mobile' ? 'mobile' : 'web';
        $codeVerifier = $this->tiktokOAuthService->generateCodeVerifier();
        $codeChallenge = $this->tiktokOAuthService->generateCodeChallenge($codeVerifier);

        $state = $this->handoffService->storeState([
            'flow' => 'tiktok_channel',
            'client' => $client,
            'business_id' => $business->id,
            'actor_type' => $actor::class,
            'actor_id' => $actor->id,
            'code_verifier' => $codeVerifier,
        ]);

        return response()->json([
            'data' => [
                'url' => $this->tiktokOAuthService->getAuthorizationUrl($state, null, $codeChallenge),
            ],
        ]);
    }

    /**
     * Exchange a one-time OAuth handoff code for Sanctum token (login) or channel-link status.
     */
    public function exchange(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string'],
        ]);

        $handoff = $this->handoffService->consumeHandoff($validated['code']);

        if (! $handoff) {
            return response()->json([
                'message' => 'انتهت صلاحية رمز المصادقة أو أنه غير صالح.',
            ], 422);
        }

        if (($handoff['status'] ?? 'error') !== 'success') {
            return response()->json([
                'message' => (string) ($handoff['message'] ?? 'فشلت عملية المصادقة.'),
                'data' => $handoff,
            ], 422);
        }

        if (($handoff['flow'] ?? '') === 'login') {
            $user = User::find($handoff['user_id'] ?? null);
            if (! $user) {
                return response()->json([
                    'message' => 'تعذر العثور على حساب المستخدم.',
                ], 404);
            }

            $token = $user->createToken('oauth-login', ['role:owner'])->plainTextToken;

            return response()->json([
                'data' => [
                    'flow' => 'login',
                    'token' => $token,
                    'bootstrap' => $this->bootstrapService->build($user),
                ],
                'message' => 'تم تسجيل الدخول بنجاح.',
            ]);
        }

        return response()->json([
            'data' => $handoff,
            'message' => (string) ($handoff['message'] ?? 'تمت العملية بنجاح.'),
        ]);
    }
}
