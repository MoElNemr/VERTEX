<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\FacebookAccount;
use App\Models\InstagramAccount;
use App\Models\TeamMember;
use App\Models\User;
use App\Services\MetaOAuthService;
use App\Services\OAuthHandoffService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

class MetaOAuthController extends Controller
{
    public function __construct(
        protected MetaOAuthService $metaService,
        protected OAuthHandoffService $handoffService
    ) {}

    /**
     * Handle OAuth callback from Meta via stateless Redis handoff.
     */
    public function handleCallback(Request $request): RedirectResponse
    {
        $returnedState = (string) $request->input('state');
        $redisState = $this->handoffService->pullState($returnedState);

        if (! is_array($redisState) || (($redisState['flow'] ?? '') !== 'meta_channel')) {
            Log::warning('Meta OAuth invalid or expired stateless state');

            $handoffCode = $this->handoffService->createHandoff([
                'flow' => 'meta_channel',
                'status' => 'error',
                'message' => 'فشلت عملية التحقق الأمني أو انتهت صلاحية الجلسة. يرجى المحاولة مرة أخرى.',
            ]);

            return redirect()->away($this->handoffService->buildRedirectUrl('web', $handoffCode));
        }

        return $this->handleStatelessCallback($request, $redisState);
    }

    /**
     * Handle stateless Meta OAuth callback initiated from /api/v1 for Web or Capacitor Mobile.
     *
     * @param  array<string, mixed>  $redisState
     */
    protected function handleStatelessCallback(Request $request, array $redisState): RedirectResponse
    {
        $client = (string) ($redisState['client'] ?? 'web');
        $businessId = (int) ($redisState['business_id'] ?? 0);
        $actorType = (string) ($redisState['actor_type'] ?? '');
        $actorId = (int) ($redisState['actor_id'] ?? 0);

        $redirectError = function (string $msg) use ($client, $businessId): RedirectResponse {
            $handoffCode = $this->handoffService->createHandoff([
                'flow' => 'meta_channel',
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

        if ($request->has('error') || $request->has('error_code') || $request->has('error_message')) {
            $errorCode = $request->input('error_code') ?? $request->input('error');
            $errorMessage = $request->input('error_message');
            $errorDesc = $request->input('error_description');

            Log::warning('Meta OAuth authorization rejected or cancelled', [
                'error' => $request->all(),
                'business_id' => $businessId,
            ]);

            return $redirectError($this->handoffService->diagnoseProviderError(
                'meta',
                $errorCode !== null ? (string) $errorCode : null,
                $errorMessage !== null ? (string) $errorMessage : null,
                $errorDesc !== null ? (string) $errorDesc : null
            ));
        }

        $code = (string) $request->input('code');
        if (empty($code)) {
            return $redirectError('لم يتم استلام رمز المصادقة من ميتا.');
        }

        try {
            $shortLivedData = $this->metaService->exchangeCodeForToken($code);
            $longLivedData = $this->metaService->exchangeForLongLivedToken($shortLivedData['access_token']);
            $longLivedToken = $longLivedData['access_token'];
            $expiresIn = $longLivedData['expires_in'] ?? (60 * 86400);
            $tokenExpiresAt = Carbon::now()->addSeconds($expiresIn);

            $userProfile = $this->metaService->getUserProfile($longLivedToken);
            $accounts = $this->metaService->getManageableAccounts($longLivedToken);

            if (empty($accounts)) {
                return $redirectError('لم يتم العثور على أي صفحات فيسبوك تملك صلاحيات إدارتها في هذا الحساب.');
            }

            Cache::put(MetaOAuthService::accountsCacheKey($actor, $business->id), $accounts, now()->addMinutes(10));
            Cache::put(MetaOAuthService::metaCacheKey($actor, $business->id), [
                'meta_user_id' => (string) ($userProfile['id'] ?? ''),
                'meta_user_name' => $userProfile['name'] ?? null,
                'meta_token_expires_at' => $tokenExpiresAt->toDateTimeString(),
                'meta_granted_scopes' => $this->metaService->getScopes(),
            ], now()->addMinutes(10));

            $handoffCode = $this->handoffService->createHandoff([
                'flow' => 'meta_channel',
                'status' => 'success',
                'business_id' => $business->id,
                'select_meta_asset' => true,
                'message' => 'تم التحقق من حساب ميتا بنجاح. يرجى اختيار الصفحة المطلوب ربطها.',
            ]);

            return redirect()->away($this->handoffService->buildRedirectUrl($client, $handoffCode));
        } catch (Exception $e) {
            Log::error('Stateless Meta OAuth callback exception', [
                'error' => $e->getMessage(),
                'business_id' => $business->id,
            ]);

            return $redirectError($this->handoffService->diagnoseProviderError('meta', null, $e->getMessage()));
        }
    }

    /**
     * Meta Compliance Data Deletion Callback.
     */
    public function dataDeletion(Request $request): JsonResponse
    {
        $signedRequest = (string) $request->input('signed_request');

        if (empty($signedRequest)) {
            return response()->json(['error' => 'Missing signed_request parameter.'], 400);
        }

        $payload = $this->metaService->parseSignedRequest($signedRequest);
        if (! $payload || empty($payload['user_id'])) {
            return response()->json(['error' => 'Invalid signed_request signature.'], 403);
        }

        $metaUserId = (string) $payload['user_id'];

        DB::transaction(function () use ($metaUserId) {
            FacebookAccount::withoutGlobalScopes()
                ->where('meta_user_id', $metaUserId)
                ->delete();

            InstagramAccount::withoutGlobalScopes()
                ->where('meta_user_id', $metaUserId)
                ->delete();
        });

        $confirmationCode = hash('sha256', $metaUserId.'_'.time());
        $statusUrl = route('meta.deletion-status', ['code' => $confirmationCode]);

        return response()->json([
            'url' => $statusUrl,
            'confirmation_code' => $confirmationCode,
        ]);
    }

    /**
     * Deletion status confirmation check.
     */
    public function deletionStatus(string $code): JsonResponse
    {
        return response()->json([
            'status' => 'completed',
            'confirmation_code' => $code,
            'message' => 'All tokens and accounts associated with your Meta identity have been successfully purged.',
        ]);
    }
}
