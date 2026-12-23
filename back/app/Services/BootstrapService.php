<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\Business;
use App\Models\SystemSetting;
use App\Models\TeamMember;
use App\Models\User;

/**
 * تجميع بيانات التهيئة المشتركة للتطبيق (بديل HandleInertiaRequests::share لواجهة API).
 */
class BootstrapService
{
    public function __construct(
        protected MessageQuotaService $quotaService,
        protected GoogleAuthService $googleAuthService
    ) {}

    /**
     * بناء حمولة التهيئة الكاملة للمالك أو عضو الفريق أو السوبر أدمن.
     *
     * @return array<string, mixed>
     */
    public function build(User|TeamMember|Admin $actor, ?int $preferredBusinessId = null): array
    {
        $isSuperAdmin = $actor instanceof Admin;
        $isOwner = $actor instanceof User;
        $isTeam = $actor instanceof TeamMember;
        $currentBusinessId = $preferredBusinessId ?? app(TenantContext::class)->id();

        if ($isSuperAdmin) {
            $businesses = collect();
        } elseif ($isOwner) {
            $businesses = $actor->businesses()->get(['id', 'name', 'logo']);
        } else {
            $businesses = $actor->businesses()->get(['businesses.id', 'businesses.name', 'businesses.logo']);
        }

        $currentBusiness = null;

        if ($currentBusinessId) {
            $currentBusiness = $businesses->firstWhere('id', $currentBusinessId);

            if (! $currentBusiness && $isSuperAdmin) {
                $impersonated = Business::select(['id', 'name', 'logo'])->find($currentBusinessId);
                if ($impersonated) {
                    $currentBusiness = $impersonated;
                    $businesses->prepend($impersonated);
                }
            }
        }

        if (! $currentBusiness && $businesses->isNotEmpty()) {
            $currentBusiness = $businesses->first();
            app(TenantContext::class)->set((int) $currentBusiness->id);
        }

        if ($isSuperAdmin) {
            $role = 'super_admin';
        } elseif ($isOwner) {
            $role = 'owner';
        } elseif ($isTeam && $currentBusiness) {
            $role = $actor->roleForBusiness((int) $currentBusiness->id) ?? ($actor->role ?? 'agent');
        } else {
            $role = $isTeam ? ($actor->role ?? 'agent') : 'owner';
        }

        $groqEnabled = filter_var(SystemSetting::get('groq_enabled', true), FILTER_VALIDATE_BOOLEAN);
        $groqApiKey = trim((string) (SystemSetting::get('groq_api_key') ?: config('services.groq.key')));
        $hasAi = $groqEnabled && $groqApiKey !== '';

        $subscriptionOwner = $isOwner ? $actor : ($isTeam ? $actor->owner : null);
        $isSubActive = true;
        if ($subscriptionOwner) {
            $isSubActive = $subscriptionOwner->activeSubscription()->exists();
        }

        $walletOwner = $subscriptionOwner
            ? User::whereKey($subscriptionOwner->id)->first(['id', 'wallet_balance', 'free_ai_balance'])
            : null;
        $walletBalance = round((float) ($walletOwner?->wallet_balance ?? 0), 4);
        $freeAiBalance = round((float) ($walletOwner?->free_ai_balance ?? 0), 4);

        return [
            'auth' => [
                'user' => $actor,
                'is_owner' => $isOwner,
                'is_team' => $isTeam,
                'role' => $role,
                'is_super_admin' => $isSuperAdmin,
                'can_manage_team' => $isOwner || $isSuperAdmin || $role === 'admin',
                'can_manage_channels' => $isOwner || $isSuperAdmin || $role === 'admin',
                'can_manage_businesses' => $isOwner || $isSuperAdmin,
                'can_view_all_conversations' => $isOwner || $isSuperAdmin || in_array($role, ['admin', 'supervisor'], true),
            ],
            'currentBusiness' => $currentBusiness,
            'businesses' => $businesses->values(),
            'has_ai' => $hasAi,
            'subscription_state' => [
                'is_active' => $isSubActive,
                'is_read_only' => ! $isSubActive,
            ],
            'wallet' => [
                'balance' => $walletBalance,
                'free_ai_balance' => $freeAiBalance,
                'total_ai_available' => round($walletBalance + $freeAiBalance, 4),
                'currency' => 'EGP',
            ],
            'unread_notifications_count' => $actor->appNotifications()->whereNull('read_at')->count(),
            'notification_preferences' => $actor->resolvedNotificationPreferences(),
            'message_quota' => $this->quotaService->getQuotaSummary($subscriptionOwner),
            'google_auth_enabled' => $this->googleAuthService->isEnabled(),
            'announcement' => [
                'enabled' => filter_var(SystemSetting::get('global_announcement_enabled', false), FILTER_VALIDATE_BOOLEAN),
                'text' => trim((string) SystemSetting::get('global_announcement_text', '')),
                'type' => in_array((string) SystemSetting::get('global_announcement_type', 'info'), ['info', 'warning', 'danger'], true)
                    ? (string) SystemSetting::get('global_announcement_type', 'info')
                    : 'info',
            ],
        ];
    }
}
