<?php

namespace App\Services;

use App\Models\AddonPack;
use App\Models\AdminAuditLog;
use App\Models\AiUsageLog;
use App\Models\Business;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\FacebookAccount;
use App\Models\InstagramAccount;
use App\Models\Message;
use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Models\Plan;
use App\Models\Product;
use App\Models\Subscription;
use App\Models\SystemSetting;
use App\Models\TeamMember;
use App\Models\TelegramAccount;
use App\Models\TiktokAccount;
use App\Models\User;
use App\Models\WalletTopupRequest;
use App\Models\WalletTransaction;
use App\Models\WhatsappAccount;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Laravel\Horizon\Contracts\JobRepository;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use Laravel\Horizon\Contracts\WorkloadRepository;

/**
 * منطق مركز القيادة والإدارة العليا المشترك بين واجهة الـ API ولوحة التحكم.
 */
class SuperAdminService
{
    /**
     * تجميع بيانات مركز القيادة الكاملة (توافق رجعي مع /admin/overview).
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

        $channels = $this->getChannelCounts();
        $health = $this->getInfrastructureHealth(true);

        $businessesQuery = Business::with(['user:id,name,email,wallet_balance,free_ai_balance', 'whatsappAccount', 'telegramAccount', 'facebookAccount', 'instagramAccount', 'tiktokAccount'])
            ->withCount(['contacts', 'conversations', 'teamMembers']);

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
        $appSettings = $this->getMaskedIntegrationSettings();

        $paymentTransactions = PaymentTransaction::with(['user:id,name,email', 'plan:id,name'])
            ->latest()
            ->limit(20)
            ->get();

        $manualGateways = $appSettings['manual_gateways'];
        $pendingTopupRequestsCount = Schema::hasTable('wallet_topup_requests')
            ? WalletTopupRequest::where('status', 'pending')->count()
            : 0;

        return [
            'metrics' => [
                'total_users' => $totalUsers,
                'total_businesses' => $totalBusinesses,
                'total_messages' => $totalMessages,
                'total_contacts' => $totalContacts,
                'total_plans' => $totalPlans,
                'channels' => $channels,
            ],
            'health' => $health,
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
     * Lightweight KPIs, channel counts, live health, and recent activity for Page 1 (/admin/dashboard).
     *
     * @return array<string, mixed>
     */
    public function getDashboardData(): array
    {
        $now = now();
        $todayStart = $now->copy()->startOfDay();
        $sevenDaysAgo = $now->copy()->subDays(7);
        $thirtyDaysAgo = $now->copy()->subDays(30);
        $trendStart = $now->copy()->subDays(13)->startOfDay();

        $totalUsers = User::count();
        $suspendedUsers = User::where('is_suspended', true)->count();
        $activeUsers = max(0, $totalUsers - $suspendedUsers);
        $newUsersToday = User::where('created_at', '>=', $todayStart)->count();
        $newUsers7d = User::where('created_at', '>=', $sevenDaysAgo)->count();
        $newUsers30d = User::where('created_at', '>=', $thirtyDaysAgo)->count();

        $totalWalletBalance = round((float) User::sum('wallet_balance'), 2);
        $totalFreeAiBalance = round((float) User::sum('free_ai_balance'), 2);

        $totalBusinesses = Business::count();
        $suspendedBusinesses = Business::where('is_suspended', true)->count();
        $activeBusinesses = max(0, $totalBusinesses - $suspendedBusinesses);
        $newBusinesses7d = Business::where('created_at', '>=', $sevenDaysAgo)->count();

        $totalTeamMembers = TeamMember::count();
        $activeTeamMembers = TeamMember::where('is_active', true)->count();

        $totalMessages = Message::withoutGlobalScopes()->count();
        $messagesToday = Message::withoutGlobalScopes()->where('created_at', '>=', $todayStart)->count();
        $messages7d = Message::withoutGlobalScopes()->where('created_at', '>=', $sevenDaysAgo)->count();
        $totalContacts = Contact::withoutGlobalScopes()->count();

        $totalConversations = Conversation::withoutGlobalScopes()->count();
        $escalatedConversations = Conversation::withoutGlobalScopes()->where('needs_human_attention', true)->count();

        $totalProducts = Schema::hasTable('products') ? Product::withoutGlobalScopes()->count() : 0;
        $totalOrders = Schema::hasTable('orders') ? Order::withoutGlobalScopes()->count() : 0;
        $ordersRevenueEgp = Schema::hasTable('orders')
            ? round((float) Order::withoutGlobalScopes()->whereIn('status', ['confirmed', 'shipped', 'delivered'])->sum('total_amount'), 2)
            : 0.0;

        $activeSubscriptions = Subscription::with('plan:id,name,type,price_monthly,price_yearly')
            ->whereIn('status', ['active', 'trial'])
            ->where(function ($q): void {
                $q->whereNull('ends_at')->orWhere('ends_at', '>', now());
            })
            ->get();

        $subscriptionsActiveCount = 0;
        $subscriptionsTrialCount = 0;
        $subscriptionsExpiringSoon = 0;
        $mrr = 0.0;
        $planMrrMap = [];
        $planCountMap = [];

        foreach ($activeSubscriptions as $sub) {
            if ($sub->status === 'trial') {
                $subscriptionsTrialCount++;
            } else {
                $subscriptionsActiveCount++;
            }

            if ($sub->ends_at && $sub->ends_at->isFuture() && $sub->ends_at->lte($now->copy()->addDays(7))) {
                $subscriptionsExpiringSoon++;
            }

            if (! $sub->plan) {
                continue;
            }

            $isYearly = $sub->starts_at && $sub->ends_at && $sub->starts_at->diffInDays($sub->ends_at) >= 180;
            $contribution = $isYearly
                ? ((float) $sub->plan->price_yearly / 12)
                : (float) $sub->plan->price_monthly;

            $mrr += $contribution;
            $pid = (int) $sub->plan->id;
            $planMrrMap[$pid] = ($planMrrMap[$pid] ?? 0.0) + $contribution;
            $planCountMap[$pid] = ($planCountMap[$pid] ?? 0) + 1;
        }

        $subscriptionsFrozenCount = Subscription::where('status', 'frozen')
            ->count();

        $plansBreakdown = Plan::orderBy('price_monthly')
            ->get(['id', 'name', 'type', 'price_monthly', 'is_active'])
            ->map(fn (Plan $p): array => [
                'id' => $p->id,
                'name' => $p->name,
                'type' => $p->type,
                'price_monthly' => round((float) $p->price_monthly, 2),
                'is_active' => (bool) $p->is_active,
                'active_subscribers_count' => (int) ($planCountMap[$p->id] ?? 0),
                'mrr_contribution_egp' => round((float) ($planMrrMap[$p->id] ?? 0), 2),
            ])
            ->values()
            ->all();

        $totalWalletDeposits = 0.0;
        $walletDeposits30d = 0.0;
        if (Schema::hasTable('wallet_transactions')) {
            $totalWalletDeposits = (float) WalletTransaction::where('type', 'topup')
                ->where('direction', 'credit')
                ->sum('amount_egp');
            $walletDeposits30d = (float) WalletTransaction::where('type', 'topup')
                ->where('direction', 'credit')
                ->where('created_at', '>=', $thirtyDaysAgo)
                ->sum('amount_egp');
        }

        $paidTransactions30d = round((float) PaymentTransaction::where('status', 'paid')
            ->where('created_at', '>=', $thirtyDaysAgo)
            ->sum('amount'), 2);

        $aiRevenueEgp = 0.0;
        $aiRawCostUsd = 0.0;
        $aiRawCostEgp = 0.0;
        $aiProfitEgp = 0.0;
        $aiCallsCount = 0;
        $aiCallsToday = 0;
        $aiTokensTotal = 0;

        if (Schema::hasTable('ai_usage_logs')) {
            $aiAgg = AiUsageLog::selectRaw(
                'COUNT(*) as calls_count, COALESCE(SUM(charged_cost_egp), 0) as revenue_egp, COALESCE(SUM(raw_cost_usd), 0) as raw_cost_usd, COALESCE(SUM(raw_cost_usd * exchange_rate), 0) as raw_cost_egp, COALESCE(SUM(prompt_tokens + completion_tokens), 0) as tokens_total'
            )->first();

            $aiCallsCount = (int) ($aiAgg?->calls_count ?? 0);
            $aiRevenueEgp = round((float) ($aiAgg?->revenue_egp ?? 0), 2);
            $aiRawCostUsd = round((float) ($aiAgg?->raw_cost_usd ?? 0), 6);
            $aiRawCostEgp = round((float) ($aiAgg?->raw_cost_egp ?? 0), 2);
            $aiProfitEgp = round($aiRevenueEgp - $aiRawCostEgp, 2);
            $aiTokensTotal = (int) ($aiAgg?->tokens_total ?? 0);
            $aiCallsToday = AiUsageLog::where('created_at', '>=', $todayStart)->count();
        }

        $aiMarginPct = $aiRevenueEgp > 0 ? round(($aiProfitEgp / $aiRevenueEgp) * 100, 1) : 0.0;

        $pendingTopupsCount = 0;
        $pendingTopupsAmount = 0.0;
        $pendingTopups = collect();
        if (Schema::hasTable('wallet_topup_requests')) {
            $pendingTopupsCount = WalletTopupRequest::where('status', 'pending')->count();
            $pendingTopupsAmount = round((float) WalletTopupRequest::where('status', 'pending')->sum('amount_egp'), 2);
            $pendingTopups = WalletTopupRequest::with('user:id,name,email')
                ->where('status', 'pending')
                ->latest('id')
                ->limit(5)
                ->get();
        }

        // 14-day daily trend series (DB-agnostic PHP grouping for SQLite & MySQL parity)
        $dates = [];
        $labels = [];
        $msgBuckets = [];
        $userBuckets = [];
        $revBuckets = [];
        $aiRevBuckets = [];

        for ($i = 13; $i >= 0; $i--) {
            $d = $now->copy()->subDays($i);
            $key = $d->format('Y-m-d');
            $dates[] = $key;
            $labels[] = $d->format('d/m');
            $msgBuckets[$key] = 0;
            $userBuckets[$key] = 0;
            $revBuckets[$key] = 0.0;
            $aiRevBuckets[$key] = 0.0;
        }

        foreach (Message::withoutGlobalScopes()->where('created_at', '>=', $trendStart)->pluck('created_at') as $ts) {
            $k = $ts?->format('Y-m-d');
            if ($k && array_key_exists($k, $msgBuckets)) {
                $msgBuckets[$k]++;
            }
        }

        foreach (User::where('created_at', '>=', $trendStart)->pluck('created_at') as $ts) {
            $k = $ts?->format('Y-m-d');
            if ($k && array_key_exists($k, $userBuckets)) {
                $userBuckets[$k]++;
            }
        }

        foreach (PaymentTransaction::where('status', 'paid')->where('created_at', '>=', $trendStart)->get(['amount', 'created_at']) as $tx) {
            $k = $tx->created_at?->format('Y-m-d');
            if ($k && array_key_exists($k, $revBuckets)) {
                $revBuckets[$k] = round($revBuckets[$k] + (float) $tx->amount, 2);
            }
        }

        if (Schema::hasTable('ai_usage_logs')) {
            foreach (AiUsageLog::where('created_at', '>=', $trendStart)->get(['charged_cost_egp', 'created_at']) as $log) {
                $k = $log->created_at?->format('Y-m-d');
                if ($k && array_key_exists($k, $aiRevBuckets)) {
                    $aiRevBuckets[$k] = round($aiRevBuckets[$k] + (float) $log->charged_cost_egp, 4);
                }
            }
        }

        $health = $this->getInfrastructureHealth(true);
        $liveSessions = $health['live_sessions'] ?? [];
        $health['live_sessions_count'] = is_array($liveSessions) ? count($liveSessions) : 0;
        unset($health['live_sessions']);

        $recentBusinesses = Business::with([
            'user:id,name,email,wallet_balance',
            'whatsappAccount:id,business_id,status',
            'telegramAccount:id,business_id,status',
            'facebookAccount:id,business_id,status',
            'instagramAccount:id,business_id,status',
            'tiktokAccount:id,business_id,status',
        ])
            ->withCount(['contacts', 'conversations', 'orders', 'products'])
            ->latest()
            ->limit(6)
            ->get();

        $recentUsers = User::query()
            ->with('activeSubscription.plan:id,name')
            ->withCount('businesses')
            ->latest()
            ->limit(6)
            ->get(['id', 'name', 'email', 'wallet_balance', 'free_ai_balance', 'is_suspended', 'created_at']);

        $recentTransactions = PaymentTransaction::with(['user:id,name,email', 'plan:id,name'])
            ->latest()
            ->limit(6)
            ->get();

        $recentAuditLogs = Schema::hasTable('admin_audit_logs')
            ? AdminAuditLog::with('admin:id,name,email')
                ->latest('id')
                ->limit(10)
                ->get()
            : collect();

        return [
            'kpis' => [
                'total_users' => $totalUsers,
                'active_users' => $activeUsers,
                'suspended_users' => $suspendedUsers,
                'new_users_today' => $newUsersToday,
                'new_users_7d' => $newUsers7d,
                'new_users_30d' => $newUsers30d,
                'total_businesses' => $totalBusinesses,
                'active_businesses' => $activeBusinesses,
                'suspended_businesses' => $suspendedBusinesses,
                'new_businesses_7d' => $newBusinesses7d,
                'total_team_members' => $totalTeamMembers,
                'active_team_members' => $activeTeamMembers,
                'total_messages' => $totalMessages,
                'messages_today' => $messagesToday,
                'messages_7d' => $messages7d,
                'total_contacts' => $totalContacts,
                'total_conversations' => $totalConversations,
                'escalated_conversations' => $escalatedConversations,
                'total_products' => $totalProducts,
                'total_orders' => $totalOrders,
                'orders_revenue_egp' => $ordersRevenueEgp,
                'total_plans' => Plan::count(),
                'mrr_egp' => round($mrr, 2),
                'arr_egp' => round($mrr * 12, 2),
                'subscriptions_active' => $subscriptionsActiveCount,
                'subscriptions_trial' => $subscriptionsTrialCount,
                'subscriptions_frozen' => $subscriptionsFrozenCount,
                'subscriptions_expiring_soon' => $subscriptionsExpiringSoon,
                'total_wallet_deposits_egp' => round($totalWalletDeposits, 2),
                'wallet_deposits_30d_egp' => round($walletDeposits30d, 2),
                'paid_transactions_30d_egp' => $paidTransactions30d,
                'total_wallet_balance_egp' => $totalWalletBalance,
                'total_free_ai_balance_egp' => $totalFreeAiBalance,
                'pending_topups_count' => $pendingTopupsCount,
                'pending_topups_amount_egp' => $pendingTopupsAmount,
                'ai_revenue_egp' => $aiRevenueEgp,
                'ai_raw_cost_usd' => $aiRawCostUsd,
                'ai_raw_cost_egp' => $aiRawCostEgp,
                'ai_profit_egp' => $aiProfitEgp,
                'ai_margin_pct' => $aiMarginPct,
                'ai_calls_count' => $aiCallsCount,
                'ai_calls_today' => $aiCallsToday,
                'ai_tokens_total' => $aiTokensTotal,
            ],
            'channels' => $this->getChannelCounts(),
            'plans_breakdown' => $plansBreakdown,
            'trends' => [
                'dates' => $dates,
                'labels' => $labels,
                'messages' => array_values($msgBuckets),
                'users' => array_values($userBuckets),
                'revenue_egp' => array_values($revBuckets),
                'ai_revenue_egp' => array_values($aiRevBuckets),
            ],
            'health' => $health,
            'system' => $this->getSystemAnnouncementAndMaintenance(),
            'recent_users' => $recentUsers,
            'recent_businesses' => $recentBusinesses,
            'recent_transactions' => $recentTransactions,
            'pending_topups' => $pendingTopups,
            'recent_audit_logs' => $recentAuditLogs,
            'checked_at' => $now->toIso8601String(),
        ];
    }

