<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\GoogleAuthService;
use App\Services\MetaOAuthService;
use App\Services\OAuthHandoffService;
use App\Services\OnboardingService;
use App\Services\TenantContext;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class SocialAuthController extends Controller
{
    public function __construct(
        protected MetaOAuthService $metaOAuthService,
        protected GoogleAuthService $googleAuthService,
        protected OnboardingService $onboardingService,
        protected OAuthHandoffService $handoffService
    ) {}

    /**
     * Redirect guest user to Facebook for authentication.
     */
    public function redirectToFacebook(Request $request): RedirectResponse
    {
        $state = Str::random(40);
        session(['fb_auth_state' => $state]);

        $redirectUri = route('auth.facebook.callback');
        $authUrl = $this->metaOAuthService->getAuthorizationUrl(
            $state,
            $redirectUri,
            MetaOAuthService::LOGIN_SCOPES,
            false
        );

        return redirect()->away($authUrl);
    }

    /**
     * Handle incoming Facebook OAuth callback for user authentication.
     */
    public function handleFacebookCallback(Request $request): RedirectResponse
    {
        $returnedState = $request->query('state');
        $redisState = $this->handoffService->pullState(is_string($returnedState) ? $returnedState : null);
        $isApiFlow = is_array($redisState) && (($redisState['flow'] ?? '') === 'facebook_login');
        $client = $isApiFlow ? (string) ($redisState['client'] ?? 'web') : 'web';

        $errorRedirect = function (string $msg) use ($isApiFlow, $client): RedirectResponse {
            if ($isApiFlow) {
                $handoffCode = $this->handoffService->createHandoff([
                    'flow' => 'login',
                    'status' => 'error',
                    'message' => $msg,
                ]);

                return redirect()->away($this->handoffService->buildRedirectUrl($client, $handoffCode));
            }

            return redirect()->route('login')->with('error', $msg);
        };

        if ($request->has('error')) {
            $errorDescription = $request->query('error_description', $request->query('error', 'تم إلغاء تسجيل الدخول عبر فيسبوك.'));

            return $errorRedirect((string) $errorDescription);
        }

        if (! $isApiFlow) {
            $sessionState = session()->pull('fb_auth_state');
            if (! $sessionState || ! $returnedState || ! hash_equals($sessionState, (string) $returnedState)) {
                return redirect()->route('login')->with('error', 'فشل التحقق الأمني من جلسة تسجيل الدخول (CSRF). يرجى المحاولة مرة أخرى.');
            }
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
                $superAdminMsg = 'حسابات الإدارة العليا (Super Admin) يجب أن تسجل الدخول حصراً من بوابة الإدارة المخصصة.';

                return $isApiFlow
                    ? $errorRedirect($superAdminMsg)
                    : redirect()->route('admin.login')->withErrors(['email' => $superAdminMsg]);
            }

            if (! $user) {
                if ($rawEmail === '') {
                    return $errorRedirect('لم يتم توفير البريد الإلكتروني من حساب فيسبوك. يرجى الموافقة على مشاركة البريد الإلكتروني أو التسجيل بالبريد وكلمة المرور.');
                }

                $existingByEmail = User::where('email', $rawEmail)->first();

                if ($existingByEmail) {
                    if ($existingByEmail->is_super_admin) {
                        $superAdminMsg = 'حسابات الإدارة العليا (Super Admin) يجب أن تسجل الدخول حصراً من بوابة الإدارة المخصصة.';

                        return $isApiFlow
                            ? $errorRedirect($superAdminMsg)
                            : redirect()->route('admin.login')->withErrors(['email' => $superAdminMsg]);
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

            if ($isApiFlow) {
                $handoffCode = $this->handoffService->createHandoff([
                    'flow' => 'login',
                    'status' => 'success',
                    'user_id' => $user->id,
                ]);

                return redirect()->away($this->handoffService->buildRedirectUrl($client, $handoffCode));
            }

            Auth::guard('web')->login($user, true);
            Auth::guard('team')->logout();
            $request->session()->regenerate();

            $business = $user->businesses()->first();
            if ($business) {
                session(['current_business_id' => $business->id]);
                app(TenantContext::class)->set($business->id);
            }

            return redirect()->intended(route('dashboard'));
        } catch (\Throwable $e) {
            Log::error('Facebook social auth failed', [
                'error' => $e->getMessage(),
            ]);

            return $errorRedirect('حدث خطأ أثناء تسجيل الدخول عبر فيسبوك: '.$e->getMessage());
        }
    }

    /**
     * Redirect guest user to Google for authentication.
     */
    public function redirectToGoogle(Request $request): RedirectResponse
    {
        if (! $this->googleAuthService->isEnabled() || ! $this->googleAuthService->getClientId()) {
            return redirect()->route('login')->with('error', 'تسجيل الدخول عبر Google غير مهيأ حالياً. يرجى إدخال بيانات الاعتماد من لوحة التحكم.');
        }

        $state = Str::random(40);
        session(['google_auth_state' => $state]);

        $authUrl = $this->googleAuthService->getAuthorizationUrl($state);

        return redirect()->away($authUrl);
    }

    /**
     * Handle incoming Google OAuth callback for user authentication.
     */
    public function handleGoogleCallback(Request $request): RedirectResponse
    {
        $returnedState = $request->query('state');
        $redisState = $this->handoffService->pullState(is_string($returnedState) ? $returnedState : null);
        $isApiFlow = is_array($redisState) && (($redisState['flow'] ?? '') === 'google_login');
        $client = $isApiFlow ? (string) ($redisState['client'] ?? 'web') : 'web';

        $errorRedirect = function (string $msg) use ($isApiFlow, $client): RedirectResponse {
            if ($isApiFlow) {
                $handoffCode = $this->handoffService->createHandoff([
                    'flow' => 'login',
                    'status' => 'error',
                    'message' => $msg,
                ]);

                return redirect()->away($this->handoffService->buildRedirectUrl($client, $handoffCode));
            }

            return redirect()->route('login')->with('error', $msg);
        };

        if ($request->has('error')) {
            $errorDescription = $request->query('error_description', $request->query('error', 'تم إلغاء تسجيل الدخول عبر Google.'));

            return $errorRedirect((string) $errorDescription);
        }

        if (! $isApiFlow) {
            $sessionState = session()->pull('google_auth_state');
            if (! $sessionState || ! $returnedState || ! hash_equals($sessionState, (string) $returnedState)) {
                return redirect()->route('login')->with('error', 'فشل التحقق الأمني من جلسة تسجيل الدخول (CSRF). يرجى المحاولة مرة أخرى.');
            }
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
                    $superAdminMsg = 'حسابات الإدارة العليا (Super Admin) يجب أن تسجل الدخول حصراً من بوابة الإدارة المخصصة.';

                    return $isApiFlow
                        ? $errorRedirect($superAdminMsg)
                        : redirect()->route('admin.login')->withErrors(['email' => $superAdminMsg]);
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

            if ($isApiFlow) {
                $handoffCode = $this->handoffService->createHandoff([
                    'flow' => 'login',
                    'status' => 'success',
                    'user_id' => $user->id,
                ]);

                return redirect()->away($this->handoffService->buildRedirectUrl($client, $handoffCode));
            }

            Auth::guard('web')->login($user, true);
            Auth::guard('team')->logout();
            $request->session()->regenerate();

            $business = $user->businesses()->first();
            if ($business) {
                session(['current_business_id' => $business->id]);
                app(TenantContext::class)->set($business->id);
            }

            return redirect()->intended(route('dashboard'));
        } catch (\Throwable $e) {
            Log::error('Google social auth failed', [
                'error' => $e->getMessage(),
            ]);

            return $errorRedirect('حدث خطأ أثناء تسجيل الدخول عبر Google: '.$e->getMessage());
        }
    }
}
