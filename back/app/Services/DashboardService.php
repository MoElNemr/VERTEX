<?php

namespace App\Services;

use App\Models\AiUsageLog;
use App\Models\Business;
use App\Models\BusinessAiSetting;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Order;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * تجميع وحساب إحصائيات لوحة التحكم للمتجر مع كاش لمدة 5 دقائق
 */
class DashboardService
{
    /**
     * جلب بيانات ومؤشرات لوحة التحكم للمتجر مع الكاش وتفادي تكرار الاستعلامات.
     *
     * @return array<string, mixed>
     */
    public function getDashboardPayload(Business $business): array
    {
        $businessId = (int) $business->id;
        $cacheKey = "dashboard_stats:{$businessId}";

        $cachedMetrics = Cache::remember($cacheKey, now()->addMinutes(5), function () use ($businessId): array {
            $todayStart = now()->startOfDay();
            $weekStart = now()->startOfWeek();
            $weekEnd = now()->endOfWeek();

            // 1. Contacts metrics (single conditional aggregate query + platform breakdown)
            $contactAgg = Contact::where('business_id', $businessId)
                ->selectRaw('COUNT(*) as total_contacts')
                ->selectRaw('SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) as contacts_today', [$todayStart])
                ->selectRaw('SUM(CASE WHEN created_at BETWEEN ? AND ? THEN 1 ELSE 0 END) as contacts_this_week', [$weekStart, $weekEnd])
                ->first();

            $totalContacts = (int) ($contactAgg->total_contacts ?? 0);
            $contactsToday = (int) ($contactAgg->contacts_today ?? 0);
            $contactsThisWeek = (int) ($contactAgg->contacts_this_week ?? 0);

            // 2. Core conversation metrics (single conditional aggregate query)
            $convAgg = Conversation::where('business_id', $businessId)
                ->selectRaw('COUNT(*) as total_conversations')
                ->selectRaw("SUM(CASE WHEN status = 'open' THEN 1 ELSE 0 END) as open_count")
                ->selectRaw("SUM(CASE WHEN status = 'closed' THEN 1 ELSE 0 END) as closed_count")
                ->selectRaw("SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_count")
                ->selectRaw('SUM(CASE WHEN unread_count > 0 THEN 1 ELSE 0 END) as unread_count')
                ->first();

            // 3. Message volume & delivery metrics (single conditional aggregate query)
            $msgAgg = Message::join('conversations', 'conversations.id', '=', 'messages.conversation_id')
                ->where('conversations.business_id', $businessId)
                ->selectRaw('COUNT(*) as total_messages')
                ->selectRaw('SUM(CASE WHEN messages.created_at >= ? THEN 1 ELSE 0 END) as messages_today', [$todayStart])
                ->selectRaw('SUM(CASE WHEN messages.created_at BETWEEN ? AND ? THEN 1 ELSE 0 END) as messages_this_week', [$weekStart, $weekEnd])
                ->selectRaw("SUM(CASE WHEN messages.sender_type = 'contact' THEN 1 ELSE 0 END) as incoming_messages")
                ->selectRaw("SUM(CASE WHEN messages.sender_type IN ('agent', 'bot') THEN 1 ELSE 0 END) as outgoing_messages")
                ->selectRaw("SUM(CASE WHEN messages.sender_type IN ('agent', 'bot') AND messages.status IN ('sent', 'delivered', 'read') THEN 1 ELSE 0 END) as delivered_outgoing")
                ->selectRaw("SUM(CASE WHEN messages.sender_type IN ('agent', 'bot') AND messages.status = 'failed' THEN 1 ELSE 0 END) as failed_outgoing")
                ->first();

            $outgoingMessages = (int) ($msgAgg->outgoing_messages ?? 0);
            $deliveredOutgoing = (int) ($msgAgg->delivered_outgoing ?? 0);
            $failedOutgoing = (int) ($msgAgg->failed_outgoing ?? 0);
            $settledOutgoing = $deliveredOutgoing + $failedOutgoing;
            $deliveryRate = $settledOutgoing > 0
                ? round(($deliveredOutgoing / $settledOutgoing) * 100, 1)
                : 0.0;

            // 4. Platform breakdown (single grouped query for total & weekly counts)
            $platformRows = Contact::where('business_id', $businessId)
                ->selectRaw('platform, COUNT(*) as total_count, SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) as week_count', [$weekStart])
                ->groupBy('platform')
                ->get()
                ->keyBy('platform');

            $contactPlatformCounts = $platformRows
                ->map(fn ($row): int => (int) $row->total_count)
                ->toArray();

            $platformMeta = [
                'whatsapp' => ['name' => 'WhatsApp', 'color' => '#10B981'],
                'facebook' => ['name' => 'Facebook', 'color' => '#2563EB'],
                'instagram' => ['name' => 'Instagram', 'color' => '#EC4899'],
                'telegram' => ['name' => 'Telegram', 'color' => '#0EA5E9'],
                'tiktok' => ['name' => 'TikTok', 'color' => '#06B6D4'],
            ];

            $platformDistribution = [];
            foreach ($platformMeta as $platKey => $meta) {
                $row = $platformRows->get($platKey);
                $count = (int) ($row?->total_count ?? 0);
                $share = $totalContacts > 0 ? round(($count / $totalContacts) * 100, 1) : 0.0;
                $platformDistribution[$platKey] = [
                    'name' => $meta['name'],
                    'count' => $count,
                    'color' => $meta['color'],
                    'share' => $share,
                    'new_this_week' => (int) ($row?->week_count ?? 0),
                ];
            }

            // 5. 14-day time series (3 grouped queries total)
            $timeSeries = $this->generateTimeSeriesPerformance($businessId);

            // 6. Avg first response time (single SQL AVG query)
            $avgResponseMinutes = $this->calcAvgResponseTime($businessId);

            // 7. Team performance using per-store pivot role
            $teamPerformance = TeamMember::whereHas('businesses', fn ($q) => $q->where('businesses.id', $businessId))
                ->with(['businesses' => fn ($q) => $q->where('businesses.id', $businessId)])
                ->withCount(['assignedConversations as handled_count' => fn ($q) => $q->where('business_id', $businessId)])
                ->get()
                ->map(fn (TeamMember $member): array => [
                    'name' => $member->name,
                    'role' => $member->roleForBusiness($businessId) ?? $member->role,
                    'handled' => (int) $member->handled_count,
                ])
                ->values()
                ->all();

            // 8. Connected channels & active rules count (single aggregate query for channels + rules)
            $channelCounts = Business::whereKey($businessId)
                ->withCount([
                    'whatsappAccount as wa_connected' => fn ($q) => $q->where('status', 'connected'),
                    'facebookAccount as fb_connected' => fn ($q) => $q->where('status', 'connected'),
                    'instagramAccount as ig_connected' => fn ($q) => $q->where('status', 'connected'),
                    'telegramAccount as tg_connected' => fn ($q) => $q->where('status', 'connected'),
                    'tiktokAccount as tt_connected' => fn ($q) => $q->where('status', 'connected'),
                    'autoReplyRules as active_rules_count' => fn ($q) => $q->where('is_active', true),
                ])
                ->first();

            $channelsCount =
                ((int) ($channelCounts?->wa_connected ?? 0) > 0 ? 1 : 0)
                + ((int) ($channelCounts?->fb_connected ?? 0) > 0 ? 1 : 0)
                + ((int) ($channelCounts?->ig_connected ?? 0) > 0 ? 1 : 0)
                + ((int) ($channelCounts?->tg_connected ?? 0) > 0 ? 1 : 0)
                + ((int) ($channelCounts?->tt_connected ?? 0) > 0 ? 1 : 0);

            $autoRepliesCount = (int) ($channelCounts?->active_rules_count ?? 0);

            // 9. Revenue metrics from confirmed/shipped/delivered orders (strictly scoped to business_id)
            $revenueStatuses = ['confirmed', 'shipped', 'delivered'];
            $totalConversations = (int) ($convAgg->total_conversations ?? 0);

            $orderAgg = Order::withoutGlobalScopes()
                ->where('business_id', $businessId)
                ->whereIn('status', $revenueStatuses)
                ->selectRaw('COUNT(*) as confirmed_orders_count')
                ->selectRaw('COALESCE(SUM(total_amount), 0) as total_revenue')
                ->first();

            $confirmedOrdersCount = (int) ($orderAgg->confirmed_orders_count ?? 0);
            $totalRevenue = round((float) ($orderAgg->total_revenue ?? 0), 2);
            $conversionRate = $totalConversations > 0
                ? round(($confirmedOrdersCount / $totalConversations) * 100, 1)
                : 0.0;

            $revenueByPlatformRows = Order::withoutGlobalScopes()
                ->where('business_id', $businessId)
                ->whereIn('status', $revenueStatuses)
                ->whereNotNull('source_platform')
                ->selectRaw('source_platform, COUNT(*) as orders_count, COALESCE(SUM(total_amount), 0) as revenue')
                ->groupBy('source_platform')
                ->get()
                ->keyBy('source_platform');

            $revenueByPlatform = [];
            foreach ($platformMeta as $platKey => $meta) {
                $row = $revenueByPlatformRows->get($platKey);
                $platRevenue = round((float) ($row?->revenue ?? 0), 2);
                $platOrders = (int) ($row?->orders_count ?? 0);
                $share = $totalRevenue > 0 ? round(($platRevenue / $totalRevenue) * 100, 1) : 0.0;

                $revenueByPlatform[$platKey] = [
                    'name' => $meta['name'],
                    'color' => $meta['color'],
                    'revenue' => $platRevenue,
                    'orders_count' => $platOrders,
                    'share' => $share,
                ];
            }

            $revenueByMemberRows = Order::withoutGlobalScopes()
                ->where('business_id', $businessId)
                ->whereIn('status', $revenueStatuses)
                ->whereNotNull('assigned_to')
                ->selectRaw('assigned_to, COUNT(*) as orders_count, COALESCE(SUM(total_amount), 0) as revenue')
                ->groupBy('assigned_to')
                ->orderByDesc('revenue')
                ->get();

            $teamMembers = TeamMember::whereIn('id', $revenueByMemberRows->pluck('assigned_to')->all())
                ->pluck('name', 'id');

            $revenueByTeamMember = $revenueByMemberRows
                ->map(fn ($row): array => [
                    'team_member_id' => (int) $row->assigned_to,
                    'name' => (string) ($teamMembers[$row->assigned_to] ?? 'غير معروف'),
                    'orders_count' => (int) $row->orders_count,
                    'revenue' => round((float) $row->revenue, 2),
                ])
                ->values()
                ->all();

            return [
                'channelsCount' => $channelsCount,
                'autoRepliesCount' => $autoRepliesCount,
                'stats' => [
                    'total_contacts' => $totalContacts,
                    'contacts_today' => $contactsToday,
                    'contacts_this_week' => $contactsThisWeek,
                    'total_conversations' => $totalConversations,
                    'open' => (int) ($convAgg->open_count ?? 0),
                    'closed' => (int) ($convAgg->closed_count ?? 0),
                    'pending' => (int) ($convAgg->pending_count ?? 0),
                    'unread' => (int) ($convAgg->unread_count ?? 0),
                    'total_messages' => (int) ($msgAgg->total_messages ?? 0),
                    'messages_today' => (int) ($msgAgg->messages_today ?? 0),
                    'messages_this_week' => (int) ($msgAgg->messages_this_week ?? 0),
                    'incoming_messages' => (int) ($msgAgg->incoming_messages ?? 0),
                    'outgoing_messages' => $outgoingMessages,
                    'avg_response_minutes' => $avgResponseMinutes,
                    'by_platform' => $contactPlatformCounts,
                ],
                'revenue' => [
                    'total_revenue' => $totalRevenue,
                    'confirmed_orders_count' => $confirmedOrdersCount,
                    'conversion_rate' => $conversionRate,
                    'currency' => 'EGP',
                    'by_platform' => $revenueByPlatform,
                    'by_team_member' => $revenueByTeamMember,
                ],
                'marketing' => [
                    'total_recipients' => 0,
                    'messages_sent' => $outgoingMessages,
                    'messages_failed' => $failedOutgoing,
                    'delivery_rate' => $deliveryRate,
                    'platform_distribution' => $platformDistribution,
                    'time_series' => $timeSeries,
                ],
                'teamPerformance' => $teamPerformance,
            ];
        });

        $freshBusiness = Business::withoutGlobalScopes()
            ->whereKey($business->id)
            ->first(['id', 'name', 'user_id']) ?? $business;

        $owner = User::whereKey($freshBusiness->user_id)
            ->first(['id', 'wallet_balance', 'free_ai_balance']);

        $aiSetting = BusinessAiSetting::withoutGlobalScopes()
            ->where('business_id', $business->id)
            ->first(['ai_paused_for_billing', 'ai_pause_reason']);

        $freeBalance = round((float) ($owner?->free_ai_balance ?? 0), 4);
        $paidBalance = round((float) ($owner?->wallet_balance ?? 0), 4);
        $totalAiBalance = round($freeBalance + $paidBalance, 4);

        $usageLogs = AiUsageLog::where('tenant_id', $business->id)
            ->orderByDesc('id')
            ->limit(25)
            ->get()
            ->map(fn (AiUsageLog $log): array => [
                'id' => $log->id,
                'model' => $log->model,
                'prompt_tokens' => (int) $log->prompt_tokens,
                'completion_tokens' => (int) $log->completion_tokens,
                'raw_cost_usd' => (float) $log->raw_cost_usd,
                'exchange_rate' => (float) $log->exchange_rate,
                'markup_percentage' => (float) $log->markup_percentage,
                'charged_cost_egp' => (float) $log->charged_cost_egp,
                'deducted_from' => $log->deducted_from,
                'created_at' => $log->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        return [
            'business' => $freshBusiness->only(['id', 'name']),
            'quota' => app(MessageQuotaService::class)->getQuotaSummary($business->user),
            'ai_wallet' => [
                'free_ai_balance' => $freeBalance,
                'paid_ai_balance' => $paidBalance,
                'total_ai_balance' => $totalAiBalance,
                'currency' => 'EGP',
                'is_empty' => $totalAiBalance <= 0,
                'ai_paused_for_billing' => (bool) ($aiSetting?->ai_paused_for_billing ?? false),
                'ai_pause_reason' => $aiSetting?->ai_pause_reason,
                'usage_logs' => $usageLogs,
            ],
            ...$cachedMetrics,
        ];
    }

    /**
     * Generate 14-day time series performance metrics using 3 grouped range queries.
     *
     * @return array<int, array<string, int|string>>
     */
    protected function generateTimeSeriesPerformance(int $businessId): array
    {
        $startDate = now()->subDays(13)->startOfDay();
        $endDate = now()->endOfDay();

        $messageCounts = Message::join('conversations', 'conversations.id', '=', 'messages.conversation_id')
            ->where('conversations.business_id', $businessId)
            ->whereBetween('messages.created_at', [$startDate, $endDate])
            ->selectRaw('DATE(messages.created_at) as day, COUNT(*) as aggregate')
            ->groupByRaw('DATE(messages.created_at)')
            ->pluck('aggregate', 'day');

        $conversationCounts = Conversation::where('business_id', $businessId)
            ->whereBetween('created_at', [$startDate, $endDate])
            ->selectRaw('DATE(created_at) as day, COUNT(*) as aggregate')
            ->groupByRaw('DATE(created_at)')
            ->pluck('aggregate', 'day');

        $contactCounts = Contact::where('business_id', $businessId)
            ->whereBetween('created_at', [$startDate, $endDate])
            ->selectRaw('DATE(created_at) as day, COUNT(*) as aggregate')
            ->groupByRaw('DATE(created_at)')
            ->pluck('aggregate', 'day');

        $days = [];
        for ($i = 13; $i >= 0; $i--) {
            $date = now()->subDays($i);
            $dateString = $date->toDateString();

            $days[] = [
                'date' => $date->format('M d'),
                'short' => $date->format('d/m'),
                'messages' => (int) ($messageCounts[$dateString] ?? 0),
                'conversations' => (int) ($conversationCounts[$dateString] ?? 0),
                'contacts' => (int) ($contactCounts[$dateString] ?? 0),
            ];
        }

        return $days;
    }

    /**
     * حساب متوسط زمن الاستجابة الأولى بالدقائق عبر استعلام SQL واحد.
     */
    protected function calcAvgResponseTime(int $businessId): float
    {
        $driver = DB::connection()->getDriverName();
        $diffExpression = match ($driver) {
            'sqlite' => 'AVG((julianday(first_response_at) - julianday(created_at)) * 1440.0) as avg_mins',
            'pgsql' => 'AVG(EXTRACT(EPOCH FROM (first_response_at - created_at)) / 60.0) as avg_mins',
            default => 'AVG(TIMESTAMPDIFF(MINUTE, created_at, first_response_at)) as avg_mins',
        };

        $avg = Conversation::where('business_id', $businessId)
            ->whereNotNull('first_response_at')
            ->selectRaw($diffExpression)
            ->value('avg_mins');

        return $avg !== null ? round(max(0.0, (float) $avg), 1) : 0.0;
    }
}
