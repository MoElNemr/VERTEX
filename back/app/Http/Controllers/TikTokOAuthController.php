<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\TeamMember;
use App\Models\TiktokAccount;
use App\Models\User;
use App\Services\OAuthHandoffService;
use App\Services\TikTokOAuthService;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class TikTokOAuthController extends Controller
{
    public function __construct(
        protected TikTokOAuthService $tiktokService,
        protected OAuthHandoffService $handoffService
    ) {}

    /**
     * Redirect merchant to TikTok OAuth v2 authorization page.
     */
    public function redirectToTikTok(Request $request, Business $business): RedirectResponse
    {
        $this->authorizeActor('manageChannels', $business, $request);

        if (empty($this->tiktokService->getClientKey()) || empty($this->tiktokService->getClientSecret())) {
            return redirect()->route('channels.index', ['business' => $business->id])
                ->with('error', 'إعدادات تطبيق تيك توك (Client Key / Secret) غير مهيأة حالياً. يرجى إضافتها من لوحة الإدارة العليا أولاً.');
        }

        $state = Str::random(40);
        $codeVerifier = $this->tiktokService->generateCodeVerifier();
        $codeChallenge = $this->tiktokService->generateCodeChallenge($codeVerifier);

        session([
            'tiktok_oauth_state' => $state,
            'tiktok_oauth_business_id' => $business->id,
            'tiktok_oauth_code_verifier' => $codeVerifier,
        ]);

        return redirect()->away($this->tiktokService->getAuthorizationUrl($state, null, $codeChallenge));
    }

    /**
     * Handle incoming OAuth callback from TikTok (supports stateless Redis OAuth handoff and legacy session flow).
     */
    public function handleCallback(Request $request): RedirectResponse
    {
        $returnedState = (string) $request->input('state');
        $redisState = $this->handoffService->pullState($returnedState);
        $isApiFlow = is_array($redisState) && (($redisState['flow'] ?? '') === 'tiktok_channel');

        if ($isApiFlow) {
            return $this->handleStatelessCallback($request, $redisState);
        }

        if (! ($request->user('web') ?: $request->user('team'))) {
            return redirect()->route('login');
        }

        $businessId = session('tiktok_oauth_business_id') ?? session('current_business_id');
        $business = Business::find($businessId);

        if (! $business) {
            return redirect()->route('businesses.index')
                ->with('error', 'تعذر تحديد المتجر المطلوب لربط حساب تيك توك.');
        }

        $this->authorizeActor('manageChannels', $business, $request);

        if ($request->has('error')) {
            $errorDesc = $request->input('error_description') ?? $request->input('error');
            Log::warning('TikTok OAuth authorization failed or cancelled', [
                'error' => $request->all(),
                'business_id' => $businessId,
            ]);

            return redirect()->route('channels.index', ['business' => $businessId])
                ->with('error', 'تم إلغاء أو رفض عملية الربط عبر تيك توك: '.$errorDesc);
        }

        $sessionState = session()->pull('tiktok_oauth_state');

        if (empty($sessionState) || empty($returnedState) || ! hash_equals($sessionState, $returnedState)) {
            Log::warning('TikTok OAuth state mismatch', [
                'session_state' => $sessionState,
                'returned_state' => $returnedState,
            ]);
            abort(403, 'فشلت عملية التحقق الأمني من الـ state. يرجى إعادة المحاولة.');
        }

        $code = (string) $request->input('code');
        if (empty($code)) {
            return redirect()->route('channels.index', ['business' => $businessId])
                ->with('error', 'لم يتم استلام رمز المصادقة من تيك توك.');
        }

        try {
            $codeVerifier = session()->pull('tiktok_oauth_code_verifier');
            $tokenData = $this->tiktokService->exchangeCodeForToken($code, null, $codeVerifier);
            $accessToken = $tokenData['access_token'];
            $refreshToken = $tokenData['refresh_token'] ?? null;
            $openId = (string) ($tokenData['open_id'] ?? '');
            $expiresIn = (int) ($tokenData['expires_in'] ?? 86400);
            $refreshExpiresIn = (int) ($tokenData['refresh_expires_in'] ?? 31536000);

            // Fetch profile info
            $userInfo = $this->tiktokService->getUserInfo($accessToken);
            $openId = $openId ?: (string) ($userInfo['open_id'] ?? '');
            $rawUnionId = $tokenData['union_id'] ?? $userInfo['union_id'] ?? null;
            $unionId = ($rawUnionId !== null && $rawUnionId !== '') ? (string) $rawUnionId : null;
            $displayName = $userInfo['display_name'] ?? null;
            $username = $userInfo['username'] ?? null;
            $avatarUrl = $userInfo['avatar_url'] ?? null;

            if (empty($openId)) {
                throw new Exception('لم نتمكن من الحصول على معرف حساب تيك توك (OpenID).');
            }

            // Prevent collision with another business
            $existing = TiktokAccount::withoutGlobalScopes()
                ->where('open_id', $openId)
                ->where('business_id', '!=', $business->id)
                ->first();

            if ($existing) {
                return redirect()->route('channels.index', ['business' => $businessId])
                    ->with('error', 'حساب تيك توك هذا مربوط بالفعل بمتجر آخر في المنصة. يرجى فصله من المتجر الآخر أولاً.');
            }

            $business->tiktokAccount()->updateOrCreate(
                ['business_id' => $business->id],
                [
                    'open_id' => $openId,
                    'union_id' => $unionId,
                    'username' => $username,
                    'display_name' => $displayName,
                    'avatar_url' => $avatarUrl,
                    'access_token' => $accessToken,
                    'refresh_token' => $refreshToken,
                    'token_expires_at' => Carbon::now()->addSeconds($expiresIn),
                    'refresh_expires_at' => Carbon::now()->addSeconds($refreshExpiresIn),
                    'granted_scopes' => $this->tiktokService->getScopes(),
                    'status' => 'connected',
                ]
            );

            session()->forget(['tiktok_oauth_business_id']);

            return redirect()->route('channels.index', ['business' => $businessId])
                ->with('success', 'تم ربط حساب تيك توك للأعمال بنجاح.');
        } catch (Exception $e) {
            Log::error('TikTok OAuth callback exception', [
                'error' => $e->getMessage(),
                'business_id' => $businessId,
            ]);

            return redirect()->route('channels.index', ['business' => $businessId])
                ->with('error', 'حدث خطأ أثناء ربط حساب تيك توك: '.$e->getMessage());
        }
    }

    /**
     * Handle stateless TikTok OAuth callback initiated from /api/v1 for Web or Capacitor Mobile.
     *
     * @param  array<string, mixed>  $redisState
     */
    protected function handleStatelessCallback(Request $request, array $redisState): RedirectResponse
    {
        $client = (string) ($redisState['client'] ?? 'web');
        $businessId = (int) ($redisState['business_id'] ?? 0);
        $actorType = (string) ($redisState['actor_type'] ?? '');
        $actorId = (int) ($redisState['actor_id'] ?? 0);
        $codeVerifier = $redisState['code_verifier'] ?? null;

        $redirectError = function (string $msg) use ($client, $businessId): RedirectResponse {
            $handoffCode = $this->handoffService->createHandoff([
                'flow' => 'tiktok_channel',
                'status' => 'error',
                'business_id' => $businessId,
                'message' => $msg,
            ]);

            return redirect()->away($this->handoffService->buildRedirectUrl($client, $handoffCode));
        };

        $business = Business::find($businessId);
        $actor = in_array($actorType, [User::class, TeamMember::class], true)
            ? $actorType::find($actorId)
            : null;

        if (! $business || ! $actor || ($actor instanceof TeamMember && ! $actor->is_active) || ! Gate::forUser($actor)->allows('manageChannels', $business)) {
            return $redirectError('انتهت صلاحية جلسة الربط أو لا تملك صلاحية إدارة القنوات.');
        }

        if ($request->has('error')) {
            $errorDesc = $request->input('error_description') ?? $request->input('error');

            return $redirectError('تم إلغاء أو رفض عملية الربط عبر تيك توك: '.$errorDesc);
        }

        $code = (string) $request->input('code');
        if (empty($code)) {
            return $redirectError('لم يتم استلام رمز المصادقة من تيك توك.');
        }

        try {
            $tokenData = $this->tiktokService->exchangeCodeForToken($code, null, is_string($codeVerifier) ? $codeVerifier : null);
            $accessToken = $tokenData['access_token'];
            $refreshToken = $tokenData['refresh_token'] ?? null;
            $openId = (string) ($tokenData['open_id'] ?? '');
            $expiresIn = (int) ($tokenData['expires_in'] ?? 86400);
            $refreshExpiresIn = (int) ($tokenData['refresh_expires_in'] ?? 31536000);

            $userInfo = $this->tiktokService->getUserInfo($accessToken);
            $openId = $openId ?: (string) ($userInfo['open_id'] ?? '');
            $rawUnionId = $tokenData['union_id'] ?? $userInfo['union_id'] ?? null;
            $unionId = ($rawUnionId !== null && $rawUnionId !== '') ? (string) $rawUnionId : null;

            if (empty($openId)) {
                throw new Exception('لم نتمكن من الحصول على معرف حساب تيك توك (OpenID).');
            }

            $existing = TiktokAccount::withoutGlobalScopes()
                ->where('open_id', $openId)
                ->where('business_id', '!=', $business->id)
                ->first();

            if ($existing) {
                return $redirectError('حساب تيك توك هذا مربوط بالفعل بمتجر آخر في المنصة. يرجى فصله من المتجر الآخر أولاً.');
            }

            $business->tiktokAccount()->updateOrCreate(
                ['business_id' => $business->id],
                [
                    'open_id' => $openId,
                    'union_id' => $unionId,
                    'username' => $userInfo['username'] ?? null,
                    'display_name' => $userInfo['display_name'] ?? null,
                    'avatar_url' => $userInfo['avatar_url'] ?? null,
                    'access_token' => $accessToken,
                    'refresh_token' => $refreshToken,
                    'token_expires_at' => Carbon::now()->addSeconds($expiresIn),
                    'refresh_expires_at' => Carbon::now()->addSeconds($refreshExpiresIn),
                    'granted_scopes' => $this->tiktokService->getScopes(),
                    'status' => 'connected',
                ]
            );

            $handoffCode = $this->handoffService->createHandoff([
                'flow' => 'tiktok_channel',
                'status' => 'success',
                'business_id' => $business->id,
                'message' => 'تم ربط حساب تيك توك للأعمال بنجاح.',
            ]);

            return redirect()->away($this->handoffService->buildRedirectUrl($client, $handoffCode));
        } catch (Exception $e) {
            Log::error('Stateless TikTok OAuth callback exception', [
                'error' => $e->getMessage(),
                'business_id' => $business->id,
            ]);

            return $redirectError('حدث خطأ أثناء ربط حساب تيك توك: '.$e->getMessage());
        }
    }

    /**
     * Disconnect TikTok account.
     */
    public function disconnect(Request $request, Business $business): RedirectResponse
    {
        $this->authorizeActor('manageChannels', $business, $request);

        TiktokAccount::withoutGlobalScopes()->where('business_id', $business->id)->delete();

        return redirect()->route('channels.index', ['business' => $business->id])
            ->with('success', 'تم فصل حساب تيك توك بنجاح.');
    }
}
