<?php

namespace App\Http\Middleware;

use App\Models\Business;
use App\Models\SystemSetting;
use App\Services\GoogleAuthService;
use App\Services\MessageQuotaService;
use App\Services\TenantContext;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user('web') ?: $request->user('team');
        $currentBusinessId = app(TenantContext::class)->id() ?? session('current_business_id');
        $businesses = collect();
        $currentBusiness = null;

        if ($user) {
            if ($request->user('web')) {
                $businesses = $user->businesses()->get(['id', 'name', 'logo']);
            } elseif ($request->user('team')) {
                $businesses = $user->businesses()->get(['businesses.id', 'businesses.name', 'businesses.logo']);
            }

            if ($currentBusinessId) {
                $currentBusiness = $businesses->firstWhere('id', $currentBusinessId);

                // Support Super Admin impersonation of any tenant business
                if (! $currentBusiness && $request->user('web')?->is_super_admin) {
                    $impersonated = Business::select(['id', 'name', 'logo'])->find($currentBusinessId);
                    if ($impersonated) {
                        $currentBusiness = $impersonated;
                        $businesses->prepend($impersonated);
                    }
                }
            }

            // Auto-fallback: if no business is selected in session, default to the first business
            if (! $currentBusiness && $businesses->isNotEmpty()) {
                $currentBusiness = $businesses->first();
                session(['current_business_id' => $currentBusiness->id]);
                app(TenantContext::class)->set($currentBusiness->id);
            }
        }

        $ownerUser = $request->user('web');
        $teamMember = $request->user('team');
        $isOwner = (bool) $ownerUser;
        $isTeam = (bool) $teamMember;

        if ($isOwner) {
            $role = 'owner';
        } elseif ($teamMember && $currentBusiness) {
            $role = $teamMember->roleForBusiness((int) $currentBusiness->id) ?? ($teamMember->role ?? 'agent');
        } else {
            $role = $teamMember?->role ?? 'agent';
        }

        $groqEnabled = filter_var(SystemSetting::get('groq_enabled', true), FILTER_VALIDATE_BOOLEAN);
        $groqApiKey = trim((string) (SystemSetting::get('groq_api_key') ?: config('services.groq.key')));
        $hasAi = $groqEnabled && $groqApiKey !== '';

        $subscriptionOwner = $ownerUser ?: $teamMember?->owner;
        $isSubActive = true;
        if ($subscriptionOwner) {
            $isSubActive = (bool) $subscriptionOwner->is_super_admin || $subscriptionOwner->activeSubscription()->exists();
        }

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user,
                'is_owner' => $isOwner,
                'is_team' => $isTeam,
                'role' => $role,
                'is_super_admin' => (bool) ($ownerUser?->is_super_admin),
                'can_manage_team' => $isOwner || $role === 'admin',
                'can_manage_channels' => $isOwner || $role === 'admin',
                'can_manage_businesses' => $isOwner,
                'can_view_all_conversations' => $isOwner || in_array($role, ['admin', 'supervisor'], true),
            ],
            'currentBusiness' => $currentBusiness,
            'businesses' => $businesses,
            'has_ai' => $hasAi,
            'subscription_state' => [
                'is_active' => $isSubActive,
                'is_read_only' => ! $isSubActive,
            ],
            'message_quota' => app(MessageQuotaService::class)->getQuotaSummary($subscriptionOwner),
            'google_auth_enabled' => app(GoogleAuthService::class)->isEnabled(),
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'pendingCharge' => fn () => $request->session()->get('pendingCharge'),
            ],
        ];
    }
}
