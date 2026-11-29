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
use Illuminate\Support\Str;

class MetaOAuthController extends Controller
{
    public function __construct(
        protected MetaOAuthService $metaService,
        protected OAuthHandoffService $handoffService
    ) {}

    /**
     * Step 1: Redirect user to Meta OAuth dialog.
     */
    public function redirectToMeta(Request $request, Business $business): RedirectResponse
    {
        $this->authorizeActor('manageChannels', $business, $request);

        if (empty($this->metaService->getClientId()) || empty($this->metaService->getClientSecret())) {
            return redirect()->route('channels.index', ['business' => $business->id])
                ->with('error', 'إعدادات تطبيق ميتا (App ID / App Secret) غير مهيأة حالياً. يرجى إضافتها من لوحة الإدارة العليا أولاً.');
        }

        $state = Str::random(40);

        session([
            'current_business_id' => $business->id,
            'meta_oauth_state' => $state,
            'meta_oauth_business_id' => $business->id,
        ]);

        $dialogUrl = $this->metaService->getAuthorizationUrl($state);

        return redirect()->away($dialogUrl);
    }

    /**
     * Step 2: Handle OAuth callback from Meta (supports stateless Redis OAuth handoff and legacy session flow).
     */
    public function handleCallback(Request $request): RedirectResponse
    {
        $returnedState = (string) $request->input('state');
        $redisState = $this->handoffService->pullState($returnedState);
        $isApiFlow = is_array($redisState) && (($redisState['flow'] ?? '') === 'meta_channel');

        if ($isApiFlow) {
            return $this->handleStatelessCallback($request, $redisState);
        }

        if (! ($request->user('web') ?: $request->user('team'))) {
            return redirect()->route('login');
        }

        $businessId = session('meta_oauth_business_id') ?? session('current_business_id');

        if (! $businessId) {
            return redirect()->route('businesses.index')
                ->with('error', 'OAuth session expired or invalid business context.');
        }

        $business = Business::find($businessId);
        if (! $business) {
            return redirect()->route('businesses.index')
                ->with('error', 'Business not found.');
        }

        $this->authorizeActor('manageChannels', $business, $request);

        // Catch user-cancellation or errors from Meta query params
        if ($request->has('error') || $request->has('error_code') || $request->has('error_message')) {
            $errorDesc = $request->input('error_description')
                ?? $request->input('error_message')
                ?? $request->input('error')
                ?? ('Error code: '.$request->input('error_code'));

            Log::warning('Meta OAuth authorization rejected or cancelled', [
                'error' => $request->all(),
                'business_id' => $businessId,
            ]);

            return redirect()->route('channels.index', ['business' => $businessId])
                ->with('error', 'تم إلغاء أو رفض عملية الربط عبر ميتا: '.$errorDesc);
        }

        // Verify CSRF state byte-for-byte (single use)
        $sessionState = session()->pull('meta_oauth_state');

        if (empty($sessionState) || empty($returnedState) || ! hash_equals($sessionState, $returnedState)) {
            Log::warning('Meta OAuth state mismatch', [
                'session_state' => $sessionState,
                'returned_state' => $returnedState,
            ]);
            abort(403, 'فشلت عملية التحقق الأمني من الـ state. يرجى إعادة المحاولة.');
        }

        $code = (string) $request->input('code');
        if (empty($code)) {
            return redirect()->route('channels.index', ['business' => $businessId])
                ->with('error', 'لم يتم استلام رمز المصادقة من ميتا.');
        }

        try {
            $shortLivedData = $this->metaService->exchangeCodeForToken($code);
            $shortLivedToken = $shortLivedData['access_token'];

            $longLivedData = $this->metaService->exchangeForLongLivedToken($shortLivedToken);
            $longLivedToken = $longLivedData['access_token'];
            $expiresIn = $longLivedData['expires_in'] ?? (60 * 86400);
            $tokenExpiresAt = Carbon::now()->addSeconds($expiresIn);

            $userProfile = $this->metaService->getUserProfile($longLivedToken);
            $metaUserId = (string) ($userProfile['id'] ?? '');

            $accounts = $this->metaService->getManageableAccounts($longLivedToken);

            if (empty($accounts)) {
                return redirect()->route('channels.index', ['business' => $businessId])
                    ->with('error', 'لم يتم العثور على أي صفحات فيسبوك تملك صلاحيات إدارتها في هذا الحساب.');
            }

            $actor = $this->resolveActor($request);
            $accountsKey = MetaOAuthService::accountsCacheKey($actor, $business->id);
            $metaKey = MetaOAuthService::metaCacheKey($actor, $business->id);

            Cache::put($accountsKey, $accounts, now()->addMinutes(10));
            Cache::put($metaKey, [
                'meta_user_id' => $metaUserId,
                'meta_user_name' => $userProfile['name'] ?? null,
                'meta_token_expires_at' => $tokenExpiresAt->toDateTimeString(),
                'meta_granted_scopes' => $this->metaService->getScopes(),
            ], now()->addMinutes(10));

            return redirect()->route('channels.index', [
                'business' => $businessId,
                'select_meta_asset' => 1,
            ])->with('success', 'تم التحقق من حساب ميتا بنجاح. يرجى اختيار الصفحة المطلوب ربطها.');
        } catch (Exception $e) {
            Log::error('Meta OAuth callback pipeline exception', [
                'error' => $e->getMessage(),
                'business_id' => $businessId,
            ]);

            return redirect()->route('channels.index', ['business' => $businessId])
                ->with('error', 'حدث خطأ أثناء الاتصال بميتا: '.$e->getMessage());
        }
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
            $errorDesc = $request->input('error_description')
                ?? $request->input('error_message')
                ?? $request->input('error')
                ?? ('Error code: '.$request->input('error_code'));

            return $redirectError('تم إلغاء أو رفض عملية الربط عبر ميتا: '.$errorDesc);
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

            return $redirectError('حدث خطأ أثناء الاتصال بميتا: '.$e->getMessage());
        }
    }

    /**
     * Step 3: Persist selected Facebook Page and linked Instagram Business account.
     */
    public function persistAsset(Request $request, Business $business): RedirectResponse
    {
        $this->authorizeActor('manageChannels', $business, $request);

        $validated = $request->validate([
            'page_id' => ['required', 'string'],
            'connect_instagram' => ['nullable', 'boolean'],
        ]);

        $actor = $this->resolveActor($request);
        $result = $this->metaService->persistSelectedAccount(
            $business,
            $actor,
            (string) $validated['page_id'],
            (bool) ($validated['connect_instagram'] ?? false)
        );

        session()->forget([
            'meta_oauth_state',
            'meta_oauth_business_id',
        ]);

        if (! $result['ok']) {
            return redirect()->route('channels.index', ['business' => $business->id])
                ->with('error', $result['message']);
        }

        if ($result['status'] === 'warning') {
            return redirect()->route('channels.index', ['business' => $business->id])
                ->with('warning', $result['message'])
                ->with('error', $result['message']);
        }

        return redirect()->route('channels.index', ['business' => $business->id])
            ->with('success', $result['message']);
    }

    /**
     * Step 4: Disconnect channel (facebook, instagram, or both).
     */
    public function disconnectChannel(Request $request, Business $business, string $channel): RedirectResponse
    {
        $this->authorizeActor('manageChannels', $business, $request);

        match ($channel) {
            'facebook' => $business->facebookAccount()?->delete(),
            'instagram' => $business->instagramAccount()?->delete(),
            'both', 'meta' => DB::transaction(function () use ($business) {
                $business->facebookAccount()?->delete();
                $business->instagramAccount()?->delete();
            }),
            default => null,
        };

        return redirect()->route('channels.index', ['business' => $business->id])
            ->with('success', 'تم فصل القناة بنجاح.');
    }

    /**
     * Step 5: Meta Compliance Data Deletion Callback.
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

        // Remove tokens and accounts associated with this Meta user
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