    /**
     * Finance & Subscriptions payload for Page 3 (/admin/finance).
     *
     * @return array<string, mixed>
     */
    public function getFinanceData(Request $request): array
    {
        $plans = Plan::withCount('subscriptions')->orderBy('price_monthly')->get();
        $addonPacks = AddonPack::orderBy('type')->orderBy('price')->get();

        $txQuery = PaymentTransaction::with(['user:id,name,email', 'plan:id,name'])->latest();
        $txSearch = trim((string) $request->query('search', ''));
        $txStatus = trim((string) $request->query('status', ''));

        if ($txSearch !== '') {
            $txQuery->where(function ($q) use ($txSearch): void {
                $q->where('reference_number', 'like', "%{$txSearch}%")
                    ->orWhere('fawry_reference_number', 'like', "%{$txSearch}%")
                    ->orWhereHas('user', function ($uq) use ($txSearch): void {
                        $uq->where('name', 'like', "%{$txSearch}%")
                            ->orWhere('email', 'like', "%{$txSearch}%");
                    });
            });
        }

        if ($txStatus !== '' && in_array($txStatus, ['pending', 'paid', 'failed', 'cancelled', 'expired'], true)) {
            $txQuery->where('status', $txStatus);
        }

        $paymentTransactions = $txQuery->paginate(15, ['*'], 'tx_page')->withQueryString();

        $topupRequests = [];
        $pendingTopupsCount = 0;

        if (Schema::hasTable('wallet_topup_requests')) {
            $topupStatus = trim((string) $request->query('topup_status', ''));
            $topupQuery = WalletTopupRequest::with(['user:id,name,email,wallet_balance', 'reviewer:id,name'])
                ->latest('id');

            if (in_array($topupStatus, WalletTopupRequest::STATUSES, true)) {
                $topupQuery->where('status', $topupStatus);
            }

            $topupRequests = $topupQuery->limit(100)->get();
            $pendingTopupsCount = WalletTopupRequest::where('status', 'pending')->count();
        }

        return [
            'plans' => $plans,
            'addonPacks' => $addonPacks,
            'paymentTransactions' => $paymentTransactions,
            'topupRequests' => $topupRequests,
            'pendingTopupsCount' => $pendingTopupsCount,
            'aiPricing' => app(AiBillingService::class)->getPricingSettings(),
        ];
    }

