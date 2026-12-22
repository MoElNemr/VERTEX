<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\GoogleAuthService;
use App\Services\MetaOAuthService;
use App\Services\OAuthHandoffService;
use App\Services\OnboardingService;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SocialAuthController extends Controller
{
    public function __construct(
        protected MetaOAuthService $metaOAuthService,
        protected GoogleAuthService $googleAuthService,
        protected OnboardingService $onboardingService,
        protected OAuthHandoffService $handoffService
    ) {}

    /**
     * Handle incoming Facebook OAuth callback via stateless Redis handoff.
     */
    public function handleFacebookCallback(Request $request): RedirectResponse
    {
        $returnedState = $request->query('state');
        $redisState = $this->handoffService->pullState(is_string($returnedState) ? $returnedState : null);
        $isApiFlow = is_array($redisState) && (($redisState['flow'] ?? '') === 'facebook_login');
        $client = $isApiFlow ? (string) ($redisState['client'] ?? 'web') : 'web';

        $errorRedirect = function (string $msg) use ($client): RedirectResponse {
            $handoffCode = $this->handoffService->createHandoff([
                'flow' => 'login',
                'status' => 'error',
                'message' => $msg,
            ]);

            return redirect()->away($this->handoffService->buildRedirectUrl($client, $handoffCode));
        };

        if ($request->has('error')) {
            $errorCode = $request->query('error_code', $request->query('error'));
            $errorDesc = $request->query('error_description');

            return $errorRedirect($this->handoffService->diagnoseProviderError(
                'facebook',
                is_scalar($errorCode) ? (string) $errorCode : null,
                null,
                is_scalar($errorDesc) ? (string) $errorDesc : null
            ));
        }

        if (! $isApiFlow) {
            return $errorRedirect('فشل التحقق الأمني من جلسة تسجيل الدخول (CSRF). يرجى المحاولة مرة أخرى.');
        }

        $code = $request->query('code');
        if (! $code) {
            return $errorRedirect('لم يتم استلام رمز التفويض من فيسبوك.');
        }

        try {
            $redirectUri = route('auth.facebook.callback');
            $tokenData = $this->metaOAuthService->exchangeCodeForToken((string) $code, $redirectUri);
            $userAccessToken = $tokenData['access_token'] ?? null;

            if (! $userAccessToken) {
                throw new Exception('Invalid access token response.');
            }

            $profile = $this->metaOAuthService->getUserProfile($userAccessToken);
            $fbId = (string) ($profile['id'] ?? '');
            $name = $profile['name'] ?? 'Facebook User';
            $rawEmail = isset($profile['email']) ? strtolower(trim((string) $profile['email'])) : '';
            $avatar = $profile['picture']['data']['url'] ?? null;

            if ($fbId === '') {
                throw new Exception('Facebook profile ID missing.');
            }

            $user = User::where('facebook_id', $fbId)->first();

            if ($user && $user->is_super_admin) {
                return $errorRedirect('حسابات الإدارة العليا (Super Admin) يجب أن تسجل الدخول حصراً من بوابة الإدارة المخصصة.');
            }

            if (! $user) {
                if ($rawEmail === '') {
                    return $errorRedirect('لم يتم توفير البريد الإلكتروني من حساب فيسبوك. يرجى الموافقة على مشاركة البريد الإلكتروني أو التسجيل بالبريد وكلمة المرور.');
                }

                $existingByEmail = User::where('email', $rawEmail)->first();

                if ($existingByEmail) {
                    if ($existingByEmail->is_super_admin) {
                        return $errorRedirect('حسابات الإدارة العليا (Super Admin) يجب أن تسجل الدخول حصراً من بوابة الإدارة المخصصة.');
                    }

                    return $errorRedirect('يوجد حساب مسجل بهذا البريد الإلكتروني بالفعل. يرجى تسجيل الدخول بالبريد وكلمة المرور أو عبر Google.');
                }

                $user = DB::transaction(function () use ($name, $rawEmail, $fbId, $avatar): User {
                    $newUser = User::create([
                        'name' => $name,
                        'email' => $rawEmail,
                        'facebook_id' => $fbId,
                        'avatar' => $avatar,
                        'email_verified_at' => null,
                        'password' => null,
                    ]);

                    $this->onboardingService->provisionMerchant($newUser);

                    return $newUser;
                });
            }

            $handoffCode = $this->handoffService->createHandoff([
                'flow' => 'login',
                'status' => 'success',
                'user_id' => $user->id,
            ]);

            return redirect()->away($this->handoffService->buildRedirectUrl($client, $handoffCode));
        } catch (\Throwable $e) {
            Log::error('Facebook social auth failed', [
                'error' => $e->getMessage(),
            ]);

            return $errorRedirect($this->handoffService->diagnoseProviderError('facebook', null, $e->getMessage()));
        }
    }

    /**
     * Handle incoming Google OAuth callback via stateless Redis handoff.
     */
    public function handleGoogleCallback(Request $request): RedirectResponse
    {
        $returnedState = $request->query('state');
        $redisState = $this->handoffService->pullState(is_string($returnedState) ? $returnedState : null);
        $isApiFlow = is_array($redisState) && (($redisState['flow'] ?? '') === 'google_login');
        $client = $isApiFlow ? (string) ($redisState['client'] ?? 'web') : 'web';

        $errorRedirect = function (string $msg) use ($client): RedirectResponse {
            $handoffCode = $this->handoffService->createHandoff([
                'flow' => 'login',
                'status' => 'error',
                'message' => $msg,
            ]);

            return redirect()->away($this->handoffService->buildRedirectUrl($client, $handoffCode));
        };

        if ($request->has('error')) {
            $errorCode = $request->query('error');
            $errorDesc = $request->query('error_description');

            return $errorRedirect($this->handoffService->diagnoseProviderError(
                'google',
                is_scalar($errorCode) ? (string) $errorCode : null,
                null,
                is_scalar($errorDesc) ? (string) $errorDesc : null
            ));
        }

        if (! $isApiFlow) {
            return $errorRedirect('فشل التحقق الأمني من جلسة تسجيل الدخول (CSRF). يرجى المحاولة مرة أخرى.');
        }

        $code = $request->query('code');
        if (! $code) {
            return $errorRedirect('لم يتم استلام رمز المصادقة من Google.');
        }

        try {
            $profile = $this->googleAuthService->handleCallback((string) $code);

            if (! $profile || empty($profile['email'])) {
                return $errorRedirect('تعذر استرجاع بيانات الحساب من Google. تأكد من صحة إعدادات التطبيق.');
            }

            if (empty($profile['email_verified'])) {
                return $errorRedirect('البريد الإلكتروني لحساب Google غير موثق، يرجى توثيق بريدك أولاً.');
            }

            $email = strtolower(trim($profile['email']));
            $name = $profile['name'] ?: explode('@', $email)[0];
            $avatar = $profile['avatar'];

            $user = User::where('email', $email)->first();

            if ($user) {
                if ($user->is_super_admin) {
                    return $errorRedirect('حسابات الإدارة العليا (Super Admin) يجب أن تسجل الدخول حصراً من بوابة الإدارة المخصصة.');
                }

                if ($avatar && ! $user->avatar) {
                    $user->update(['avatar' => $avatar]);
                }
            } else {
                $user = DB::transaction(function () use ($name, $email, $avatar): User {
                    $newUser = User::create([
                        'name' => $name,
                        'email' => $email,
                        'avatar' => $avatar,
                        'email_verified_at' => now(),
                        'password' => null,
                        'is_super_admin' => false,
                    ]);

                    $this->onboardingService->provisionMerchant($newUser);

                    return $newUser;
                });
            }

            $handoffCode = $this->handoffService->createHandoff([
                'flow' => 'login',
                'status' => 'success',
                'user_id' => $user->id,
            ]);

            return redirect()->away($this->handoffService->buildRedirectUrl($client, $handoffCode));
        } catch (\Throwable $e) {
            Log::error('Google social auth failed', [
                'error' => $e->getMessage(),
            ]);

            return $errorRedirect($this->handoffService->diagnoseProviderError('google', null, $e->getMessage()));
        }
    }
}
