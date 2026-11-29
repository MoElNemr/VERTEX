<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\Contact;
use App\Models\FacebookAccount;
use App\Models\InstagramAccount;
use App\Models\Message;
use App\Models\PaymentTransaction;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SystemSetting;
use App\Models\TelegramAccount;
use App\Models\TiktokAccount;
use App\Models\User;
use App\Models\WhatsappAccount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Horizon\Contracts\JobRepository;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use Laravel\Horizon\Contracts\WorkloadRepository;

class SuperAdminController extends Controller
{
    /**
     * Display Super Admin Command Center.
     */
    public function index(Request $request): Response
    {
        // 1. Platform KPIs
        $totalUsers = User::count();
        $totalBusinesses = Business::count();
        $totalMessages = Message::count();
        $totalContacts = Contact::count();
        $totalPlans = Plan::count();

        // 2. Channel Breakdown
        $whatsappConnected = WhatsappAccount::withoutGlobalScopes()->where('status', 'connected')->count();
        $telegramConnected = TelegramAccount::withoutGlobalScopes()->where('status', 'connected')->count();
        $facebookConnected = FacebookAccount::withoutGlobalScopes()->where('status', 'connected')->count();
        $instagramConnected = InstagramAccount::withoutGlobalScopes()->where('status', 'connected')->count();
        $tiktokConnected = TiktokAccount::withoutGlobalScopes()->where('status', 'connected')->count();

        // 3. System & Microservices Health Check
        $nodeServiceOnline = false;
        $liveNodeSessions = [];
        try {
            $serviceUrl = rtrim((string) config('services.whatsapp.service_url', 'http://127.0.0.1:3000'), '/');
            $apiKey = config('services.whatsapp.api_key');
            $req = Http::timeout(2);
            if (! empty($apiKey)) {
                $req = $req->withHeaders(['x-api-key' => $apiKey, 'Authorization' => 'Bearer '.$apiKey]);
            }
            $response = $req->get("{$serviceUrl}/api/sessions");
            if ($response->successful()) {
                $nodeServiceOnline = true;
                $liveNodeSessions = $response->json('sessions', []);
            }
        } catch (\Throwable) {
            $nodeServiceOnline = false;
        }

        // Check Reverb Socket status from config
        $reverbOnline = false;
        $reverbHost = (string) config('reverb.servers.reverb.host', '127.0.0.1');
        if ($reverbHost === '' || $reverbHost === '0.0.0.0') {
            $reverbHost = '127.0.0.1';
        }
        $reverbPort = (int) config('reverb.servers.reverb.port', config('reverb.apps.apps.0.options.port', 8080));

        try {
            $socket = @fsockopen($reverbHost, $reverbPort, $errno, $errstr, 1);
            if ($socket) {
                $reverbOnline = true;
                fclose($socket);
            }
        } catch (\Throwable) {
            $reverbOnline = false;
        }

        // Queue & Horizon Health
        $queueHealth = $this->resolveQueueHealth();

        $businessesSearch = trim((string) $request->query('businesses_search', ''));
        $usersSearch = trim((string) $request->query('users_search', ''));

        // 4. Businesses List
        $businessesQuery = Business::with(['user:id,name,email', 'whatsappAccount', 'telegramAccount', 'facebookAccount', 'instagramAccount', 'tiktokAccount'])
            ->withCount(['contacts', 'conversations']);

        if ($businessesSearch !== '') {
            $businessesQuery->where(function ($query) use ($businessesSearch): void {
                $query->where('name', 'like', "%{$businessesSearch}%")
                    ->orWhereHas('user', function ($userQuery) use ($businessesSearch): void {
                        $userQuery->where('name', 'like', "%{$businessesSearch}%")
                            ->orWhere('email', 'like', "%{$businessesSearch}%");
                    });
            });
        }

        $businesses = $businessesQuery
            ->latest()
            ->paginate(15, ['*'], 'businesses_page')
            ->withQueryString();

        // 5. Users List
        $usersQuery = User::with(['activeSubscription.plan'])
            ->withCount('businesses');

        if ($usersSearch !== '') {
            $usersQuery->where(function ($query) use ($usersSearch): void {
                $query->where('name', 'like', "%{$usersSearch}%")
                    ->orWhere('email', 'like', "%{$usersSearch}%");
            });
        }

        $users = $usersQuery
            ->latest()
            ->paginate(15, ['*'], 'users_page')
            ->withQueryString();

        // 6. Plans List
        $plans = Plan::withCount('subscriptions')->get();

        // 7. All Users simple list for dropdown selects
        $allUsersSimple = User::select(['id', 'name', 'email'])->orderBy('name')->get();

        // 8. Platform Apps & Gateway Integrations (Never expose raw secrets in Inertia props)
        $metaSecret = (string) (SystemSetting::get('meta_app_secret') ?: config('services.meta.client_secret') ?: config('services.meta.app_secret') ?: '');
        $tiktokSecret = (string) (SystemSetting::get('tiktok_client_secret') ?: config('services.tiktok.client_secret') ?: '');
        $googleSecret = (string) (SystemSetting::get('google_client_secret') ?: config('services.google.client_secret') ?: '');
        $groqKey = (string) (SystemSetting::get('groq_api_key') ?: config('services.groq.key') ?: '');
        $fawryKey = (string) (SystemSetting::get('fawry_security_key') ?: config('services.fawry.security_key') ?: '');

        $appSettings = [
            'meta' => [
                'app_id' => (string) SystemSetting::get('meta_app_id', config('services.meta.client_id') ?? config('services.meta.app_id') ?? ''),
                'app_secret' => '',
                'has_app_secret' => $metaSecret !== '',
                'app_secret_preview' => $this->maskSecret($metaSecret),
                'verify_token' => (string) SystemSetting::get('meta_webhook_verify_token', config('services.meta.verify_token') ?? ''),
                'webhook_url' => url('/webhooks/meta'),
                'redirect_uri' => url('/channels/meta/callback'),
            ],
            'tiktok' => [
                'client_key' => (string) SystemSetting::get('tiktok_client_key', config('services.tiktok.client_key') ?? ''),
                'client_secret' => '',
                'has_client_secret' => $tiktokSecret !== '',
                'client_secret_preview' => $this->maskSecret($tiktokSecret),
                'redirect_uri' => url('/channels/tiktok/callback'),
                'webhook_url' => url('/webhooks/tiktok'),
            ],
            'google' => [
                'client_id' => (string) SystemSetting::get('google_client_id', config('services.google.client_id') ?? ''),
                'client_secret' => '',
                'has_client_secret' => $googleSecret !== '',
                'client_secret_preview' => $this->maskSecret($googleSecret),
                'enabled' => filter_var(SystemSetting::get('google_auth_enabled', true), FILTER_VALIDATE_BOOLEAN),
                'redirect_uri' => url('/auth/google/callback'),
            ],
            'groq' => [
                'api_key' => '',
                'has_api_key' => $groqKey !== '',
                'api_key_preview' => $this->maskSecret($groqKey),
                'model' => (string) SystemSetting::get('groq_model', 'llama-3.3-70b-versatile'),
                'enabled' => filter_var(SystemSetting::get('groq_enabled', true), FILTER_VALIDATE_BOOLEAN),
            ],
            'fawry' => [
                'merchant_code' => (string) SystemSetting::get('fawry_merchant_code', config('services.fawry.merchant_code', '1014316')),
                'security_key' => '',
                'has_security_key' => $fawryKey !== '',
                'security_key_preview' => $this->maskSecret($fawryKey),
                'merchant_wallet' => (string) SystemSetting::get('fawry_merchant_wallet', config('services.fawry.merchant_wallet', '')),
                'mode' => (string) SystemSetting::get('fawry_mode', config('services.fawry.mode', 'sandbox')),
                'webhook_url' => url('/webhooks/fawry'),
            ],
        ];

        // 9. Financial transactions
        $paymentTransactions = PaymentTransaction::with(['user:id,name,email', 'plan:id,name'])
            ->latest()
            ->limit(20)
            ->get();

        return Inertia::render('SuperAdmin/Index', [
            'metrics' => [
                'total_users' => $totalUsers,
                'total_businesses' => $totalBusinesses,
                'total_messages' => $totalMessages,
                'total_contacts' => $totalContacts,
                'total_plans' => $totalPlans,
                'channels' => [
                    'whatsapp' => $whatsappConnected,
                    'telegram' => $telegramConnected,
                    'facebook' => $facebookConnected,
                    'instagram' => $instagramConnected,
                    'tiktok' => $tiktokConnected,
                    'total' => $whatsappConnected + $telegramConnected + $facebookConnected + $instagramConnected + $tiktokConnected,
                ],
            ],
            'health' => [
                'node_baileys' => $nodeServiceOnline,
                'reverb_websockets' => $reverbOnline,
                'reverb_port' => $reverbPort,
                'queue_worker' => $queueHealth['queue_worker'],
                'pending_jobs' => $queueHealth['pending_jobs'],
                'failed_jobs' => $queueHealth['failed_jobs'],
                'live_sessions' => $liveNodeSessions,
            ],
            'businesses' => $businesses,
            'users' => $users,
            'plans' => $plans,
            'allUsersSimple' => $allUsersSimple,
            'appSettings' => $appSettings,
            'fawrySettings' => $appSettings['fawry'],
            'paymentTransactions' => $paymentTransactions,
            'filters' => [
                'businesses_search' => $businessesSearch,
                'users_search' => $usersSearch,
            ],
        ]);
    }