    /**
     * Live Baileys WhatsApp sessions merged with database accounts for Page 5 (/admin/operations/whatsapp).
     *
     * @return array<string, mixed>
     */
    public function getWhatsAppOperationsData(): array
    {
        $health = $this->getInfrastructureHealth(true, 3);
        $rawLive = $health['live_sessions'] ?? [];
        $liveMap = [];

        if (is_array($rawLive)) {
            foreach ($rawLive as $key => $info) {
                if (is_array($info)) {
                    $sessionId = (string) ($info['sessionId'] ?? $info['session_id'] ?? $key);
                    $liveMap[$sessionId] = $info;
                } else {
                    $sessionId = (string) $key;
                    $liveMap[$sessionId] = ['sessionId' => $sessionId, 'status' => (string) $info];
                }
            }
        }

        $accounts = WhatsappAccount::withoutGlobalScopes()
            ->with(['business:id,name,user_id,is_suspended', 'business.user:id,name,email'])
            ->get();

        $sessions = [];
        $seen = [];

        foreach ($accounts as $account) {
            $sessionId = (string) $account->session_id;
            if ($sessionId === '') {
                continue;
            }
            $seen[$sessionId] = true;
            $live = $liveMap[$sessionId] ?? null;

            $sessions[] = [
                'session_id' => $sessionId,
                'status' => (string) ($live['status'] ?? $account->status ?? 'disconnected'),
                'db_status' => (string) ($account->status ?? 'disconnected'),
                'live_on_node' => $live !== null,
                'phone_number' => $live['phoneNumber'] ?? $live['phone_number'] ?? $live['phone'] ?? $account->phone_number,
                'business_id' => $account->business_id,
                'business_name' => $account->business?->name,
                'business_suspended' => (bool) ($account->business?->is_suspended ?? false),
                'owner_name' => $account->business?->user?->name,
                'owner_email' => $account->business?->user?->email,
                'last_connected_at' => $account->last_connected_at?->toIso8601String(),
            ];
        }

        foreach ($liveMap as $sessionId => $live) {
            if (isset($seen[$sessionId])) {
                continue;
            }

            $sessions[] = [
                'session_id' => $sessionId,
                'status' => (string) ($live['status'] ?? 'unknown'),
                'db_status' => null,
                'live_on_node' => true,
                'phone_number' => $live['phoneNumber'] ?? $live['phone_number'] ?? $live['phone'] ?? null,
                'business_id' => $live['businessId'] ?? $live['business_id'] ?? null,
                'business_name' => null,
                'business_suspended' => false,
                'owner_name' => null,
                'owner_email' => null,
                'last_connected_at' => null,
            ];
        }

        unset($health['live_sessions']);

        return [
            'health' => $health,
            'sessions' => $sessions,
        ];
    }

