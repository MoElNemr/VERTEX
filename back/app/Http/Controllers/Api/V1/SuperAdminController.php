<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Jobs\SendPushNotificationJob;
use App\Models\AddonPack;
use App\Models\Admin;
use App\Models\AdminAuditLog;
use App\Models\Business;
use App\Models\Plan;
use App\Models\SystemSetting;
use App\Models\TeamMember;
use App\Models\User;
use App\Models\WalletTopupRequest;
use App\Models\WhatsappAccount;
use App\Services\AdminAuditService;
use App\Services\AiBillingService;
use App\Services\BootstrapService;
use App\Services\GoogleAuthService;
use App\Services\MetaOAuthService;
use App\Services\PushNotificationService;
use App\Services\SuperAdminService;
use App\Services\TenantContext;
use App\Services\TikTokOAuthService;
use App\Services\WalletService;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SuperAdminController extends Controller
{
    public function __construct(
        protected SuperAdminService $superAdminService,
        protected BootstrapService $bootstrapService,
        protected AdminAuditService $auditService
    ) {}

    /**
     * Legacy combined overview endpoint (kept for backward compatibility).
     */
    public function overview(Request $request): JsonResponse
    {
        $businessesSearch = trim((string) $request->query('businesses_search', ''));
        $usersSearch = trim((string) $request->query('users_search', ''));

        return response()->json([
            'data' => $this->superAdminService->getOverviewData($businessesSearch, $usersSearch),
        ]);
    }

    /**
     * Page 1 — Overview: lightweight KPIs, channel counts, live health, recent stores & audit logs.
     */
    public function dashboard(): JsonResponse
    {
        return response()->json([
            'data' => $this->superAdminService->getDashboardData(),
        ]);
    }

    /**
     * Page 2 — List users with search, status, and plan filters.
     */
    public function indexUsers(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));
        $status = trim((string) $request->query('status', ''));
        $planId = $request->query('plan_id');

        $query = User::with(['activeSubscription.plan'])
            ->withCount(['businesses', 'tokens']);

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if ($status === 'suspended') {
            $query->where('is_suspended', true);
        } elseif ($status === 'active') {
            $query->where('is_suspended', false);
        }

        if ($planId !== null && $planId !== '' && is_numeric($planId)) {
            $query->whereHas('activeSubscription', function ($q) use ($planId): void {
                $q->where('plan_id', (int) $planId);
            });
        }

        $users = $query->latest()->paginate(15)->withQueryString();
        $plans = Plan::orderBy('price_monthly')->get(['id', 'name', 'type', 'price_monthly', 'price_yearly', 'monthly_message_quota', 'monthly_ai_quota', 'max_businesses', 'is_active']);

        return response()->json([
            'data' => [
                'users' => $users,
                'plans' => $plans,
            ],
        ]);
    }

    /**
     * Toggle or set suspension status on a merchant user and revoke all tokens when suspended.
     */
    public function suspendUser(Request $request, User $user): JsonResponse
    {
        $admin = $request->user();

        $validated = $request->validate([
            'is_suspended' => ['nullable', 'boolean'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $newState = array_key_exists('is_suspended', $validated) && $validated['is_suspended'] !== null
            ? (bool) $validated['is_suspended']
            : ! (bool) $user->is_suspended;

        $reason = $newState ? (trim((string) ($validated['reason'] ?? '')) ?: null) : null;

        $revokedTokens = 0;
        DB::transaction(function () use ($user, $newState, $reason, &$revokedTokens): void {
            $user->update([
                'is_suspended' => $newState,
                'suspended_reason' => $reason,
            ]);

            if ($newState) {
                $revokedTokens = $user->tokens()->count();
                $user->tokens()->delete();
            }
        });

        $this->auditService->record(
            $admin,
            $newState ? 'user.suspend' : 'user.unsuspend',
            $newState
                ? "إيقاف حساب المستخدم {$user->email}".($reason ? " — السبب: {$reason}" : '')
                : "إعادة تفعيل حساب المستخدم {$user->email}",
            $user,
            ['is_suspended' => $newState, 'reason' => $reason, 'revoked_tokens' => $revokedTokens]
        );

        return response()->json([
            'data' => [
                'user' => $user->fresh('activeSubscription.plan')->loadCount(['businesses', 'tokens']),
                'revoked_tokens' => $revokedTokens,
            ],
            'message' => $newState
                ? "تم إيقاف حساب {$user->name} وإبطال كافة جلساته بنجاح."
                : "تم إعادة تفعيل حساب {$user->name} بنجاح.",
        ]);
    }

    /**
     * Revoke all active Sanctum tokens for a target user.
     */
    public function forceLogoutUser(Request $request, User $user): JsonResponse
    {
        $admin = $request->user();

        $revokedCount = $user->tokens()->count();
        $user->tokens()->delete();

        $this->auditService->record(
            $admin,
            'user.force_logout',
            "تسجيل خروج قسري للمستخدم {$user->email} ({$revokedCount} جلسة)",
            $user,
            ['revoked_tokens' => $revokedCount]
        );

        return response()->json([
            'data' => ['revoked_tokens' => $revokedCount],
            'message' => "تم إنهاء جميع جلسات {$user->name} ({$revokedCount}) بنجاح.",
        ]);
    }

    /**
     * Page 2 — List businesses with search and status filters, team counts, and channel statuses.
     */
    public function indexBusinesses(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));
        $status = trim((string) $request->query('status', ''));

        $query = Business::with([
            'user:id,name,email,wallet_balance,free_ai_balance,is_suspended',
            'whatsappAccount:id,business_id,status,phone_number,session_id',
            'telegramAccount:id,business_id,status',
            'facebookAccount:id,business_id,status',
            'instagramAccount:id,business_id,status',
            'tiktokAccount:id,business_id,status',
        ])->withCount(['contacts', 'conversations', 'teamMembers']);

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($uq) use ($search): void {
                        $uq->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });
            });
        }

        if ($status === 'suspended') {
            $query->where('is_suspended', true);
        } elseif ($status === 'active') {
            $query->where('is_suspended', false);
        }

        $businesses = $query->latest()->paginate(15)->withQueryString();
        $allUsersSimple = User::select(['id', 'name', 'email'])->orderBy('name')->get();

        return response()->json([
            'data' => [
                'businesses' => $businesses,
                'allUsersSimple' => $allUsersSimple,
            ],
        ]);
    }

    /**
     * List team members belonging to a specific store.
     */
    public function businessTeam(Business $business): JsonResponse
    {
        $members = $business->teamMembers()
            ->select(['team_members.id', 'team_members.name', 'team_members.email', 'team_members.role', 'team_members.is_active', 'team_members.created_at'])
            ->get()
            ->map(function (TeamMember $member): array {
                return [
                    'id' => $member->id,
                    'name' => $member->name,
                    'email' => $member->email,
                    'role' => $member->pivot?->role ?? $member->role,
                    'is_active' => (bool) $member->is_active,
                    'created_at' => $member->created_at?->toIso8601String(),
                ];
            })
            ->values();

        return response()->json([
            'data' => [
                'business' => $business->only(['id', 'name', 'is_suspended']),
                'members' => $members,
            ],
        ]);
    }

    /**
     * Toggle or set suspension status on a business.
     */
    public function suspendBusiness(Request $request, Business $business): JsonResponse
    {
        $admin = $request->user();
        $validated = $request->validate([
            'is_suspended' => ['nullable', 'boolean'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $newState = array_key_exists('is_suspended', $validated) && $validated['is_suspended'] !== null
            ? (bool) $validated['is_suspended']
            : ! (bool) $business->is_suspended;

        $reason = $newState ? (trim((string) ($validated['reason'] ?? '')) ?: null) : null;

        $business->update([
            'is_suspended' => $newState,
            'suspended_reason' => $reason,
        ]);

        $this->auditService->record(
            $admin,
            $newState ? 'business.suspend' : 'business.unsuspend',
            $newState
                ? "إيقاف متجر {$business->name}".($reason ? " — السبب: {$reason}" : '')
                : "إعادة تفعيل متجر {$business->name}",
            $business,
            ['is_suspended' => $newState, 'reason' => $reason]
        );

        return response()->json([
            'data' => [
                'business' => $business->fresh('user:id,name,email,wallet_balance,free_ai_balance')->loadCount(['contacts', 'conversations', 'teamMembers']),
            ],
            'message' => $newState
                ? "تم إيقاف متجر {$business->name} بنجاح."
                : "تم إعادة تفعيل متجر {$business->name} بنجاح.",
        ]);
    }

    /**
     * Switch tenant context into any business for Super Admin impersonation.
     */
    public function impersonateBusiness(Request $request, Business $business): JsonResponse
    {
        app(TenantContext::class)->set((int) $business->id);
        $admin = $request->user();

        $this->auditService->record(
            $admin,
            'business.impersonate',
            "الدخول لإدارة متجر: {$business->name}",
            $business
        );

        return response()->json([
            'data' => [
                'business' => $business->only(['id', 'name', 'logo']),
                'bootstrap' => $this->bootstrapService->build($admin, (int) $business->id),
            ],
            'message' => "تم الدخول بنجاح لإدارة متجر: {$business->name}",
        ]);
    }

    /**
     * Page 3 — Finance & Subscriptions overview payload.
     */
    public function finance(Request $request): JsonResponse
    {
        return response()->json([
            'data' => $this->superAdminService->getFinanceData($request),
        ]);
    }

    /**
     * Manually override a user's subscription expiry, status (incl. frozen), or quotas.
     */
    public function overrideUserSubscription(Request $request, User $user): JsonResponse
    {
        $validated = $request->validate([
            'ends_at' => ['nullable', 'date'],
            'extend_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'status' => ['nullable', 'in:active,trial,cancelled,expired,frozen'],
            'messages_limit' => ['nullable', 'integer', 'min:0'],
            'ai_messages_limit' => ['nullable', 'integer', 'min:0'],
            'extra_businesses_limit' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'reset_usage' => ['nullable', 'boolean'],
        ]);

        $subscription = $user->activeSubscription()->first()
            ?? $user->subscriptions()->latest('id')->first();

        if (! $subscription) {
            return response()->json([
                'message' => 'لا يوجد اشتراك حالي لهذا المستخدم. يرجى تعيين باقة أولاً.',
            ], 422);
        }

        $changes = [];

        if (! empty($validated['ends_at'])) {
            $subscription->ends_at = Carbon::parse((string) $validated['ends_at']);
            $changes['ends_at'] = $subscription->ends_at->toIso8601String();
        } elseif (! empty($validated['extend_days'])) {
            $base = ($subscription->ends_at && $subscription->ends_at->isFuture())
                ? $subscription->ends_at->copy()
                : now();
            $subscription->ends_at = $base->addDays((int) $validated['extend_days']);
            $changes['extend_days'] = (int) $validated['extend_days'];
            $changes['ends_at'] = $subscription->ends_at->toIso8601String();
        }

        if (! empty($validated['status'])) {
            $subscription->status = (string) $validated['status'];
            $changes['status'] = $subscription->status;
        }

        if (array_key_exists('messages_limit', $validated)) {
            $subscription->messages_limit = $this->superAdminService->nullableInt($validated['messages_limit']);
            $changes['messages_limit'] = $subscription->messages_limit;
        }

        if (array_key_exists('ai_messages_limit', $validated)) {
            $subscription->ai_messages_limit = $this->superAdminService->nullableInt($validated['ai_messages_limit']);
            $changes['ai_messages_limit'] = $subscription->ai_messages_limit;
        }

        if (array_key_exists('extra_businesses_limit', $validated) && $validated['extra_businesses_limit'] !== null) {
            $subscription->extra_businesses_limit = (int) $validated['extra_businesses_limit'];
            $changes['extra_businesses_limit'] = $subscription->extra_businesses_limit;
        }

        if (! empty($validated['reset_usage'])) {
            $subscription->messages_used = 0;
            $subscription->ai_messages_used = 0;
            $changes['reset_usage'] = true;
        }

        $subscription->save();

        $this->auditService->record(
            $request->user(),
            'subscription.extend',
            "تعديل اشتراك المستخدم {$user->email}",
            $subscription,
            array_merge(['user_id' => $user->id], $changes)
        );

        return response()->json([
            'data' => [
                'subscription' => $subscription->fresh('plan'),
            ],
            'message' => "تم تحديث اشتراك {$user->name} بنجاح.",
        ]);
    }

    /**
     * Page 4 — Integrations & masked keys payload.
     */
    public function integrations(): JsonResponse
    {
        return response()->json([
            'data' => [
                'appSettings' => $this->superAdminService->getMaskedIntegrationSettings(),
                'aiPricing' => app(AiBillingService::class)->getPricingSettings(),
            ],
        ]);
    }

    /**
     * Page 5 — Live WhatsApp sessions mapped to businesses.
     */
    public function whatsappOperations(): JsonResponse
    {
        return response()->json([
            'data' => $this->superAdminService->getWhatsAppOperationsData(),
        ]);
    }

    /**
     * Restart a WhatsApp instance on Node microservice.
     */
    public function restartWhatsAppSession(Request $request, string $sessionId): JsonResponse
    {
        if (! preg_match('/^[a-zA-Z0-9_-]{1,64}$/', $sessionId)) {
            return response()->json([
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
                $this->auditService->record(
                    $request->user(),
                    'whatsapp.restart',
                    "إعادة تشغيل جلسة واتساب {$sessionId}",
                    WhatsappAccount::withoutGlobalScopes()->where('session_id', $sessionId)->first(),
                    ['session_id' => $sessionId]
                );

                return response()->json([
                    'data' => $response->json(),
                    'message' => "تمت إعادة تشغيل الجلسة {$sessionId} بنجاح.",
                ]);
            }

            return response()->json([
                'message' => "تعذر إعادة تشغيل الجلسة {$sessionId}.",
            ], 400);
        } catch (\Throwable $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Disconnect and delete a WhatsApp session on Node microservice and update DB state.
     */
    public function disconnectWhatsAppSession(Request $request, string $sessionId): JsonResponse
    {
        if (! preg_match('/^[a-zA-Z0-9_-]{1,64}$/', $sessionId)) {
            return response()->json([
                'message' => 'معرف الجلسة غير صالح.',
            ], 422);
        }

        $nodeDeleted = false;
        $nodeError = null;

        try {
            $serviceUrl = rtrim((string) config('services.whatsapp.service_url', 'http://127.0.0.1:3000'), '/');
            $apiKey = config('services.whatsapp.api_key');
            $req = Http::timeout(8);
            if (! empty($apiKey)) {
                $req = $req->withHeaders(['x-api-key' => $apiKey, 'Authorization' => 'Bearer '.$apiKey]);
            }
            $response = $req->delete("{$serviceUrl}/api/sessions/{$sessionId}");
            $nodeDeleted = $response->successful();
            if (! $nodeDeleted) {
                $nodeError = $response->body();
            }
        } catch (\Throwable $e) {
            $nodeError = $e->getMessage();
        }

        $account = WhatsappAccount::withoutGlobalScopes()->where('session_id', $sessionId)->first();
        if ($account) {
            $account->update([
                'status' => 'disconnected',
                'qr_code' => null,
            ]);
        }

        $this->auditService->record(
            $request->user(),
            'whatsapp.disconnect',
            "فصل وحذف جلسة واتساب {$sessionId}",
            $account,
            ['session_id' => $sessionId, 'node_deleted' => $nodeDeleted, 'node_error' => $nodeError]
        );

        return response()->json([
            'data' => [
                'session_id' => $sessionId,
                'node_deleted' => $nodeDeleted,
                'db_updated' => $account !== null,
            ],
            'message' => "تم فصل الجلسة {$sessionId} وتحديث حالتها في النظام بنجاح.",
        ]);
    }

    /**
     * Page 5 — Paginated list of failed queue jobs with exception previews.
     */
    public function indexFailedJobs(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));

        $query = DB::table('failed_jobs')->orderByDesc('failed_at');

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('uuid', 'like', "%{$search}%")
                    ->orWhere('queue', 'like', "%{$search}%")
                    ->orWhere('payload', 'like', "%{$search}%")
                    ->orWhere('exception', 'like', "%{$search}%");
            });
        }

        $paginator = $query->paginate(15)->withQueryString();
        $paginator->getCollection()->transform(function (object $job): array {
            $payload = json_decode((string) $job->payload, true);
            $displayName = is_array($payload)
                ? (string) ($payload['displayName'] ?? $payload['job'] ?? 'UnknownJob')
                : 'UnknownJob';
            $exceptionText = (string) $job->exception;
            $firstLine = trim((string) strtok($exceptionText, "\n"));

            return [
                'id' => $job->id,
                'uuid' => $job->uuid,
                'connection' => $job->connection,
                'queue' => $job->queue,
                'display_name' => $displayName,
                'exception_preview' => Str::limit($firstLine !== '' ? $firstLine : $exceptionText, 180),
                'exception' => $exceptionText,
                'failed_at' => $job->failed_at,
            ];
        });

        return response()->json([
            'data' => [
                'failedJobs' => $paginator,
            ],
        ]);
    }

    /**
     * Retry a single failed job by UUID.
     */
    public function retryFailedJob(Request $request, string $uuid): JsonResponse
    {
        $exists = DB::table('failed_jobs')->where('uuid', $uuid)->exists();
        if (! $exists) {
            return response()->json([
                'message' => 'المهمة الفاشلة غير موجودة.',
            ], 404);
        }

        Artisan::call('queue:retry', ['id' => [$uuid]]);

        $this->auditService->record(
            $request->user(),
            'job.retry',
            "إعادة محاولة المهمة الفاشلة {$uuid}",
            null,
            ['uuid' => $uuid]
        );

        return response()->json([
            'data' => ['uuid' => $uuid, 'retried' => true],
            'message' => 'تم إرسال المهمة لإعادة المعالجة في الطابور.',
        ]);
    }

    /**
     * Delete a single failed job by UUID.
     */
    public function deleteFailedJob(Request $request, string $uuid): JsonResponse
    {
        $deleted = DB::table('failed_jobs')->where('uuid', $uuid)->delete();
        if (! $deleted) {
            return response()->json([
                'message' => 'المهمة الفاشلة غير موجودة.',
            ], 404);
        }

        $this->auditService->record(
            $request->user(),
            'job.delete',
            "حذف المهمة الفاشلة {$uuid}",
            null,
            ['uuid' => $uuid]
        );

        return response()->json([
            'data' => ['uuid' => $uuid, 'deleted' => true],
            'message' => 'تم حذف المهمة الفاشلة من السجل.',
        ]);
    }

    /**
     * Retry all failed queue jobs.
     */
    public function retryAllFailedJobs(Request $request): JsonResponse
    {
        $count = (int) DB::table('failed_jobs')->count();
        Artisan::call('queue:retry', ['id' => ['all']]);

        $this->auditService->record(
            $request->user(),
            'job.retry_all',
            "إعادة محاولة جميع المهام الفاشلة ({$count})",
            null,
            ['count' => $count]
        );

        return response()->json([
            'data' => ['count' => $count],
            'message' => "تمت جدولة إعادة محاولة {$count} مهمة فاشلة.",
        ]);
    }

    /**
     * Flush all failed queue jobs.
     */
    public function flushFailedJobs(Request $request): JsonResponse
    {
        $count = (int) DB::table('failed_jobs')->count();
        Artisan::call('queue:flush');

        $this->auditService->record(
            $request->user(),
            'job.flush',
            "مسح جميع المهام الفاشلة ({$count})",
            null,
            ['count' => $count]
        );

        return response()->json([
            'data' => ['flushed_count' => $count],
            'message' => "تم مسح {$count} مهمة فاشلة من السجل.",
        ]);
    }

    /**
     * Page 6 — Paginated, filterable immutable admin audit logs.
     */
    public function auditLogs(Request $request): JsonResponse
    {
        $action = trim((string) $request->query('action', ''));
        $adminId = $request->query('admin_id');
        $search = trim((string) $request->query('search', ''));

        $query = AdminAuditLog::with('admin:id,name,email')->latest('id');

        if ($action !== '') {
            $query->where('action', $action);
        }

        if ($adminId !== null && $adminId !== '' && is_numeric($adminId)) {
            $query->where('admin_id', (int) $adminId);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('summary', 'like', "%{$search}%")
                    ->orWhere('action', 'like', "%{$search}%")
                    ->orWhere('ip_address', 'like', "%{$search}%");
            });
        }

        $logs = $query->paginate(20)->withQueryString();
        $actions = AdminAuditLog::query()->select('action')->distinct()->orderBy('action')->pluck('action');
        $admins = Admin::orderBy('name')->get(['id', 'name', 'email']);

        return response()->json([
            'data' => [
                'auditLogs' => $logs,
                'actions' => $actions,
                'admins' => $admins,
            ],
        ]);
    }

    /**
     * Page 6 — System announcement, maintenance mode, and simple user list for broadcasts.
     */
    public function systemSettings(): JsonResponse
    {
        $system = $this->superAdminService->getSystemAnnouncementAndMaintenance();

        return response()->json([
            'data' => [
                'announcement' => $system['announcement'],
                'maintenance' => $system['maintenance'],
                'allUsersSimple' => User::select(['id', 'name', 'email'])->orderBy('name')->get(),
            ],
        ]);
    }

    /**
     * Update global announcement banner settings.
     */
    public function updateAnnouncement(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
            'text' => ['nullable', 'string', 'max:1000'],
            'type' => ['required', 'in:info,warning,danger'],
        ]);

        SystemSetting::set('global_announcement_enabled', (bool) $validated['enabled'], 'system');
        SystemSetting::set('global_announcement_text', trim((string) ($validated['text'] ?? '')), 'system');
        SystemSetting::set('global_announcement_type', (string) $validated['type'], 'system');

        $this->auditService->record(
            $request->user(),
            'system.announcement',
            $validated['enabled'] ? 'تفعيل/تحديث الإعلان العام للمنصة' : 'إيقاف الإعلان العام للمنصة',
            null,
            $validated
        );

        return response()->json([
            'data' => [
                'announcement' => $this->superAdminService->getSystemAnnouncementAndMaintenance()['announcement'],
            ],
            'message' => 'تم حفظ إعدادات الإعلان العام بنجاح.',
        ]);
    }

    /**
     * Toggle global maintenance mode and update displayed message.
     */
    public function updateMaintenance(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
            'message' => ['nullable', 'string', 'max:500'],
        ]);

        $message = trim((string) ($validated['message'] ?? '')) ?: 'المنصة في وضع الصيانة المؤقتة حالياً. يرجى المحاولة لاحقاً.';
        SystemSetting::set('maintenance_mode_enabled', (bool) $validated['enabled'], 'system');
        SystemSetting::set('maintenance_mode_message', $message, 'system');

        $this->auditService->record(
            $request->user(),
            'system.maintenance',
            $validated['enabled'] ? 'تفعيل وضع الصيانة الشامل للمنصة' : 'إيقاف وضع الصيانة وإعادة فتح المنصة',
            null,
            ['enabled' => (bool) $validated['enabled'], 'message' => $message]
        );

        return response()->json([
            'data' => [
                'maintenance' => $this->superAdminService->getSystemAnnouncementAndMaintenance()['maintenance'],
            ],
            'message' => $validated['enabled']
                ? 'تم تفعيل وضع الصيانة بنجاح (المشرف العام غير متأثر).'
                : 'تم إيقاف وضع الصيانة وإعادة تشغيل المنصة.',
        ]);
    }

    /**
     * Store a new merchant user (never allows creating super admins via API).
     */
    public function storeUser(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email', 'unique:admins,email'],
            'password' => ['required', 'string', 'min:6'],
            'plan_id' => ['nullable', 'exists:plans,id'],
        ]);

        $user = DB::transaction(function () use ($validated): User {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
                'email_verified_at' => now(),
            ]);

            if (! empty($validated['plan_id'])) {
                $plan = Plan::findOrFail((int) $validated['plan_id']);
                $this->superAdminService->activateSubscriptionForUser($user, $plan, 12);
            }

            return $user;
        });

        $this->auditService->record($request->user(), 'user.create', "إنشاء المستخدم {$user->email}", $user);

        return response()->json([
            'data' => ['user' => $user->load('activeSubscription.plan')->loadCount('businesses')],
            'message' => "تم إنشاء المستخدم {$user->name} بنجاح.",
        ], 201);
    }

    /**
     * Update a merchant user.
     */
    public function updateUser(Request $request, User $user): JsonResponse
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
                    $this->superAdminService->activateSubscriptionForUser($user, $plan, 12);
                }
            }
        });

        $this->auditService->record($request->user(), 'user.update', "تحديث بيانات المستخدم {$user->email}", $user);

        return response()->json([
            'data' => ['user' => $user->fresh('activeSubscription.plan')->loadCount('businesses')],
            'message' => "تم تحديث بيانات المستخدم {$user->name} بنجاح.",
        ]);
    }

    /**
     * Delete a merchant user.
     */
    public function destroyUser(Request $request, User $user): JsonResponse
    {
        $currentAdmin = $request->user();

        $userName = $user->name;
        $userEmail = $user->email;
        $userId = $user->id;
        $user->tokens()->delete();
        $user->delete();

        $this->auditService->record($currentAdmin, 'user.delete', "حذف المستخدم {$userEmail}", null, ['deleted_user_id' => $userId]);

        return response()->json([
            'data' => null,
            'message' => "تم حذف المستخدم {$userName} بنجاح.",
        ]);
    }

    /**
     * Assign or switch a user's active subscription plan cleanly.
     */
    public function assignUserPlan(Request $request, User $user): JsonResponse
    {
        $validated = $request->validate([
            'plan_id' => ['required', 'exists:plans,id'],
            'duration_months' => ['nullable', 'integer', 'min:1', 'max:120'],
        ]);

        $months = (int) ($validated['duration_months'] ?? 12);
        $plan = Plan::findOrFail((int) $validated['plan_id']);

        $subscription = $this->superAdminService->activateSubscriptionForUser($user, $plan, $months);

        $this->auditService->record(
            $request->user(),
            'subscription.assign',
            "تعيين باقة {$plan->name} للمستخدم {$user->email} لمدة {$months} شهر",
            $subscription,
            ['user_id' => $user->id, 'plan_id' => $plan->id, 'duration_months' => $months]
        );

        return response()->json([
            'data' => ['subscription' => $subscription->load('plan')],
            'message' => "تم تعيين الباقة للمستخدم {$user->name} بنجاح.",
        ]);
    }

    /**
     * Store a business from Super Admin.
     */
    public function storeBusiness(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'user_id' => ['required', 'exists:users,id'],
        ]);

        $business = Business::create([
            'name' => $validated['name'],
            'user_id' => $validated['user_id'],
        ]);

        $this->auditService->record($request->user(), 'business.create', "إنشاء متجر {$business->name}", $business);

        return response()->json([
            'data' => ['business' => $business->load('user:id,name,email')->loadCount(['contacts', 'conversations'])],
            'message' => "تم إنشاء المتجر {$business->name} بنجاح.",
        ], 201);
    }

    /**
     * Update a business from Super Admin.
     */
    public function updateBusiness(Request $request, Business $business): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'user_id' => ['required', 'exists:users,id'],
        ]);

        $business->update([
            'name' => $validated['name'],
            'user_id' => $validated['user_id'],
        ]);

        $this->auditService->record($request->user(), 'business.update', "تحديث بيانات متجر {$business->name}", $business);

        return response()->json([
            'data' => ['business' => $business->fresh('user:id,name,email')->loadCount(['contacts', 'conversations'])],
            'message' => "تم تحديث بيانات المتجر {$business->name} بنجاح.",
        ]);
    }

    /**
     * Delete a business from Super Admin.
     */
    public function destroyBusiness(Request $request, Business $business): JsonResponse
    {
        $name = $business->name;
        $businessId = $business->id;
        $business->delete();

        $this->auditService->record($request->user(), 'business.delete', "حذف متجر {$name}", null, ['deleted_business_id' => $businessId]);

        return response()->json([
            'data' => null,
            'message' => "تم حذف المتجر {$name} وجميع بياناته المرتبطة.",
        ]);
    }

    /**
     * Store a pricing plan (preserving 0 vs null quotas).
     */
    public function storePlan(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'in:standard,premium'],
            'description' => ['nullable', 'string', 'max:1000'],
            'max_businesses' => ['nullable', 'integer', 'min:1'],
            'monthly_message_quota' => ['nullable', 'integer', 'min:0'],
            'monthly_ai_quota' => ['nullable', 'integer', 'min:0'],
            'daily_summarize_limit' => ['nullable', 'integer', 'min:0'],
            'included_ai_credit_egp' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'price_monthly' => ['required', 'numeric', 'min:0'],
            'price_yearly' => ['required', 'numeric', 'min:0'],
            'features' => ['nullable', 'array'],
            'is_active' => ['nullable', 'boolean'],
            'is_trial_default' => ['nullable', 'boolean'],
        ]);

        $isTrialDefault = (bool) ($validated['is_trial_default'] ?? false);
        $dailySummarizeLimit = array_key_exists('daily_summarize_limit', $validated)
            ? $this->superAdminService->nullableInt($validated['daily_summarize_limit'])
            : 20;

        $plan = DB::transaction(function () use ($validated, $isTrialDefault, $dailySummarizeLimit): Plan {
            $plan = Plan::create([
                'name' => $validated['name'],
                'type' => $validated['type'],
                'description' => $validated['description'] ?? null,
                'max_businesses' => $this->superAdminService->nullableInt($validated['max_businesses'] ?? null),
                'monthly_message_quota' => $this->superAdminService->nullableInt($validated['monthly_message_quota'] ?? null),
                'monthly_ai_quota' => $this->superAdminService->nullableInt($validated['monthly_ai_quota'] ?? null),
                'daily_summarize_limit' => $dailySummarizeLimit,
                'included_ai_credit_egp' => array_key_exists('included_ai_credit_egp', $validated) && $validated['included_ai_credit_egp'] !== null
                    ? round((float) $validated['included_ai_credit_egp'], 4)
                    : 50.0000,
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

        $this->auditService->record($request->user(), 'plan.create', "إنشاء باقة {$plan->name}", $plan);

        return response()->json([
            'data' => ['plan' => $plan->loadCount('subscriptions')],
            'message' => "تمت إضافة باقة التسعير {$plan->name} بنجاح.",
        ], 201);
    }

    /**
     * Update a pricing plan.
     */
    public function updatePlan(Request $request, Plan $plan): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'in:standard,premium'],
            'description' => ['nullable', 'string', 'max:1000'],
            'max_businesses' => ['nullable', 'integer', 'min:1'],
            'monthly_message_quota' => ['nullable', 'integer', 'min:0'],
            'monthly_ai_quota' => ['nullable', 'integer', 'min:0'],
            'daily_summarize_limit' => ['nullable', 'integer', 'min:0'],
            'included_ai_credit_egp' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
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
            ? $this->superAdminService->nullableInt($validated['daily_summarize_limit'])
            : $plan->daily_summarize_limit;

        DB::transaction(function () use ($validated, $plan, $isTrialDefault, $dailySummarizeLimit): void {
            $plan->update([
                'name' => $validated['name'],
                'type' => $validated['type'],
                'description' => $validated['description'] ?? null,
                'max_businesses' => $this->superAdminService->nullableInt($validated['max_businesses'] ?? null),
                'monthly_message_quota' => $this->superAdminService->nullableInt($validated['monthly_message_quota'] ?? null),
                'monthly_ai_quota' => $this->superAdminService->nullableInt($validated['monthly_ai_quota'] ?? null),
                'daily_summarize_limit' => $dailySummarizeLimit,
                'included_ai_credit_egp' => array_key_exists('included_ai_credit_egp', $validated) && $validated['included_ai_credit_egp'] !== null
                    ? round((float) $validated['included_ai_credit_egp'], 4)
                    : (float) ($plan->included_ai_credit_egp ?? 50.0000),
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

        $this->auditService->record($request->user(), 'plan.update', "تحديث باقة {$plan->name}", $plan);

        return response()->json([
            'data' => ['plan' => $plan->fresh()->loadCount('subscriptions')],
            'message' => "تم تحديث باقة التسعير {$plan->name} بنجاح.",
        ]);
    }

    /**
     * Delete a pricing plan.
     */
    public function destroyPlan(Request $request, Plan $plan): JsonResponse
    {
        if ($plan->subscriptions()->exists()) {
            return response()->json([
                'message' => 'لا يمكن حذف باقة مرتبطة بمشتركين فعليين. يمكنك تعطيلها بدلاً من ذلك.',
            ], 422);
        }

        $name = $plan->name;
        $planId = $plan->id;
        $plan->delete();

        $this->auditService->record($request->user(), 'plan.delete', "حذف باقة {$name}", null, ['deleted_plan_id' => $planId]);

        return response()->json([
            'data' => null,
            'message' => "تم حذف الباقة {$name} بنجاح.",
        ]);
    }

    /**
     * Toggle Plan active status.
     */
    public function togglePlanActive(Request $request, Plan $plan): JsonResponse
    {
        $plan->is_active = ! $plan->is_active;
        $plan->save();

        $status = $plan->is_active ? 'تفعيل' : 'تعطيل';
        $this->auditService->record($request->user(), 'plan.toggle', "{$status} باقة {$plan->name}", $plan, ['is_active' => $plan->is_active]);

        return response()->json([
            'data' => ['plan' => $plan->fresh()->loadCount('subscriptions')],
            'message' => "تم {$status} الباقة {$plan->name} بنجاح.",
        ]);
    }

    /**
     * List all add-on packs for Super Admin management.
     */
    public function indexAddonPacks(): JsonResponse
    {
        $addonPacks = AddonPack::orderBy('type')->orderBy('price')->get();

        return response()->json([
            'data' => ['addonPacks' => $addonPacks],
        ]);
    }

    /**
     * Store a new add-on / top-up pack.
     */
    public function storeAddonPack(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:120', 'unique:addon_packs,slug'],
            'type' => ['required', 'in:'.implode(',', AddonPack::TYPES)],
            'quantity' => ['required', 'integer', 'min:1'],
            'price' => ['required', 'numeric', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $pack = AddonPack::create([
            'name' => $validated['name'],
            'slug' => $validated['slug'],
            'type' => $validated['type'],
            'quantity' => (int) $validated['quantity'],
            'price' => $validated['price'],
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ]);

        $this->auditService->record($request->user(), 'addon.create', "إنشاء حزمة شحن {$pack->name}", $pack);

        return response()->json([
            'data' => ['addonPack' => $pack],
            'message' => "تمت إضافة حزمة الشحن {$pack->name} بنجاح.",
        ], 201);
    }

    /**
     * Update an existing add-on / top-up pack.
     */
    public function updateAddonPack(Request $request, AddonPack $addonPack): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:120', 'unique:addon_packs,slug,'.$addonPack->id],
            'type' => ['required', 'in:'.implode(',', AddonPack::TYPES)],
            'quantity' => ['required', 'integer', 'min:1'],
            'price' => ['required', 'numeric', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $addonPack->update([
            'name' => $validated['name'],
            'slug' => $validated['slug'],
            'type' => $validated['type'],
            'quantity' => (int) $validated['quantity'],
            'price' => $validated['price'],
            'is_active' => array_key_exists('is_active', $validated)
                ? (bool) $validated['is_active']
                : (bool) $addonPack->is_active,
        ]);

        $this->auditService->record($request->user(), 'addon.update', "تحديث حزمة شحن {$addonPack->name}", $addonPack);

        return response()->json([
            'data' => ['addonPack' => $addonPack->fresh()],
            'message' => "تم تحديث حزمة الشحن {$addonPack->name} بنجاح.",
        ]);
    }

    /**
     * Delete an add-on / top-up pack.
     */
    public function destroyAddonPack(Request $request, AddonPack $addonPack): JsonResponse
    {
        $name = $addonPack->name;
        $packId = $addonPack->id;
        $addonPack->delete();

        $this->auditService->record($request->user(), 'addon.delete', "حذف حزمة شحن {$name}", null, ['deleted_addon_pack_id' => $packId]);

        return response()->json([
            'data' => null,
            'message' => "تم حذف حزمة الشحن {$name} بنجاح.",
        ]);
    }

    /**
     * Update Meta App settings (only overwrite non-empty secret).
     */
    public function updateMetaSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'app_id' => ['nullable', 'string', 'max:255'],
            'app_secret' => ['nullable', 'string', 'max:255'],
            'config_id' => ['nullable', 'string', 'max:255'],
            'oauth_mode' => ['nullable', 'in:development,production'],
            'scopes' => ['nullable', 'string', 'max:2000'],
            'verify_token' => ['nullable', 'string', 'max:255'],
        ]);

        SystemSetting::set('meta_app_id', trim((string) ($validated['app_id'] ?? '')), 'meta');

        $newSecret = trim((string) ($validated['app_secret'] ?? ''));
        if ($newSecret !== '') {
            SystemSetting::set('meta_app_secret', $newSecret, 'meta');
        }

        if (array_key_exists('config_id', $validated)) {
            SystemSetting::set('meta_config_id', trim((string) ($validated['config_id'] ?? '')), 'meta');
        }

        if (array_key_exists('oauth_mode', $validated) && ! empty($validated['oauth_mode'])) {
            SystemSetting::set('meta_oauth_mode', (string) $validated['oauth_mode'], 'meta');
        }

        if (array_key_exists('scopes', $validated)) {
            SystemSetting::set('meta_scopes', trim((string) ($validated['scopes'] ?? '')), 'meta');
        }

        $verifyToken = trim((string) ($validated['verify_token'] ?? ''));
        if ($verifyToken !== '') {
            SystemSetting::set('meta_webhook_verify_token', $verifyToken, 'meta');
        }

        $this->auditService->record($request->user(), 'settings.update', 'تحديث إعدادات Meta OAuth');

        return response()->json([
            'data' => ['updated' => true],
            'message' => 'تم حفظ وتحديث إعدادات تطبيق Meta (Facebook & Instagram) بنجاح.',
        ]);
    }

    /**
     * Update TikTok App settings including configurable scopes.
     */
    public function updateTikTokSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'client_key' => ['nullable', 'string', 'max:255'],
            'client_secret' => ['nullable', 'string', 'max:255'],
            'scopes' => ['nullable', 'string', 'max:1000'],
        ]);

        SystemSetting::set('tiktok_client_key', trim((string) ($validated['client_key'] ?? '')), 'tiktok');

        $newSecret = trim((string) ($validated['client_secret'] ?? ''));
        if ($newSecret !== '') {
            SystemSetting::set('tiktok_client_secret', $newSecret, 'tiktok');
        }

        if (array_key_exists('scopes', $validated)) {
            SystemSetting::set('tiktok_scopes', trim((string) ($validated['scopes'] ?? '')), 'tiktok');
        }

        $this->auditService->record($request->user(), 'settings.update', 'تحديث إعدادات TikTok OAuth');

        return response()->json([
            'data' => ['updated' => true],
            'message' => 'تم حفظ وتحديث إعدادات تطبيق TikTok بنجاح.',
        ]);
    }

    /**
     * Update Google Auth App settings.
     */
    public function updateGoogleSettings(Request $request): JsonResponse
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

        $this->auditService->record($request->user(), 'settings.update', 'تحديث إعدادات Google OAuth');

        return response()->json([
            'data' => ['updated' => true],
            'message' => 'تم حفظ وتحديث إعدادات تطبيق Google بنجاح.',
        ]);
    }

    /**
     * Update centralized Groq AI settings.
     */
    public function updateGroqSettings(Request $request): JsonResponse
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

        $this->auditService->record($request->user(), 'settings.update', 'تحديث إعدادات Groq AI');

        return response()->json([
            'data' => ['updated' => true],
            'message' => 'تم حفظ وتحديث إعدادات Groq للذكاء الاصطناعي بنجاح.',
        ]);
    }

    /**
     * Update dynamic AI token pricing, exchange rate, and markup percentage.
     */
    public function updateAiPricingSettings(Request $request, AiBillingService $billingService): JsonResponse
    {
        $validated = $request->validate([
            'usd_to_egp_rate' => ['required', 'numeric', 'min:0.01', 'max:10000'],
            'ai_markup_percentage' => ['required', 'numeric', 'min:0', 'max:1000'],
            'models' => ['required', 'array', 'min:1'],
            'models.*.input_price_per_1m_usd' => ['required', 'numeric', 'min:0', 'max:10000'],
            'models.*.output_price_per_1m_usd' => ['required', 'numeric', 'min:0', 'max:10000'],
        ]);

        $pricing = $billingService->updatePricingSettings(
            (float) $validated['usd_to_egp_rate'],
            (float) $validated['ai_markup_percentage'],
            $validated['models']
        );

        $this->auditService->record($request->user(), 'settings.update', 'تحديث تسعير الذكاء الاصطناعي وسعر الصرف', null, [
            'usd_to_egp_rate' => $validated['usd_to_egp_rate'],
            'ai_markup_percentage' => $validated['ai_markup_percentage'],
        ]);

        return response()->json([
            'data' => ['aiPricing' => $pricing],
            'message' => 'تم حفظ إعدادات تسعير الذكاء الاصطناعي وسعر الصرف بنجاح.',
        ]);
    }

    /**
     * Manually add or set free/paid AI wallet balance for a tenant business.
     */
    public function adjustBusinessAiWallet(
        Request $request,
        Business $business,
        AiBillingService $billingService
    ): JsonResponse {
        $validated = $request->validate([
            'balance_type' => ['required', 'in:free,paid'],
            'operation' => ['required', 'in:add,set'],
            'amount' => ['required', 'numeric', 'min:-999999', 'max:999999'],
        ]);

        $updated = $billingService->adjustBalance(
            (int) $business->id,
            (string) $validated['balance_type'],
            (string) $validated['operation'],
            (float) $validated['amount']
        );

        $typeLabel = $validated['balance_type'] === 'free' ? 'المجاني' : 'المدفوع';

        $this->auditService->record(
            $request->user(),
            'wallet.adjust',
            "تعديل الرصيد {$typeLabel} لمتجر {$updated->name} ({$validated['operation']} {$validated['amount']} ج.م)",
            $updated,
            $validated
        );

        return response()->json([
            'data' => [
                'business' => $updated->only(['id', 'name', 'user_id']),
                'wallet' => [
                    'balance' => round((float) ($updated->user?->wallet_balance ?? 0), 4),
                    'free_ai_balance' => round((float) ($updated->user?->free_ai_balance ?? 0), 4),
                ],
                'total_ai_balance' => $updated->totalAiBalance(),
            ],
            'message' => "تم تحديث الرصيد {$typeLabel} لمحفظة المالك لمتجر {$updated->name} بنجاح.",
        ]);
    }

    /**
     * Adjust an owner's unified wallet balance (credit/debit) or free AI credit balance.
     */
    public function adjustUserWallet(
        Request $request,
        User $user,
        WalletService $walletService,
        AiBillingService $billingService
    ): JsonResponse {
        $validated = $request->validate([
            'balance_type' => ['required', 'in:wallet,free_ai'],
            'operation' => ['required', 'in:credit,debit,set'],
            'amount' => ['required', 'numeric', 'min:0', 'max:999999'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        $amount = round((float) $validated['amount'], 4);
        $description = trim((string) ($validated['description'] ?? 'تعديل إداري للرصيد'));

        if ($validated['balance_type'] === 'free_ai') {
            $signedAmount = $validated['operation'] === 'debit' ? -$amount : $amount;
            $op = $validated['operation'] === 'set' ? 'set' : 'add';
            $updated = $billingService->adjustFreeAiBalance((int) $user->id, $op, $signedAmount);
        } else {
            if ($validated['operation'] === 'credit' && $amount > 0) {
                $walletService->credit($user, $amount, 'admin_adjustment', $description);
            } elseif ($validated['operation'] === 'debit' && $amount > 0) {
                $walletService->debit($user, $amount, 'admin_adjustment', $description, null, null, [], true);
            } elseif ($validated['operation'] === 'set') {
                $delta = round($amount - (float) $user->fresh()->wallet_balance, 4);
                if ($delta > 0) {
                    $walletService->credit($user, $delta, 'admin_adjustment', $description);
                } elseif ($delta < 0) {
                    $walletService->debit($user, abs($delta), 'admin_adjustment', $description, null, null, [], true);
                }
            }
            $updated = $user->fresh();
        }

        $this->auditService->record(
            $request->user(),
            'wallet.adjust',
            "تعديل محفظة {$user->email} ({$validated['balance_type']}: {$validated['operation']} {$amount} ج.م)",
            $user,
            ['balance_type' => $validated['balance_type'], 'operation' => $validated['operation'], 'amount' => $amount, 'description' => $description]
        );

        return response()->json([
            'data' => [
                'user' => $updated->only(['id', 'name', 'email', 'wallet_balance', 'free_ai_balance']),
            ],
            'message' => "تم تحديث محفظة {$updated->name} بنجاح.",
        ]);
    }

    /**
     * Update manual gateway settings (InstaPay & Vodafone Cash).
     */
    public function updateManualGatewaySettings(Request $request, WalletService $walletService): JsonResponse
    {
        $validated = $request->validate([
            'instapay_address' => ['nullable', 'string', 'max:255'],
            'instapay_name' => ['nullable', 'string', 'max:255'],
            'vodafone_cash_number' => ['nullable', 'string', 'max:50'],
        ]);

        SystemSetting::set('instapay_address', trim((string) ($validated['instapay_address'] ?? '')), 'payment_gateways');
        SystemSetting::set('instapay_name', trim((string) ($validated['instapay_name'] ?? '')), 'payment_gateways');
        SystemSetting::set('vodafone_cash_number', trim((string) ($validated['vodafone_cash_number'] ?? '')), 'payment_gateways');

        $this->auditService->record($request->user(), 'settings.update', 'تحديث إعدادات InstaPay و Vodafone Cash');

        return response()->json([
            'data' => ['manualGateways' => $walletService->getManualGatewaySettings()],
            'message' => 'تم حفظ إعدادات InstaPay و Vodafone Cash بنجاح.',
        ]);
    }

    /**
     * List manual wallet top-up requests for Super Admin review.
     */
    public function indexTopupRequests(Request $request): JsonResponse
    {
        $status = trim((string) $request->query('status', ''));

        $query = WalletTopupRequest::with(['user:id,name,email,wallet_balance', 'reviewer:id,name'])
            ->latest('id');

        if (in_array($status, WalletTopupRequest::STATUSES, true)) {
            $query->where('status', $status);
        }

        return response()->json([
            'data' => [
                'topupRequests' => $query->limit(100)->get(),
                'pendingCount' => WalletTopupRequest::where('status', 'pending')->count(),
            ],
        ]);
    }

    /**
     * Serve a private manual top-up receipt image to an authorized Super Admin.
     */
    public function showTopupReceipt(WalletTopupRequest $topupRequest): StreamedResponse
    {
        if (! Storage::disk('local')->exists($topupRequest->receipt_path)) {
            abort(404);
        }

        return Storage::disk('local')->response($topupRequest->receipt_path);
    }

    /**
     * Approve a pending manual top-up request and atomically credit the owner's wallet.
     */
    public function approveTopupRequest(
        Request $request,
        WalletTopupRequest $topupRequest,
        WalletService $walletService
    ): JsonResponse {
        $validated = $request->validate([
            'admin_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $admin = $request->user();

        $approved = DB::transaction(function () use ($topupRequest, $walletService, $validated, $admin): ?WalletTopupRequest {
            $locked = WalletTopupRequest::whereKey($topupRequest->id)->lockForUpdate()->first();
            if (! $locked || $locked->status !== 'pending') {
                return null;
            }

            $locked->update([
                'status' => 'approved',
                'admin_notes' => isset($validated['admin_notes']) ? trim((string) $validated['admin_notes']) : $locked->admin_notes,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
            ]);

            $methodLabel = $locked->method === 'instapay' ? 'InstaPay' : 'Vodafone Cash';
            $walletService->credit(
                (int) $locked->user_id,
                (float) $locked->amount_egp,
                'topup',
                "شحن المحفظة عبر {$methodLabel} (مرجع: {$locked->sender_reference})",
                WalletTopupRequest::class,
                (int) $locked->id,
                [
                    'method' => $locked->method,
                    'sender_reference' => $locked->sender_reference,
                    'approved_by' => $admin->id,
                ]
            );

            return $locked->fresh(['user:id,name,email,wallet_balance', 'reviewer:id,name']);
        });

        if (! $approved) {
            return response()->json([
                'message' => 'تمت مراجعة هذا الطلب مسبقاً ولا يمكن اعتماده مرة أخرى.',
            ], 422);
        }

        $this->auditService->record(
            $admin,
            'topup.approve',
            "اعتماد طلب شحن #{$approved->id} بمبلغ {$approved->amount_egp} ج.م",
            $approved,
            ['user_id' => $approved->user_id, 'amount_egp' => (float) $approved->amount_egp, 'method' => $approved->method]
        );

        $owner = User::find((int) $approved->user_id);
        if ($owner) {
            app(PushNotificationService::class)->notifyBillingEvent(
                $owner,
                'تم اعتماد طلب شحن المحفظة',
                "تم اعتماد مبلغ {$approved->amount_egp} ج.م وإضافته إلى رصيد محفظتك."
            );
        }

        return response()->json([
            'data' => ['topupRequest' => $approved],
            'message' => 'تم اعتماد طلب الشحن وإضافة المبلغ لمحفظة المالك بنجاح.',
        ]);
    }

    /**
     * Reject a pending manual top-up request without crediting the wallet.
     */
    public function rejectTopupRequest(Request $request, WalletTopupRequest $topupRequest): JsonResponse
    {
        $validated = $request->validate([
            'admin_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $admin = $request->user();

        $rejected = DB::transaction(function () use ($topupRequest, $validated, $admin): ?WalletTopupRequest {
            $locked = WalletTopupRequest::whereKey($topupRequest->id)->lockForUpdate()->first();
            if (! $locked || $locked->status !== 'pending') {
                return null;
            }

            $locked->update([
                'status' => 'rejected',
                'admin_notes' => isset($validated['admin_notes']) ? trim((string) $validated['admin_notes']) : $locked->admin_notes,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
            ]);

            return $locked->fresh(['user:id,name,email,wallet_balance', 'reviewer:id,name']);
        });

        if (! $rejected) {
            return response()->json([
                'message' => 'تمت مراجعة هذا الطلب مسبقاً ولا يمكن رفضه مرة أخرى.',
            ], 422);
        }

        $this->auditService->record(
            $admin,
            'topup.reject',
            "رفض طلب شحن #{$rejected->id}",
            $rejected,
            ['user_id' => $rejected->user_id, 'admin_notes' => $rejected->admin_notes]
        );

        $owner = User::find((int) $rejected->user_id);
        if ($owner) {
            app(PushNotificationService::class)->notifyBillingEvent(
                $owner,
                'تم رفض طلب شحن المحفظة',
                $rejected->admin_notes ? "السبب: {$rejected->admin_notes}" : 'تم رفض طلب الشحن. يرجى مراجعة البيانات والمحاولة مجدداً.'
            );
        }

        return response()->json([
            'data' => ['topupRequest' => $rejected],
            'message' => 'تم رفض طلب الشحن بنجاح.',
        ]);
    }

    /**
     * Update Fawry payment gateway settings.
     */
    public function updateFawrySettings(Request $request): JsonResponse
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

        $this->auditService->record($request->user(), 'settings.update', 'تحديث إعدادات بوابة فوري (Fawry)');

        return response()->json([
            'data' => ['updated' => true],
            'message' => 'تم حفظ وتحديث إعدادات بوابة فوري بنجاح.',
        ]);
    }

    /**
     * Validate OAuth configuration health across Meta, TikTok, and Google without exposing secrets.
     */
    public function oauthHealth(
        MetaOAuthService $metaService,
        TikTokOAuthService $tiktokService,
        GoogleAuthService $googleService
    ): JsonResponse {
        $isSecretEncrypted = function (string $key): bool {
            $row = SystemSetting::where('key', $key)->first();
            if (! $row || $row->value === null || $row->value === '') {
                return false;
            }

            try {
                Crypt::decryptString($row->value);

                return true;
            } catch (DecryptException) {
                return false;
            }
        };

        $validateUrl = function (string $uri): array {
            $isValid = filter_var($uri, FILTER_VALIDATE_URL) !== false
                && in_array(strtolower((string) parse_url($uri, PHP_URL_SCHEME)), ['http', 'https'], true);
            $usesHttps = strtolower((string) parse_url($uri, PHP_URL_SCHEME)) === 'https';

            return ['valid' => $isValid, 'https' => $usesHttps];
        };

        $resolveStatus = function (bool $configured, array $issues): string {
            if (! $configured) {
                return 'incomplete';
            }

            return empty($issues) ? 'healthy' : 'warning';
        };

        // Meta
        $metaAppId = (string) ($metaService->getClientId() ?? '');
        $metaSecret = (string) ($metaService->getClientSecret() ?? '');
        $metaConfigId = $metaService->getConfigId();
        $metaMode = $metaService->getOAuthMode();
        $metaRedirect = $metaService->getDefaultRedirectUri();
        $metaUrlCheck = $validateUrl($metaRedirect);
        $metaEncrypted = $isSecretEncrypted('meta_app_secret');
        $metaScopes = $metaService->getScopes();
        $metaConfigured = $metaAppId !== '' && $metaSecret !== '';
        $metaIssues = [];

        if ($metaAppId === '') {
            $metaIssues[] = 'لم يتم تعيين Meta App ID.';
        }
        if ($metaSecret === '') {
            $metaIssues[] = 'لم يتم تعيين Meta App Secret.';
        } elseif (! $metaEncrypted && SystemSetting::where('key', 'meta_app_secret')->exists()) {
            $metaIssues[] = 'المفتاح السري Meta App Secret مخزّن في قاعدة البيانات بدون تشفير. أعد حفظه من النموذج لتشفيره.';
        }
        if (! $metaUrlCheck['valid']) {
            $metaIssues[] = 'رابط Redirect URI الخاص بـ Meta غير صالح.';
        } elseif (! $metaUrlCheck['https'] && app()->environment('production')) {
            $metaIssues[] = 'تطبيق Meta يتطلب رابط Redirect URI يبدأ بـ HTTPS في بيئة الإنتاج.';
        }

        // TikTok
        $ttKey = (string) ($tiktokService->getClientKey() ?? '');
        $ttSecret = (string) ($tiktokService->getClientSecret() ?? '');
        $ttRedirect = $tiktokService->getDefaultRedirectUri();
        $ttUrlCheck = $validateUrl($ttRedirect);
        $ttEncrypted = $isSecretEncrypted('tiktok_client_secret');
        $ttScopes = $tiktokService->getScopes();
        $ttConfigured = $ttKey !== '' && $ttSecret !== '';
        $ttIssues = [];

        if ($ttKey === '') {
            $ttIssues[] = 'لم يتم تعيين TikTok Client Key.';
        }
        if ($ttSecret === '') {
            $ttIssues[] = 'لم يتم تعيين TikTok Client Secret.';
        } elseif (! $ttEncrypted && SystemSetting::where('key', 'tiktok_client_secret')->exists()) {
            $ttIssues[] = 'المفتاح السري TikTok Client Secret مخزّن بدون تشفير. أعد حفظه من النموذج لتشفيره.';
        }
        if (! $ttUrlCheck['valid']) {
            $ttIssues[] = 'رابط Redirect URI الخاص بـ TikTok غير صالح.';
        } elseif (! $ttUrlCheck['https'] && app()->environment('production')) {
            $ttIssues[] = 'تطبيق TikTok يتطلب رابط Redirect URI يبدأ بـ HTTPS في بيئة الإنتاج.';
        }

        // Google
        $ggClientId = (string) ($googleService->getClientId() ?? '');
        $ggSecret = (string) ($googleService->getClientSecret() ?? '');
        $ggEnabled = $googleService->isEnabled();
        $ggRedirect = $googleService->getRedirectUri();
        $ggUrlCheck = $validateUrl($ggRedirect);
        $ggEncrypted = $isSecretEncrypted('google_client_secret');
        $ggConfigured = $ggClientId !== '' && $ggSecret !== '';
        $ggIssues = [];

        if ($ggClientId === '') {
            $ggIssues[] = 'لم يتم تعيين Google Client ID.';
        }
        if ($ggSecret === '') {
            $ggIssues[] = 'لم يتم تعيين Google Client Secret.';
        } elseif (! $ggEncrypted && SystemSetting::where('key', 'google_client_secret')->exists()) {
            $ggIssues[] = 'المفتاح السري Google Client Secret مخزّن بدون تشفير. أعد حفظه من النموذج لتشفيره.';
        }
        if (! $ggUrlCheck['valid']) {
            $ggIssues[] = 'رابط Redirect URI الخاص بـ Google غير صالح.';
        } elseif (! $ggUrlCheck['https'] && app()->environment('production')) {
            $ggIssues[] = 'تطبيق Google يتطلب رابط Redirect URI يبدأ بـ HTTPS في بيئة الإنتاج.';
        }

        $providers = [
            'meta' => [
                'status' => $resolveStatus($metaConfigured, $metaIssues),
                'configured' => $metaConfigured,
                'has_secret' => $metaSecret !== '',
                'secret_encrypted' => $metaEncrypted,
                'redirect_uri' => $metaRedirect,
                'login_redirect_uri' => route('auth.facebook.callback'),
                'redirect_uri_valid' => $metaUrlCheck['valid'],
                'uses_https' => $metaUrlCheck['https'],
                'config_id_set' => $metaConfigId !== null,
                'uses_config_id' => $metaConfigId !== null,
                'oauth_mode' => $metaMode,
                'active_scopes' => $metaScopes,
                'issues' => $metaIssues,
            ],
            'tiktok' => [
                'status' => $resolveStatus($ttConfigured, $ttIssues),
                'configured' => $ttConfigured,
                'has_secret' => $ttSecret !== '',
                'secret_encrypted' => $ttEncrypted,
                'redirect_uri' => $ttRedirect,
                'redirect_uri_valid' => $ttUrlCheck['valid'],
                'uses_https' => $ttUrlCheck['https'],
                'active_scopes' => $ttScopes,
                'issues' => $ttIssues,
            ],
            'google' => [
                'status' => $resolveStatus($ggConfigured, $ggIssues),
                'configured' => $ggConfigured,
                'enabled' => $ggEnabled,
                'has_secret' => $ggSecret !== '',
                'secret_encrypted' => $ggEncrypted,
                'redirect_uri' => $ggRedirect,
                'redirect_uri_valid' => $ggUrlCheck['valid'],
                'uses_https' => $ggUrlCheck['https'],
                'active_scopes' => ['openid', 'email', 'profile'],
                'issues' => $ggIssues,
            ],
        ];

        $statuses = array_column($providers, 'status');
        $overallStatus = in_array('incomplete', $statuses, true)
            ? 'incomplete'
            : (in_array('warning', $statuses, true) ? 'warning' : 'healthy');

        return response()->json([
            'data' => [
                'status' => $overallStatus,
                'checked_at' => now()->toIso8601String(),
                'providers' => $providers,
            ],
            'message' => 'تم فحص إعدادات OAuth للمزودين بنجاح.',
        ]);
    }

    /**
     * Save encrypted Firebase Cloud Messaging (HTTP v1) service account credentials.
     */
    public function updateFirebaseSettings(Request $request, PushNotificationService $pushService): JsonResponse
    {
        $validated = $request->validate([
            'service_account_json' => ['nullable', 'string'],
            'enabled' => ['required', 'boolean'],
        ]);

        $rawJson = trim((string) ($validated['service_account_json'] ?? ''));
        if ($rawJson !== '') {
            $decoded = json_decode($rawJson, true);
            if (! is_array($decoded) || json_last_error() !== JSON_ERROR_NONE) {
                return response()->json([
                    'message' => 'ملف Firebase Service Account JSON غير صالح.',
                ], 422);
            }

            if (empty($decoded['project_id']) || empty($decoded['client_email']) || empty($decoded['private_key'])) {
                return response()->json([
                    'message' => 'يجب أن يحتوي JSON على الحقول: project_id و client_email و private_key.',
                ], 422);
            }

            SystemSetting::set('firebase_service_account_json', json_encode($decoded), 'firebase');
        }

        SystemSetting::set('firebase_push_enabled', (bool) $validated['enabled'], 'firebase');

        $this->auditService->record($request->user(), 'settings.update', 'تحديث إعدادات Firebase FCM v1');

        return response()->json([
            'data' => ['firebase' => $pushService->getMaskedConfig()],
            'message' => 'تم حفظ إعدادات Firebase Cloud Messaging بنجاح.',
        ]);
    }

    /**
     * Send a custom push & in-app broadcast notification from Super Admin.
     */
    public function broadcastNotification(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:2000'],
            'target' => ['required', 'in:all,owners,team,user'],
            'target_user_id' => ['nullable', 'integer', 'exists:users,id', 'required_if:target,user'],
            'deep_link_route' => ['nullable', 'string', 'max:255'],
        ]);

        $target = (string) $validated['target'];
        $descriptors = [];

        if ($target === 'user') {
            $descriptors[] = ['type' => User::class, 'id' => (int) $validated['target_user_id']];
        } else {
            if (in_array($target, ['all', 'owners'], true)) {
                foreach (User::pluck('id') as $userId) {
                    $descriptors[] = ['type' => User::class, 'id' => (int) $userId];
                }
            }

            if (in_array($target, ['all', 'team'], true)) {
                foreach (TeamMember::where('is_active', true)->pluck('id') as $memberId) {
                    $descriptors[] = ['type' => TeamMember::class, 'id' => (int) $memberId];
                }
            }
        }

        $data = [
            'type' => 'broadcast',
            'route' => trim((string) ($validated['deep_link_route'] ?? '')) ?: '/dashboard',
        ];

        if ($descriptors !== []) {
            SendPushNotificationJob::dispatch(
                $descriptors,
                'broadcast',
                trim((string) $validated['title']),
                trim((string) $validated['body']),
                $data,
                null,
                'broadcasts',
                true
            );
        }

        $this->auditService->record(
            $request->user(),
            'notification.broadcast',
            "إرسال إشعار عام ({$target}) إلى ".count($descriptors).' مستلم',
            null,
            ['target' => $target, 'recipients_count' => count($descriptors), 'title' => $validated['title']]
        );

        return response()->json([
            'data' => ['recipients_count' => count($descriptors)],
            'message' => 'تم إرسال الإشعار العام للطابور بنجاح.',
        ]);
    }

    /**
     * Clear application cache and optimize system.
     */
    public function clearSystemCache(Request $request): JsonResponse
    {
        Artisan::call('optimize:clear');

        $this->auditService->record($request->user(), 'system.optimize', 'تنظيف ذاكرة التخزين المؤقت وإعادة تهيئة النظام');

        return response()->json([
            'data' => ['cleared' => true],
            'message' => 'تم تنظيف ذاكرة التخزين المؤقت (Cache) وإعادة تهيئة النظام بنجاح.',
        ]);
    }

    /**
     * Personal Account — Return current Super Admin profile, active Sanctum tokens, and recent audit logs.
     */
    public function showAccount(Request $request): JsonResponse
    {
        $admin = $request->user();
        $currentTokenId = $admin->currentAccessToken()?->id;

        $tokens = $admin->tokens()
            ->orderByDesc('last_used_at')
            ->orderByDesc('id')
            ->get(['id', 'name', 'last_used_at', 'created_at'])
            ->map(fn ($token): array => [
                'id' => $token->id,
                'name' => $token->name,
                'last_used_at' => $token->last_used_at?->toIso8601String(),
                'created_at' => $token->created_at?->toIso8601String(),
                'is_current' => $currentTokenId !== null && (int) $token->id === (int) $currentTokenId,
            ])
            ->values();

        $recentLogs = AdminAuditLog::where('admin_id', $admin->id)
            ->latest('id')
            ->limit(10)
            ->get();

        return response()->json([
            'data' => [
                'user' => $admin->only(['id', 'name', 'email', 'last_login_at', 'created_at']),
                'tokens' => $tokens,
                'recentAuditLogs' => $recentLogs,
            ],
        ]);
    }

    /**
     * Personal Account — Update current Super Admin name and email.
     */
    public function updateAccountProfile(Request $request): JsonResponse
    {
        $admin = $request->user();
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:admins,email,'.$admin->id],
        ]);

        $admin->update([
            'name' => trim((string) $validated['name']),
            'email' => strtolower(trim((string) $validated['email'])),
        ]);

        $this->auditService->record(
            $admin,
            'admin.profile_update',
            'تحديث بيانات حساب المشرف العام',
            $admin,
            ['email' => $admin->email]
        );

        return response()->json([
            'data' => ['user' => array_merge($admin->fresh()->only(['id', 'name', 'email', 'last_login_at', 'created_at']), ['is_super_admin' => true])],
            'message' => 'تم تحديث بيانات حسابك بنجاح.',
        ]);
    }

    /**
     * Personal Account — Update current Super Admin password after verifying current password.
     */
    public function updateAccountPassword(Request $request): JsonResponse
    {
        $admin = $request->user();
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        if (! Hash::check((string) $validated['current_password'], (string) $admin->password)) {
            return response()->json([
                'message' => 'كلمة المرور الحالية غير صحيحة.',
                'errors' => [
                    'current_password' => ['كلمة المرور الحالية غير صحيحة.'],
                ],
            ], 422);
        }

        $admin->update([
            'password' => Hash::make((string) $validated['password']),
        ]);

        $this->auditService->record(
            $admin,
            'admin.password_update',
            'تغيير كلمة مرور المشرف العام',
            $admin
        );

        return response()->json([
            'data' => ['updated' => true],
            'message' => 'تم تغيير كلمة المرور بنجاح.',
        ]);
    }

    /**
     * Personal Account — Revoke a specific non-current Sanctum session token.
     */
    public function revokeAccountSession(Request $request, int $tokenId): JsonResponse
    {
        $admin = $request->user();
        $currentTokenId = $admin->currentAccessToken()?->id;

        if ($currentTokenId !== null && (int) $tokenId === (int) $currentTokenId) {
            return response()->json([
                'message' => 'لا يمكنك إنهاء الجلسة الحالية من هنا. استخدم زر تسجيل الخروج.',
            ], 422);
        }

        $deleted = $admin->tokens()->whereKey($tokenId)->delete();
        if (! $deleted) {
            return response()->json([
                'message' => 'الجلسة غير موجودة.',
            ], 404);
        }

        $this->auditService->record(
            $admin,
            'admin.session_revoke',
            "إنهاء جلسة للمشرف العام (#{$tokenId})",
            $admin,
            ['token_id' => $tokenId]
        );

        return response()->json([
            'data' => ['revoked' => true, 'token_id' => $tokenId],
            'message' => 'تم إنهاء الجلسة بنجاح.',
        ]);
    }

    /**
     * Personal Account — Revoke all other active Sanctum session tokens except the current one.
     */
    public function revokeOtherAccountSessions(Request $request): JsonResponse
    {
        $admin = $request->user();
        $currentTokenId = $admin->currentAccessToken()?->id;

        $query = $admin->tokens();
        if ($currentTokenId !== null) {
            $query->where('id', '!=', $currentTokenId);
        }

        $revokedCount = $query->count();
        $query->delete();

        $this->auditService->record(
            $admin,
            'admin.session_revoke',
            "إنهاء جميع جلسات المشرف العام الأخرى ({$revokedCount})",
            $admin,
            ['revoked_count' => $revokedCount]
        );

        return response()->json([
            'data' => ['revoked_count' => $revokedCount],
            'message' => "تم إنهاء {$revokedCount} جلسة أخرى بنجاح.",
        ]);
    }
}
