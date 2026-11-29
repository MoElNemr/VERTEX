<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\User;
use App\Services\OnboardingService;
use App\Services\TenantContext;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RegisteredUserController extends Controller
{
    public function __construct(
        protected OnboardingService $onboardingService
    ) {}

    /**
     * Display the registration view with selectable plans.
     */
    public function create(): Response
    {
        $plans = Plan::where('is_active', true)->orderBy('price_monthly')->get();

        return Inertia::render('Auth/Register', [
            'plans' => $plans,
        ]);
    }

    /**
     * Handle an incoming registration request with unified 14-day free trial onboarding.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'plan_id' => ['nullable', 'exists:plans,id'],
            'billing_cycle' => ['nullable', 'in:monthly,yearly'],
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

        Auth::guard('web')->login($user);
        Auth::guard('team')->logout();
        $request->session()->regenerate();

        session(['current_business_id' => $business->id]);
        app(TenantContext::class)->set($business->id);

        return redirect()->route('dashboard')
            ->with('success', 'تم إنشاء حسابك وتفعيل الفترة التجريبية المجانية لمدة 14 يوماً بنجاح!');
    }
}