    /**
     * Connected channel counts across all 5 supported platforms.
     *
     * @return array<string, int>
     */
    public function getChannelCounts(): array
    {
        $whatsappConnected = WhatsappAccount::withoutGlobalScopes()->where('status', 'connected')->count();
        $telegramConnected = TelegramAccount::withoutGlobalScopes()->where('status', 'connected')->count();
        $facebookConnected = FacebookAccount::withoutGlobalScopes()->where('status', 'connected')->count();
        $instagramConnected = InstagramAccount::withoutGlobalScopes()->where('status', 'connected')->count();
        $tiktokConnected = TiktokAccount::withoutGlobalScopes()->where('status', 'connected')->count();

        return [
            'whatsapp' => $whatsappConnected,
            'telegram' => $telegramConnected,
            'facebook' => $facebookConnected,
            'instagram' => $instagramConnected,
            'tiktok' => $tiktokConnected,
            'total' => $whatsappConnected + $telegramConnected + $facebookConnected + $instagramConnected + $tiktokConnected,
        ];
    }

    /**
     * Check live infrastructure health across Baileys, Reverb, and Queue/Horizon.
     *
     * @return array<string, mixed>
     */
    public function getInfrastructureHealth(bool $includeSessions = false, int $httpTimeout = 2): array
    {
        $nodeServiceOnline = false;
        $liveNodeSessions = [];
        try {
            $serviceUrl = rtrim((string) config('services.whatsapp.service_url', 'http://127.0.0.1:3000'), '/');
            $apiKey = config('services.whatsapp.api_key');
            $req = Http::timeout($httpTimeout);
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

        $result = [
            'node_baileys' => $nodeServiceOnline,
            'reverb_websockets' => $reverbOnline,
            'reverb_port' => $reverbPort,
            'queue_worker' => $queueHealth['queue_worker'],
            'pending_jobs' => $queueHealth['pending_jobs'],
            'failed_jobs' => $queueHealth['failed_jobs'],
        ];

        if ($includeSessions) {
            $result['live_sessions'] = $liveNodeSessions;
        }

        return $result;
    }

    /**
     * Masked integration & gateway settings for Page 4 (/admin/integrations) and legacy overview.
     *
     * @return array<string, mixed>
     */
    public function getMaskedIntegrationSettings(): array
    {
        $metaSecret = (string) (SystemSetting::get('meta_app_secret') ?: config('services.meta.client_secret') ?: config('services.meta.app_secret') ?: '');
        $tiktokSecret = (string) (SystemSetting::get('tiktok_client_secret') ?: config('services.tiktok.client_secret') ?: '');
        $googleSecret = (string) (SystemSetting::get('google_client_secret') ?: config('services.google.client_secret') ?: '');
        $groqKey = (string) (SystemSetting::get('groq_api_key') ?: config('services.groq.key') ?: '');
        $fawryKey = (string) (SystemSetting::get('fawry_security_key') ?: config('services.fawry.security_key') ?: '');

        $metaOAuthService = app(MetaOAuthService::class);
        $tiktokOAuthService = app(TikTokOAuthService::class);

        return [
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
            'manual_gateways' => app(WalletService::class)->getManualGatewaySettings(),
            'firebase' => app(PushNotificationService::class)->getMaskedConfig(),
        ];
    }

    /**
     * Global announcement and maintenance mode settings.
     *
     * @return array<string, mixed>
     */
    public function getSystemAnnouncementAndMaintenance(): array
    {
        $announcementType = (string) SystemSetting::get('global_announcement_type', 'info');
        if (! in_array($announcementType, ['info', 'warning', 'danger'], true)) {
            $announcementType = 'info';
        }

        return [
            'announcement' => [
                'enabled' => filter_var(SystemSetting::get('global_announcement_enabled', false), FILTER_VALIDATE_BOOLEAN),
                'text' => (string) SystemSetting::get('global_announcement_text', ''),
                'type' => $announcementType,
            ],
            'maintenance' => [
                'enabled' => filter_var(SystemSetting::get('maintenance_mode_enabled', false), FILTER_VALIDATE_BOOLEAN),
                'message' => (string) SystemSetting::get('maintenance_mode_message', 'المنصة في وضع الصيانة المؤقتة حالياً. يرجى المحاولة لاحقاً.'),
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
