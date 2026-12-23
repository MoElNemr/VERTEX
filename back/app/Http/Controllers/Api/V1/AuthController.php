<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\TeamMember;
use App\Models\User;
use App\Services\BootstrapService;
use App\Services\OnboardingService;
use App\Services\TenantContext;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function __construct(
        protected OnboardingService $onboardingService,
        protected BootstrapService $bootstrapService
    ) {}

    /**
     * Register a new merchant with unified 14-day free trial and issue a Sanctum token.
     */
    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class, 'unique:admins,email'],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'plan_id' => ['nullable', 'exists:plans,id'],
            'billing_cycle' => ['nullable', 'in:monthly,yearly'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        [$user, $business] = DB::transaction(function () use ($validated): array {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
            ]);

            $planId = isset($validated['plan_id']) ? (int) $validated['plan_id'] : null;
            $business = $this->onboardingService->provisionMerchant($user, $planId);

            return [$user, $business];
        });

        event(new Registered($user));

        $tokenName = (string) ($validated['device_name'] ?? 'api-client');
        $token = $user->createToken($tokenName, ['role:owner'])->plainTextToken;

        app(TenantContext::class)->set((int) $business->id);

        return response()->json([
            'data' => [
                'token' => $token,
                'bootstrap' => $this->bootstrapService->build($user, (int) $business->id),
            ],
            'message' => 'تم إنشاء حسابك وتفعيل الفترة التجريبية المجانية لمدة 14 يوماً بنجاح!',
        ], 201);
    }

    /**
     * Authenticate merchant owner (or active team member fallback matching web LoginRequest).
     */
    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $email = strtolower(trim($validated['email']));
        $throttleKey = Str::transliterate($email.'|'.$request->ip());

        $this->ensureNotRateLimited($throttleKey);

        $user = User::where('email', $email)->first();

        if ($user && $user->password && Hash::check($validated['password'], $user->password)) {
            if ((bool) $user->is_suspended) {
                return response()->json([
                    'message' => $user->suspended_reason
                        ? "تم إيقاف حسابك: {$user->suspended_reason}"
                        : 'تم إيقاف حسابك حالياً. يرجى التواصل مع إدارة المنصة.',
                    'code' => 'ACCOUNT_SUSPENDED',
                    'reason' => $user->suspended_reason,
                ], 403);
            }

            RateLimiter::clear($throttleKey);
            $token = $user->createToken((string) ($validated['device_name'] ?? 'api-client'), ['role:owner'])->plainTextToken;

            return response()->json([
                'data' => [
                    'token' => $token,
                    'bootstrap' => $this->bootstrapService->build($user),
                ],
            ]);
        }

        $teamMember = TeamMember::where('email', $email)->first();

        if ($teamMember && Hash::check($validated['password'], $teamMember->password)) {
            if (! $teamMember->is_active) {
                RateLimiter::hit($throttleKey);

                return response()->json([
                    'message' => 'حسابك معطل حالياً. يرجى التواصل مع إدارة المتجر.',
                    'code' => 'ACCOUNT_DISABLED',
                ], 403);
            }

            RateLimiter::clear($throttleKey);
            $token = $teamMember->createToken((string) ($validated['device_name'] ?? 'api-client'), ['role:team'])->plainTextToken;

            return response()->json([
                'data' => [
                    'token' => $token,
                    'bootstrap' => $this->bootstrapService->build($teamMember),
                ],
            ]);
        }

        $adminAccount = Admin::where('email', $email)->first();

        if ($adminAccount && $adminAccount->password && Hash::check($validated['password'], $adminAccount->password)) {
            return response()->json([
                'message' => 'حسابات الإدارة العليا (Super Admin) يجب أن تسجل الدخول حصراً من بوابة الإدارة المخصصة.',
            ], 403);
        }

        RateLimiter::hit($throttleKey);

        throw ValidationException::withMessages([
            'email' => [trans('auth.failed')],
        ]);
    }

    /**
     * Dedicated team member login endpoint enforcing is_active === true.
     */
    public function teamLogin(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $email = strtolower(trim($validated['email']));
        $throttleKey = Str::transliterate('team|'.$email.'|'.$request->ip());

        $this->ensureNotRateLimited($throttleKey);

        $teamMember = TeamMember::where('email', $email)->first();

        if (! $teamMember || ! Hash::check($validated['password'], $teamMember->password)) {
            RateLimiter::hit($throttleKey);

            throw ValidationException::withMessages([
                'email' => ['بيانات الدخول غير صحيحة. يرجى التأكد من البريد وكلمة المرور.'],
            ]);
        }

        if (! $teamMember->is_active) {
            RateLimiter::hit($throttleKey);

            return response()->json([
                'message' => 'حسابك معطل حالياً. يرجى التواصل مع إدارة المتجر.',
                'code' => 'ACCOUNT_DISABLED',
            ], 403);
        }

        RateLimiter::clear($throttleKey);
        $token = $teamMember->createToken((string) ($validated['device_name'] ?? 'api-team'), ['role:team'])->plainTextToken;

        return response()->json([
            'data' => [
                'token' => $token,
                'bootstrap' => $this->bootstrapService->build($teamMember),
            ],
        ]);
    }

    /**
     * Dedicated Super Admin login endpoint issuing role:super_admin Sanctum token.
     */
    public function adminLogin(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $email = strtolower(trim($validated['email']));
        $throttleKey = Str::transliterate('admin|'.$email.'|'.$request->ip());

        $this->ensureNotRateLimited($throttleKey);

        $admin = Admin::where('email', $email)->first();

        if (! $admin || ! $admin->password || ! Hash::check($validated['password'], $admin->password)) {
            $merchantUser = User::where('email', $email)->first();
            if ($merchantUser && $merchantUser->password && Hash::check($validated['password'], $merchantUser->password)) {
                RateLimiter::hit($throttleKey);

                return response()->json([
                    'message' => 'غير مصرح لك بالوصول. هذه البوابة مخصصة لمالك المنصة فقط.',
                ], 403);
            }

            RateLimiter::hit($throttleKey);

            throw ValidationException::withMessages([
                'email' => ['البريد الإلكتروني أو كلمة المرور غير صحيحة.'],
            ]);
        }

        RateLimiter::clear($throttleKey);
        $admin->forceFill(['last_login_at' => now()])->save();
        $token = $admin->createToken((string) ($validated['device_name'] ?? 'api-admin'), ['role:super_admin'])->plainTextToken;

        return response()->json([
            'data' => [
                'token' => $token,
                'bootstrap' => $this->bootstrapService->build($admin),
            ],
        ]);
    }

    /**
     * Revoke the active Sanctum token.
     */
    public function logout(Request $request): JsonResponse
    {
        $token = $request->user()?->currentAccessToken();
        if ($token && method_exists($token, 'delete')) {
            $token->delete();
        }

        return response()->json([
            'data' => null,
            'message' => 'تم تسجيل الخروج بنجاح.',
        ]);
    }

    /**
     * Return full application bootstrap payload for the authenticated actor.
     */
    public function bootstrap(Request $request): JsonResponse
    {
        $actor = $this->resolveActor($request);

        return response()->json([
            'data' => $this->bootstrapService->build($actor),
        ]);
    }

    /**
     * Send password reset link email.
     */
    public function forgotPassword(Request $request): JsonResponse
    {
        $request->validate([
            'email' => ['required', 'email'],
        ]);

        $status = Password::sendResetLink($request->only('email'));

        if ($status !== Password::RESET_LINK_SENT) {
            throw ValidationException::withMessages([
                'email' => [__($status)],
            ]);
        }

        return response()->json([
            'data' => ['status' => __($status)],
            'message' => 'تم إرسال رابط استعادة كلمة المرور إلى بريدك الإلكتروني.',
        ]);
    }

    /**
     * Reset user password with token.
     */
    public function resetPassword(Request $request): JsonResponse
    {
        $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user) use ($request): void {
                $user->forceFill([
                    'password' => Hash::make((string) $request->password),
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($user));
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'email' => [__($status)],
            ]);
        }

        return response()->json([
            'data' => ['status' => __($status)],
            'message' => 'تمت إعادة تعيين كلمة المرور بنجاح.',
        ]);
    }

    /**
     * Re-send verification email for authenticated user.
     */
    public function sendVerificationEmail(Request $request): JsonResponse
    {
        $actor = $this->resolveActor($request);

        if (! $actor instanceof User) {
            return response()->json([
                'message' => 'التحقق من البريد متاح لمالك الحساب فقط.',
            ], 403);
        }

        if ($actor->hasVerifiedEmail()) {
            return response()->json([
                'data' => ['already_verified' => true],
                'message' => 'البريد الإلكتروني موثق بالفعل.',
            ]);
        }

        $actor->sendEmailVerificationNotification();

        return response()->json([
            'data' => ['sent' => true],
            'message' => 'تم إرسال رابط التفعيل إلى بريدك الإلكتروني.',
        ]);
    }

    /**
     * Verify current password for sensitive operations.
     */
    public function confirmPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'password' => ['required', 'string'],
        ]);

        $actor = $this->resolveActor($request);

        if (! Hash::check($validated['password'], (string) $actor->password)) {
            throw ValidationException::withMessages([
                'password' => [__('auth.password')],
            ]);
        }

        return response()->json([
            'data' => ['confirmed' => true],
            'message' => 'تم تأكيد كلمة المرور بنجاح.',
        ]);
    }

    protected function ensureNotRateLimited(string $throttleKey): void
    {
        if (! RateLimiter::tooManyAttempts($throttleKey, 5)) {
            return;
        }

        $seconds = RateLimiter::availableIn($throttleKey);

        throw ValidationException::withMessages([
            'email' => [trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => (int) ceil($seconds / 60),
            ])],
        ]);
    }
}
