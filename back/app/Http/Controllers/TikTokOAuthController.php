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

class TikTokOAuthController extends Controller
{
    public function __construct(
        protected TikTokOAuthService $tiktokService,
        protected OAuthHandoffService $handoffService
    ) {}

    /**
     * Handle incoming OAuth callback from TikTok via stateless Redis handoff.
     */
    public function handleCallback(Request $request): RedirectResponse
    {
        $returnedState = (string) $request->input('state');
        $redisState = $this->handoffService->pullState($returnedState);

        if (! is_array($redisState) || (($redisState['flow'] ?? '') !== 'tiktok_channel')) {
            Log::warning('TikTok OAuth invalid or expired stateless state');

            $handoffCode = $this->handoffService->createHandoff([
                'flow' => 'tiktok_channel',
                'status' => 'error',
                'message' => 'فشلت عملية التحقق الأمني أو انتهت صلاحية الجلسة. يرجى إعادة المحاولة.',
            ]);

            return redirect()->away($this->handoffService->buildRedirectUrl('web', $handoffCode));
        }

        return $this->handleStatelessCallback($request, $redisState);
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
            $errorCode = $request->input('error');
            $errorDesc = $request->input('error_description');

            Log::warning('TikTok OAuth authorization rejected or cancelled', [
                'error' => $request->all(),
                'business_id' => $businessId,
            ]);

            return $redirectError($this->handoffService->diagnoseProviderError(
                'tiktok',
                $errorCode !== null ? (string) $errorCode : null,
                null,
                $errorDesc !== null ? (string) $errorDesc : null
            ));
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

            return $redirectError($this->handoffService->diagnoseProviderError('tiktok', null, $e->getMessage()));
        }
    }
}