    /**
     * Update Meta (Facebook & Instagram) App settings.
     */
    public function updateMetaSettings(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'app_id' => ['nullable', 'string', 'max:255'],
            'app_secret' => ['nullable', 'string', 'max:255'],
            'verify_token' => ['nullable', 'string', 'max:255'],
        ]);

        SystemSetting::set('meta_app_id', trim((string) ($validated['app_id'] ?? '')), 'meta');

        $newSecret = trim((string) ($validated['app_secret'] ?? ''));
        if ($newSecret !== '') {
            SystemSetting::set('meta_app_secret', $newSecret, 'meta');
        }

        $verifyToken = trim((string) ($validated['verify_token'] ?? ''));
        if ($verifyToken !== '') {
            SystemSetting::set('meta_webhook_verify_token', $verifyToken, 'meta');
        }

        return back()->with('success', 'تم حفظ وتحديث إعدادات تطبيق Meta (Facebook & Instagram) بنجاح.');
    }

    /**
     * Update TikTok App settings.
     */
    public function updateTikTokSettings(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'client_key' => ['nullable', 'string', 'max:255'],
            'client_secret' => ['nullable', 'string', 'max:255'],
        ]);

        SystemSetting::set('tiktok_client_key', trim((string) ($validated['client_key'] ?? '')), 'tiktok');

        $newSecret = trim((string) ($validated['client_secret'] ?? ''));
        if ($newSecret !== '') {
            SystemSetting::set('tiktok_client_secret', $newSecret, 'tiktok');
        }

        return back()->with('success', 'تم حفظ وتحديث إعدادات تطبيق TikTok بنجاح.');
    }

    /**
     * Update Google Authentication App settings.
     */
    public function updateGoogleSettings(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'client_id' => ['nullable', 'string', 'max:255'],
            'client_secret' => ['nullable', 'string', 'max:255'],
            'enabled' => ['required', 'boolean'],
        ]);

        SystemSetting::set('google_client_id', trim((string) ($validated['client_id'] ?? '')), 'google');

        $newSecret = trim((string) ($validated['client_secret'] ?? ''));
        if ($newSecret !== '') {
            SystemSetting::set('google_client_secret', $newSecret, 'google');
        }

        SystemSetting::set('google_auth_enabled', $validated['enabled'], 'google');

        return back()->with('success', 'تم حفظ وتحديث إعدادات تطبيق Google بنجاح.');
    }

    /**
     * Update Groq Cloud AI settings.
     */
    public function updateGroqSettings(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'api_key' => ['nullable', 'string', 'max:255'],
            'model' => ['required', 'string', 'max:100'],
            'enabled' => ['required', 'boolean'],
        ]);

        $newApiKey = trim((string) ($validated['api_key'] ?? ''));
        if ($newApiKey !== '') {
            SystemSetting::set('groq_api_key', $newApiKey, 'groq');
        }

        SystemSetting::set('groq_model', trim((string) $validated['model']), 'groq');
        SystemSetting::set('groq_enabled', $validated['enabled'], 'groq');

        return back()->with('success', 'تم حفظ وتحديث إعدادات Groq للذكاء الاصطناعي بنجاح.');
    }

    /**
     * Update Fawry Payment Gateway settings.
     */
    public function updateFawrySettings(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'merchant_code' => ['required', 'string', 'max:255'],
            'security_key' => ['nullable', 'string', 'max:255'],
            'merchant_wallet' => ['nullable', 'string', 'max:255'],
            'mode' => ['required', 'in:sandbox,live'],
        ]);

        SystemSetting::set('fawry_merchant_code', trim((string) $validated['merchant_code']), 'fawry');

        $newSecurityKey = trim((string) ($validated['security_key'] ?? ''));
        if ($newSecurityKey !== '') {
            SystemSetting::set('fawry_security_key', $newSecurityKey, 'fawry');
        }

        SystemSetting::set('fawry_merchant_wallet', trim((string) ($validated['merchant_wallet'] ?? '')), 'fawry');
        SystemSetting::set('fawry_mode', $validated['mode'], 'fawry');

        return back()->with('success', 'تم حفظ وتحديث إعدادات بوابة فوري بنجاح.');
    }

    /**
     * Store new User from Super Admin.
     */
    public function storeUser(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:6'],
            'plan_id' => ['nullable', 'exists:plans,id'],
        ]);

        $user = DB::transaction(function () use ($validated): User {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
                'is_super_admin' => false,
                'email_verified_at' => now(),
            ]);

            if (! empty($validated['plan_id'])) {
                $plan = Plan::findOrFail((int) $validated['plan_id']);
                $this->activateSubscriptionForUser($user, $plan, 12);
            }

            return $user;
        });

        return back()->with('success', "تم إنشاء المستخدم {$user->name} بنجاح.");
    }

    /**
     * Update User from Super Admin.
     */
    public function updateUser(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email,'.$user->id],
            'password' => ['nullable', 'string', 'min:6'],
            'plan_id' => ['nullable', 'exists:plans,id'],
        ]);

        DB::transaction(function () use ($validated, $user): void {
            $updateData = [
                'name' => $validated['name'],
                'email' => $validated['email'],
            ];

            if (! empty($validated['password'])) {
                $updateData['password'] = Hash::make($validated['password']);
            }

            $user->update($updateData);

            if (! empty($validated['plan_id'])) {
                $planId = (int) $validated['plan_id'];
                $currentActive = $user->activeSubscription()->first();

                if (! $currentActive || (int) $currentActive->plan_id !== $planId || $currentActive->status !== 'active') {
                    $plan = Plan::findOrFail($planId);
                    $this->activateSubscriptionForUser($user, $plan, 12);
                }
            }
        });

        return back()->with('success', "تم تحديث بيانات المستخدم {$user->name} بنجاح.");
    }

    /**
     * Delete User.
     */
    public function destroyUser(Request $request, User $user): RedirectResponse
    {
        $currentAdmin = $request->user('web');

        if ($currentAdmin->id === $user->id) {
            return back()->with('error', 'لا يمكنك حذف حسابك الشخصي الحالي.');
        }

        if ($user->is_super_admin) {
            $otherAdminsCount = User::where('is_super_admin', true)->where('id', '!=', $user->id)->count();
            if ($otherAdminsCount === 0) {
                return back()->with('error', 'لا يمكنك حذف الأدمن الوحيد للنظام.');
            }
        }

        $userName = $user->name;
        $user->delete();

        return back()->with('success', "تم حذف المستخدم {$userName} بنجاح.");
    }

    /**
     * Assign / Change User Subscription Plan.
     */
    public function assignUserPlan(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'plan_id' => ['required', 'exists:plans,id'],
            'duration_months' => ['nullable', 'integer', 'min:1', 'max:120'],
        ]);

        $months = (int) ($validated['duration_months'] ?? 12);
        $plan = Plan::findOrFail((int) $validated['plan_id']);

        $this->activateSubscriptionForUser($user, $plan, $months);

        return back()->with('success', "تم تعيين الباقة للمستخدم {$user->name} بنجاح.");
    }

    /**
     * Store new Business from Super Admin.
     */
    public function storeBusiness(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'user_id' => ['required', 'exists:users,id'],
        ]);

        $business = Business::create([
            'name' => $validated['name'],
            'user_id' => $validated['user_id'],
        ]);

        return back()->with('success', "تم إنشاء المتجر {$business->name} بنجاح.");
    }

    /**
     * Update Business from Super Admin.
     */
    public function updateBusiness(Request $request, Business $business): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'user_id' => ['required', 'exists:users,id'],
        ]);

        $business->update([
            'name' => $validated['name'],
            'user_id' => $validated['user_id'],
        ]);

        return back()->with('success', "تم تحديث بيانات المتجر {$business->name} بنجاح.");
    }

    /**
     * Delete Business from Super Admin.
     */
    public function destroyBusiness(Business $business): RedirectResponse
    {
        $name = $business->name;
        $business->delete();

        return back()->with('success', "تم حذف المتجر {$name} وجميع بياناته المرتبطة.");
    }

    /**
     * Store Pricing Plan.
     */
    public function storePlan(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'in:standard,premium'],
            'description' => ['nullable', 'string', 'max:1000'],
            'max_businesses' => ['nullable', 'integer', 'min:1'],
            'monthly_message_quota' => ['nullable', 'integer', 'min:0'],
            'monthly_ai_quota' => ['nullable', 'integer', 'min:0'],
            'daily_summarize_limit' => ['nullable', 'integer', 'min:0'],
            'price_monthly' => ['required', 'numeric', 'min:0'],
            'price_yearly' => ['required', 'numeric', 'min:0'],
            'features' => ['nullable', 'array'],
            'is_active' => ['nullable', 'boolean'],
            'is_trial_default' => ['nullable', 'boolean'],
        ]);

        $isTrialDefault = (bool) ($validated['is_trial_default'] ?? false);
        $dailySummarizeLimit = array_key_exists('daily_summarize_limit', $validated)
            ? $this->nullableInt($validated['daily_summarize_limit'])
            : 20;

        $plan = DB::transaction(function () use ($validated, $isTrialDefault, $dailySummarizeLimit): Plan {
            $plan = Plan::create([
                'name' => $validated['name'],
                'type' => $validated['type'],
                'description' => $validated['description'] ?? null,
                'max_businesses' => $this->nullableInt($validated['max_businesses'] ?? null),
                'monthly_message_quota' => $this->nullableInt($validated['monthly_message_quota'] ?? null),
                'monthly_ai_quota' => $this->nullableInt($validated['monthly_ai_quota'] ?? null),
                'daily_summarize_limit' => $dailySummarizeLimit,
                'price_monthly' => $validated['price_monthly'],
                'price_yearly' => $validated['price_yearly'],
                'features' => $validated['features'] ?? [],
                'is_active' => (bool) ($validated['is_active'] ?? true),
                'is_trial_default' => $isTrialDefault,
            ]);

            if ($isTrialDefault) {
                Plan::where('id', '!=', $plan->id)
                    ->where('is_trial_default', true)
                    ->update(['is_trial_default' => false]);
            }

            return $plan;
        });

        return back()->with('success', "تمت إضافة باقة التسعير {$plan->name} بنجاح.");
    }

    /**
     * Update Pricing Plan.
     */
    public function updatePlan(Request $request, Plan $plan): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'in:standard,premium'],
            'description' => ['nullable', 'string', 'max:1000'],
            'max_businesses' => ['nullable', 'integer', 'min:1'],
            'monthly_message_quota' => ['nullable', 'integer', 'min:0'],
            'monthly_ai_quota' => ['nullable', 'integer', 'min:0'],
            'daily_summarize_limit' => ['nullable', 'integer', 'min:0'],
            'price_monthly' => ['required', 'numeric', 'min:0'],
            'price_yearly' => ['required', 'numeric', 'min:0'],
            'features' => ['nullable', 'array'],
            'is_active' => ['nullable', 'boolean'],
            'is_trial_default' => ['nullable', 'boolean'],
        ]);

        $isTrialDefault = array_key_exists('is_trial_default', $validated)
            ? (bool) $validated['is_trial_default']
            : (bool) $plan->is_trial_default;

        $dailySummarizeLimit = array_key_exists('daily_summarize_limit', $validated)
            ? $this->nullableInt($validated['daily_summarize_limit'])
            : $plan->daily_summarize_limit;

        DB::transaction(function () use ($validated, $plan, $isTrialDefault, $dailySummarizeLimit): void {
            $plan->update([
                'name' => $validated['name'],
                'type' => $validated['type'],
                'description' => $validated['description'] ?? null,
                'max_businesses' => $this->nullableInt($validated['max_businesses'] ?? null),
                'monthly_message_quota' => $this->nullableInt($validated['monthly_message_quota'] ?? null),
                'monthly_ai_quota' => $this->nullableInt($validated['monthly_ai_quota'] ?? null),
                'daily_summarize_limit' => $dailySummarizeLimit,
                'price_monthly' => $validated['price_monthly'],
                'price_yearly' => $validated['price_yearly'],
                'features' => $validated['features'] ?? [],
                'is_active' => (bool) ($validated['is_active'] ?? true),
                'is_trial_default' => $isTrialDefault,
            ]);

            if ($isTrialDefault) {
                Plan::where('id', '!=', $plan->id)
                    ->where('is_trial_default', true)
                    ->update(['is_trial_default' => false]);
            }
        });

        return back()->with('success', "تم تحديث باقة التسعير {$plan->name} بنجاح.");
    }

    /**
     * Delete Pricing Plan.
     */
    public function destroyPlan(Plan $plan): RedirectResponse
    {
        if ($plan->subscriptions()->exists()) {
            return back()->with('error', 'لا يمكن حذف باقة مرتبطة بمشتركين فعليين. يمكنك تعطيلها بدلاً من ذلك.');
        }

        $name = $plan->name;
        $plan->delete();

        return back()->with('success', "تم حذف الباقة {$name} بنجاح.");
    }

    /**
     * Toggle Plan active status.
     */
    public function togglePlanActive(Plan $plan): RedirectResponse
    {
        $plan->is_active = ! $plan->is_active;
        $plan->save();

        $status = $plan->is_active ? 'تفعيل' : 'تعطيل';

        return back()->with('success', "تم {$status} الباقة {$plan->name} بنجاح.");
    }

    /**
     * Clear application cache & optimize.
     */
    public function clearSystemCache(): RedirectResponse
    {
        Artisan::call('optimize:clear');

        return back()->with('success', 'تم تنظيف ذاكرة التخزين المؤقت (Cache) وإعادة تهيئة النظام بنجاح.');
    }

    /**
     * Impersonate / switch into a specific business as Super Admin.
     */
    public function impersonateBusiness(Business $business): RedirectResponse
    {
        session(['current_business_id' => $business->id]);

        return redirect()->route('dashboard')->with('success', "تم الدخول بنجاح لإدارة متجر: {$business->name}");
    }

    /**
     * Restart a WhatsApp instance on Node microservice.
     */
    public function restartWhatsAppSession(string $sessionId): JsonResponse
    {
        if (! preg_match('/^[a-zA-Z0-9_-]{1,64}$/', $sessionId)) {
            return response()->json([
                'status' => 'failed',
                'message' => 'معرف الجلسة غير صالح.',
            ], 422);
        }

        try {
            $serviceUrl = rtrim((string) config('services.whatsapp.service_url', 'http://127.0.0.1:3000'), '/');
            $apiKey = config('services.whatsapp.api_key');
            $req = Http::timeout(8);
            if (! empty($apiKey)) {
                $req = $req->withHeaders(['x-api-key' => $apiKey, 'Authorization' => 'Bearer '.$apiKey]);
            }
            $response = $req->post("{$serviceUrl}/api/sessions/{$sessionId}/restart");

            if ($response->successful()) {
                return response()->json([
                    'status' => 'success',
                    'message' => "تمت إعادة تشغيل الجلسة {$sessionId} بنجاح.",
                    'data' => $response->json(),
                ]);
            }

            return response()->json([
                'status' => 'failed',
                'message' => "تعذر إعادة تشغيل الجلسة {$sessionId}.",
            ], 400);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => 'failed',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Cancel previous active/trial subscriptions and create a clean active subscription with reset counters.
     */
    protected function activateSubscriptionForUser(User $user, Plan $plan, int $months = 12): Subscription
    {
        return DB::transaction(function () use ($user, $plan, $months): Subscription {
            $user->subscriptions()
                ->whereIn('status', ['active', 'trial'])
                ->update(['status' => 'cancelled']);

            return $user->subscriptions()->create([
                'plan_id' => $plan->id,
                'status' => 'active',
                'messages_limit' => $plan->monthly_message_quota,
                'messages_used' => 0,
                'ai_messages_limit' => $plan->monthly_ai_quota,
                'ai_messages_used' => 0,
                'quota_resets_at' => now()->addMonth(),
                'starts_at' => now(),
                'ends_at' => now()->addMonths($months),
            ]);
        });
    }

    /**
     * Preserve numeric zero while mapping null/empty strings to null (unlimited).
     */
    protected function nullableInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (int) $value;
    }

    /**
     * Mask sensitive credential strings for safe display in Inertia props.
     */
    protected function maskSecret(string $value): ?string
    {
        if ($value === '') {
            return null;
        }

        $length = strlen($value);
        if ($length <= 4) {
            return str_repeat('*', $length);
        }

        return str_repeat('*', max(4, min(12, $length - 4))).substr($value, -4);
    }

    /**
     * Query Horizon/Redis or fallback queue driver metrics safely.
     *
     * @return array{queue_worker: bool, pending_jobs: int, failed_jobs: int}
     */
    protected function resolveQueueHealth(): array
    {
        $queueDriver = (string) config('queue.default', 'database');

        if ($queueDriver === 'redis') {
            try {
                $masters = app(MasterSupervisorRepository::class)->all();
                $queueWorkerOnline = collect($masters)->contains(
                    fn ($master): bool => ($master->status ?? null) === 'running'
                );

                $workload = app(WorkloadRepository::class)->get();
                $pendingJobs = 0;

                if (! empty($workload)) {
                    $pendingJobs = (int) collect($workload)->sum('length');
                } else {
                    foreach (['webhooks-inbound', 'ai-replies', 'outbound-messages', 'default'] as $queueName) {
                        $pendingJobs += (int) Queue::connection('redis')->size($queueName);
                    }
                }

                $failedJobs = (int) app(JobRepository::class)->totalFailed();

                return [
                    'queue_worker' => $queueWorkerOnline,
                    'pending_jobs' => $pendingJobs,
                    'failed_jobs' => $failedJobs,
                ];
            } catch (\Throwable) {
                return [
                    'queue_worker' => false,
                    'pending_jobs' => 0,
                    'failed_jobs' => (int) DB::table('failed_jobs')->count(),
                ];
            }
        }

        return [
            'queue_worker' => false,
            'pending_jobs' => $queueDriver === 'database' ? (int) DB::table('jobs')->count() : 0,
            'failed_jobs' => (int) DB::table('failed_jobs')->count(),
        ];
    }
}
