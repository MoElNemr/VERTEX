<?php

namespace App\Services;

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
    public function build(User|TeamMember $actor, ?int $preferredBusinessId = null): array
    {
        $isOwner = $actor instanceof User;
        $isTeam = $actor instanceof TeamMember;
        $currentBusinessId = $preferredBusinessId ?? app(TenantContext::class)->id();

        $businesses = $isOwner
            ? $actor->businesses()->get(['id', 'name', 'logo'])
            : $actor->businesses()->get(['businesses.id', 'businesses.name', 'businesses.logo']);

        $currentBusiness = null;

        if ($currentBusinessId) {
            $currentBusiness = $businesses->firstWhere('id', $currentBusinessId);

            if (! $currentBusiness && $isOwner && (bool) $actor->is_super_admin) {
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

        if ($isOwner) {
            $role = 'owner';
        } elseif ($isTeam && $currentBusiness) {
            $role = $actor->roleForBusiness((int) $currentBusiness->id) ?? ($actor->role ?? 'agent');
        } else {
            $role = $isTeam ? ($actor->role ?? 'agent') : 'owner';
        }

        $groqEnabled = filter_var(SystemSetting::get('groq_enabled', true), FILTER_VALIDATE_BOOLEAN);
        $groqApiKey = trim((string) (SystemSetting::get('groq_api_key') ?: config('services.groq.key')));
        $hasAi = $groqEnabled && $groqApiKey !== '';

        $subscriptionOwner = $isOwner ? $actor : $actor->owner;
        $isSubActive = true;
        if ($subscriptionOwner) {
            $isSubActive = (bool) $subscriptionOwner->is_super_admin || $subscriptionOwner->activeSubscription()->exists();
        }

        $isSuperAdmin = $isOwner && (bool) $actor->is_super_admin;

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
                'can_manage_team' => $isOwner || $role === 'admin',
                'can_manage_channels' => $isOwner || $role === 'admin',
                'can_manage_businesses' => $isOwner,
                'can_view_all_conversations' => $isOwner || in_array($role, ['admin', 'supervisor'], true),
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
        ];
    }
}
