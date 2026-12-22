<?php

namespace App\Services;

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
use App\Models\WalletTopupRequest;
use App\Models\WhatsappAccount;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Horizon\Contracts\JobRepository;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use Laravel\Horizon\Contracts\WorkloadRepository;

/**
 * منطق مركز القيادة والإدارة العليا المشترك بين واجهة الـ API ولوحة التحكم.
 */
class SuperAdminService
{
    /**
     * تجميع بيانات مركز القيادة مع البحث والترقيم وقناع الأسرار.
     *
     * @return array<string, mixed>
     */
    public function getOverviewData(string $businessesSearch = '', string $usersSearch = ''): array
    {
        $totalUsers = User::count();
        $totalBusinesses = Business::count();
        $totalMessages = Message::count();
        $totalContacts = Contact::count();
        $totalPlans = Plan::count();

        $whatsappConnected = WhatsappAccount::withoutGlobalScopes()->where('status', 'connected')->count();
        $telegramConnected = TelegramAccount::withoutGlobalScopes()->where('status', 'connected')->count();
        $facebookConnected = FacebookAccount::withoutGlobalScopes()->where('status', 'connected')->count();
        $instagramConnected = InstagramAccount::withoutGlobalScopes()->where('status', 'connected')->count();
        $tiktokConnected = TiktokAccount::withoutGlobalScopes()->where('status', 'connected')->count();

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

        $queueHealth = $this->resolveQueueHealth();

        $businessesQuery = Business::with(['user:id,name,email,wallet_balance,free_ai_balance', 'whatsappAccount', 'telegramAccount', 'facebookAccount', 'instagramAccount', 'tiktokAccount'])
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

        $plans = Plan::withCount('subscriptions')->get();
        $allUsersSimple = User::select(['id', 'name', 'email'])->orderBy('name')->get();

        $metaSecret = (string) (SystemSetting::get('meta_app_secret') ?: config('services.meta.client_secret') ?: config('services.meta.app_secret') ?: '');
        $tiktokSecret = (string) (SystemSetting::get('tiktok_client_secret') ?: config('services.tiktok.client_secret') ?: '');
        $googleSecret = (string) (SystemSetting::get('google_client_secret') ?: config('services.google.client_secret') ?: '');
        $groqKey = (string) (SystemSetting::get('groq_api_key') ?: config('services.groq.key') ?: '');
        $fawryKey = (string) (SystemSetting::get('fawry_security_key') ?: config('services.fawry.security_key') ?: '');

        $metaOAuthService = app(MetaOAuthService::class);
        $tiktokOAuthService = app(TikTokOAuthService::class);

        $appSettings = [
            'meta' => [
                'app_id' => (string) SystemSetting::get('meta_app_id', config('services.meta.client_id') ?? config('services.meta.app_id') ?? ''),
                'app_secret' => '',
                'has_app_secret' => $metaSecret !== '',
                'app_secret_preview' => $this->maskSecret($metaSecret),
                'config_id' => (string) ($metaOAuthService->getConfigId() ?? ''),
                'oauth_mode' => $metaOAuthService->getOAuthMode(),
                'scopes' => (string) SystemSetting::get('meta_scopes', config('services.meta.scopes') ?? ''),
                'active_scopes' => $metaOAuthService->getScopes(),
                'default_scopes' => MetaOAuthService::SCOPES,
                'dev_scopes' => MetaOAuthService::DEV_SCOPES,
                'verify_token' => (string) SystemSetting::get('meta_webhook_verify_token', config('services.meta.verify_token') ?? ''),
                'webhook_url' => url('/webhooks/meta'),
                'redirect_uri' => $metaOAuthService->getDefaultRedirectUri(),
                'login_redirect_uri' => route('auth.facebook.callback'),
            ],
            'tiktok' => [
                'client_key' => (string) SystemSetting::get('tiktok_client_key', config('services.tiktok.client_key') ?? ''),
                'client_secret' => '',
                'has_client_secret' => $tiktokSecret !== '',
                'client_secret_preview' => $this->maskSecret($tiktokSecret),
                'scopes' => (string) SystemSetting::get('tiktok_scopes', config('services.tiktok.scopes') ?? ''),
                'active_scopes' => $tiktokOAuthService->getScopes(),
                'optional_scopes' => TikTokOAuthService::OPTIONAL_SCOPES,
                'redirect_uri' => $tiktokOAuthService->getDefaultRedirectUri(),
                'webhook_url' => url('/webhooks/tiktok'),
            ],
            'google' => [
                'client_id' => (string) SystemSetting::get('google_client_id', config('services.google.client_id') ?? ''),
                'client_secret' => '',
                'has_client_secret' => $googleSecret !== '',
                'client_secret_preview' => $this->maskSecret($googleSecret),
                'enabled' => filter_var(SystemSetting::get('google_auth_enabled', false), FILTER_VALIDATE_BOOLEAN),
                'redirect_uri' => app(GoogleAuthService::class)->getRedirectUri(),
            ],
            'groq' => [
                'api_key' => '',
                'has_api_key' => $groqKey !== '',
                'api_key_preview' => $this->maskSecret($groqKey),
                'model' => (string) SystemSetting::get('groq_model', 'llama-3.3-70b-versatile'),
                'enabled' => filter_var(SystemSetting::get('groq_enabled', true), FILTER_VALIDATE_BOOLEAN),
            ],
            'fawry' => [
                'merchant_code' => (string) SystemSetting::get('fawry_merchant_code', config('services.fawry.merchant_code', '')),
                'security_key' => '',
                'has_security_key' => $fawryKey !== '',
                'security_key_preview' => $this->maskSecret($fawryKey),
                'merchant_wallet' => (string) SystemSetting::get('fawry_merchant_wallet', config('services.fawry.merchant_wallet', '')),
                'mode' => (string) SystemSetting::get('fawry_mode', config('services.fawry.mode', 'sandbox')),
                'webhook_url' => url('/webhooks/fawry'),
            ],
        ];

        $paymentTransactions = PaymentTransaction::with(['user:id,name,email', 'plan:id,name'])
            ->latest()
            ->limit(20)
            ->get();

        $manualGateways = app(WalletService::class)->getManualGatewaySettings();
        $appSettings['manual_gateways'] = $manualGateways;
        $appSettings['firebase'] = app(PushNotificationService::class)->getMaskedConfig();
        $pendingTopupRequestsCount = WalletTopupRequest::where('status', 'pending')->count();

        return [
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
            'aiPricing' => app(AiBillingService::class)->getPricingSettings(),
            'manualGateways' => $manualGateways,
            'pendingTopupRequestsCount' => $pendingTopupRequestsCount,
            'fawrySettings' => $appSettings['fawry'],
            'paymentTransactions' => $paymentTransactions,
            'filters' => [
                'businesses_search' => $businessesSearch,
                'users_search' => $usersSearch,
            ],
        ];
    }

    /**
     * Cancel previous active/trial subscriptions and create a clean active subscription with reset counters.
     */
    public function activateSubscriptionForUser(User $user, Plan $plan, int $months = 12): Subscription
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
    public function nullableInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (int) $value;
    }

    /**
     * Mask sensitive credential strings for safe API display.
     */
    public function maskSecret(string $value): ?string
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
    public function resolveQueueHealth(): array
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
