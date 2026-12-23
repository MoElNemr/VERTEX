<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AdminAuditLog;
use App\Models\Business;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\TeamMember;
use App\Models\User;
use App\Models\WhatsappAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SuperAdminPowerTest extends TestCase
{
    use RefreshDatabase;

    private function makeAdmin(): Admin
    {
        return Admin::factory()->create();
    }

    private function makeMerchantWithBusiness(): array
    {
        $owner = User::factory()->create(['wallet_balance' => 500]);
        $business = Business::create(['user_id' => $owner->id, 'name' => 'Alpha Store']);
        $plan = Plan::create([
            'name' => 'Pro',
            'type' => 'premium',
            'max_businesses' => 2,
            'monthly_message_quota' => 1000,
            'monthly_ai_quota' => 500,
            'included_ai_credit_egp' => 50.00,
            'price_monthly' => 300,
            'price_yearly' => 3000,
            'is_active' => true,
        ]);
        $subscription = Subscription::create([
            'user_id' => $owner->id,
            'plan_id' => $plan->id,
            'status' => 'active',
            'messages_limit' => 1000,
            'messages_used' => 120,
            'ai_messages_limit' => 500,
            'ai_messages_used' => 80,
            'starts_at' => now()->subDays(5),
            'ends_at' => now()->addDays(25),
        ]);

        return [$owner, $business, $plan, $subscription];
    }

    public function test_suspending_user_revokes_tokens_blocks_api_and_login_and_writes_audit_log(): void
    {
        $admin = $this->makeAdmin();
        [$owner] = $this->makeMerchantWithBusiness();
        $plainToken = $owner->createToken('mobile', ['role:owner'])->plainTextToken;
        $this->assertSame(1, $owner->tokens()->count());

        Sanctum::actingAs($admin, ['role:super_admin']);
        $this->postJson("/api/v1/admin/users/{$owner->id}/suspend", [
            'is_suspended' => true,
            'reason' => 'مخالفة شروط الاستخدام',
        ])->assertOk()
            ->assertJsonPath('data.revoked_tokens', 1)
            ->assertJsonPath('data.user.is_suspended', true);

        $this->assertSame(0, $owner->fresh()->tokens()->count());
        $this->assertDatabaseHas('admin_audit_logs', [
            'admin_id' => $admin->id,
            'action' => 'user.suspend',
            'target_id' => $owner->id,
        ]);

        // Reset auth guard so Sanctum authenticates the bearer token on next request
        $this->app['auth']->forgetGuards();
        $this->withToken($plainToken)
            ->getJson('/api/v1/bootstrap')
            ->assertUnauthorized();

        // Even a freshly minted token is revoked & blocked by EnsureActiveApiActor
        $freshToken = $owner->createToken('retry', ['role:owner'])->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withToken($freshToken)
            ->getJson('/api/v1/bootstrap')
            ->assertForbidden()
            ->assertJsonPath('code', 'ACCOUNT_SUSPENDED');
        $this->assertSame(0, $owner->fresh()->tokens()->count());

        // Login is also blocked while suspended
        $this->postJson('/api/v1/auth/login', [
            'email' => $owner->email,
            'password' => 'password',
        ])->assertForbidden()
            ->assertJsonPath('code', 'ACCOUNT_SUSPENDED');

        // Unsuspend restores access
        Sanctum::actingAs($admin, ['role:super_admin']);
        $this->postJson("/api/v1/admin/users/{$owner->id}/suspend", [
            'is_suspended' => false,
        ])->assertOk()
            ->assertJsonPath('data.user.is_suspended', false);

        $this->assertDatabaseHas('admin_audit_logs', [
            'admin_id' => $admin->id,
            'action' => 'user.unsuspend',
            'target_id' => $owner->id,
        ]);
    }

    public function test_suspending_business_blocks_tenant_while_super_admin_can_still_access(): void
    {
        $admin = $this->makeAdmin();
        [$owner, $business] = $this->makeMerchantWithBusiness();

        Sanctum::actingAs($admin, ['role:super_admin']);
        $this->postJson("/api/v1/admin/businesses/{$business->id}/suspend", [
            'is_suspended' => true,
            'reason' => 'مراجعة أمنية',
        ])->assertOk()
            ->assertJsonPath('data.business.is_suspended', true);

        $this->assertDatabaseHas('admin_audit_logs', [
            'admin_id' => $admin->id,
            'action' => 'business.suspend',
            'target_id' => $business->id,
        ]);

        // Owner receives 403 BUSINESS_SUSPENDED
        Sanctum::actingAs($owner, ['role:owner']);
        $this->withHeader('X-Business-Id', (string) $business->id)
            ->getJson('/api/v1/dashboard')
            ->assertForbidden()
            ->assertJsonPath('code', 'BUSINESS_SUSPENDED');

        // Super Admin can still impersonate & access
        Sanctum::actingAs($admin, ['role:super_admin']);
        $this->postJson("/api/v1/admin/businesses/{$business->id}/impersonate")
            ->assertOk();
        $this->assertDatabaseHas('admin_audit_logs', [
            'admin_id' => $admin->id,
            'action' => 'business.impersonate',
            'target_id' => $business->id,
        ]);
    }

    public function test_force_logout_revokes_all_tokens_and_logs_audit(): void
    {
        $admin = $this->makeAdmin();
        [$owner] = $this->makeMerchantWithBusiness();
        $owner->createToken('web', ['role:owner']);
        $owner->createToken('android', ['role:owner']);
        $this->assertSame(2, $owner->tokens()->count());

        Sanctum::actingAs($admin, ['role:super_admin']);
        $this->postJson("/api/v1/admin/users/{$owner->id}/force-logout")
            ->assertOk()
            ->assertJsonPath('data.revoked_tokens', 2);

        $this->assertSame(0, $owner->fresh()->tokens()->count());
        $this->assertDatabaseHas('admin_audit_logs', [
            'admin_id' => $admin->id,
            'action' => 'user.force_logout',
            'target_id' => $owner->id,
        ]);
    }

    public function test_manual_subscription_override_and_wallet_adjust_create_audit_logs(): void
    {
        $admin = $this->makeAdmin();
        [$owner, , , $subscription] = $this->makeMerchantWithBusiness();
        $oldEndsAt = $subscription->ends_at->copy();

        Sanctum::actingAs($admin, ['role:super_admin']);
        $this->patchJson("/api/v1/admin/users/{$owner->id}/subscription", [
            'status' => 'frozen',
            'extend_days' => 15,
            'messages_limit' => 2500,
            'ai_messages_limit' => 1200,
            'extra_businesses_limit' => 3,
            'reset_usage' => true,
        ])->assertOk()
            ->assertJsonPath('data.subscription.status', 'frozen')
            ->assertJsonPath('data.subscription.messages_limit', 2500)
            ->assertJsonPath('data.subscription.ai_messages_limit', 1200)
            ->assertJsonPath('data.subscription.extra_businesses_limit', 3)
            ->assertJsonPath('data.subscription.messages_used', 0)
            ->assertJsonPath('data.subscription.ai_messages_used', 0);

        $this->assertTrue($subscription->fresh()->ends_at->greaterThan($oldEndsAt->addDays(14)));
        $this->assertDatabaseHas('admin_audit_logs', [
            'admin_id' => $admin->id,
            'action' => 'subscription.extend',
            'target_id' => $subscription->id,
        ]);

        $this->postJson("/api/v1/admin/users/{$owner->id}/wallet-adjust", [
            'balance_type' => 'wallet',
            'operation' => 'credit',
            'amount' => 125.5,
            'description' => 'تعويض',
        ])->assertOk();

        $this->assertDatabaseHas('admin_audit_logs', [
            'admin_id' => $admin->id,
            'action' => 'wallet.adjust',
            'target_id' => $owner->id,
        ]);
    }

    public function test_failed_jobs_list_retry_and_delete(): void
    {
        $admin = $this->makeAdmin();
        $uuid1 = (string) Str::uuid();
        $uuid2 = (string) Str::uuid();

        foreach ([$uuid1, $uuid2] as $uuid) {
            DB::table('failed_jobs')->insert([
                'uuid' => $uuid,
                'connection' => 'database',
                'queue' => 'default',
                'payload' => json_encode(['displayName' => 'App\\Jobs\\SampleJob']),
                'exception' => "RuntimeException: Boom\n#0 /app/test.php:10",
                'failed_at' => now(),
            ]);
        }

        Sanctum::actingAs($admin, ['role:super_admin']);

        $this->getJson('/api/v1/admin/operations/failed-jobs')
            ->assertOk()
            ->assertJsonPath('data.failedJobs.total', 2)
            ->assertJsonPath('data.failedJobs.data.0.display_name', 'App\\Jobs\\SampleJob');

        $this->postJson("/api/v1/admin/operations/failed-jobs/{$uuid1}/retry")
            ->assertOk()
            ->assertJsonPath('data.retried', true);
        $this->assertDatabaseHas('admin_audit_logs', [
            'admin_id' => $admin->id,
            'action' => 'job.retry',
        ]);

        $this->deleteJson("/api/v1/admin/operations/failed-jobs/{$uuid2}")
            ->assertOk()
            ->assertJsonPath('data.deleted', true);
        $this->assertDatabaseMissing('failed_jobs', ['uuid' => $uuid2]);
        $this->assertDatabaseHas('admin_audit_logs', [
            'admin_id' => $admin->id,
            'action' => 'job.delete',
        ]);
    }

    public function test_whatsapp_disconnect_calls_node_delete_updates_db_and_logs_audit(): void
    {
        $admin = $this->makeAdmin();
        [, $business] = $this->makeMerchantWithBusiness();
        WhatsappAccount::create([
            'business_id' => $business->id,
            'session_id' => 'store_alpha_1',
            'phone_number' => '201000000001',
            'status' => 'connected',
        ]);

        Http::fake([
            '*/api/sessions' => Http::response([
                'sessions' => [
                    'store_alpha_1' => ['sessionId' => 'store_alpha_1', 'status' => 'connected', 'phoneNumber' => '201000000001'],
                ],
            ], 200),
            '*/api/sessions/store_alpha_1' => Http::response(['status' => 'deleted'], 200),
        ]);

        Sanctum::actingAs($admin, ['role:super_admin']);
        $this->getJson('/api/v1/admin/operations/whatsapp')
            ->assertOk()
            ->assertJsonPath('data.sessions.0.session_id', 'store_alpha_1')
            ->assertJsonPath('data.sessions.0.business_name', 'Alpha Store');

        $this->deleteJson('/api/v1/admin/whatsapp/store_alpha_1')
            ->assertOk()
            ->assertJsonPath('data.node_deleted', true)
            ->assertJsonPath('data.db_updated', true);

        Http::assertSent(fn ($request): bool => $request->method() === 'DELETE' && str_ends_with($request->url(), '/api/sessions/store_alpha_1'));

        $this->assertSame('disconnected', WhatsappAccount::withoutGlobalScopes()->where('session_id', 'store_alpha_1')->value('status'));
        $this->assertDatabaseHas('admin_audit_logs', [
            'admin_id' => $admin->id,
            'action' => 'whatsapp.disconnect',
        ]);
    }

    public function test_maintenance_mode_blocks_normal_users_with_503_but_allows_super_admin_and_announcement_bootstrap(): void
    {
        $admin = $this->makeAdmin();
        [$owner] = $this->makeMerchantWithBusiness();

        Sanctum::actingAs($admin, ['role:super_admin']);
        $this->postJson('/api/v1/admin/system/maintenance', [
            'enabled' => true,
            'message' => 'تحديثات جارية الآن',
        ])->assertOk();

        $this->postJson('/api/v1/admin/system/announcement', [
            'enabled' => true,
            'text' => 'إعلان هام للجميع',
            'type' => 'warning',
        ])->assertOk();

        $this->assertDatabaseHas('admin_audit_logs', ['admin_id' => $admin->id, 'action' => 'system.maintenance']);
        $this->assertDatabaseHas('admin_audit_logs', ['admin_id' => $admin->id, 'action' => 'system.announcement']);

        // Super Admin remains unblocked and sees announcement in bootstrap
        $this->getJson('/api/v1/bootstrap')
            ->assertOk()
            ->assertJsonPath('data.announcement.enabled', true)
            ->assertJsonPath('data.announcement.text', 'إعلان هام للجميع')
            ->assertJsonPath('data.announcement.type', 'warning');

        $this->getJson('/api/v1/admin/dashboard')->assertOk();

        // Normal user gets 503 MAINTENANCE_MODE
        Sanctum::actingAs($owner, ['role:owner']);
        $this->getJson('/api/v1/dashboard')
            ->assertStatus(503)
            ->assertJsonPath('code', 'MAINTENANCE_MODE')
            ->assertJsonPath('message', 'تحديثات جارية الآن');

        // Public plans also blocked during maintenance
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/public/plans')
            ->assertStatus(503)
            ->assertJsonPath('code', 'MAINTENANCE_MODE');

        // Admin login always stays reachable during maintenance
        $this->postJson('/api/v1/auth/admin/login', [
            'email' => $admin->email,
            'password' => 'password',
        ])->assertOk();
    }

    public function test_modular_admin_read_endpoints_and_authorization(): void
    {
        $admin = $this->makeAdmin();
        [$owner, $business] = $this->makeMerchantWithBusiness();
        TeamMember::create([
            'user_id' => $owner->id,
            'name' => 'Support Agent',
            'email' => 'agent.sa@example.com',
            'password' => 'password123',
            'role' => 'agent',
            'is_active' => true,
        ])->businesses()->attach($business->id, ['role' => 'agent']);

        Http::fake(['*/api/sessions' => Http::response(['sessions' => []], 200)]);

        Sanctum::actingAs($owner, ['role:owner']);
        $this->getJson('/api/v1/admin/dashboard')->assertForbidden();
        $this->getJson('/api/v1/admin/users')->assertForbidden();
        $this->getJson('/api/v1/admin/audit-logs')->assertForbidden();

        Sanctum::actingAs($admin, ['role:super_admin']);
        $this->getJson('/api/v1/admin/dashboard')->assertOk()->assertJsonStructure(['data' => ['kpis', 'channels', 'health', 'recent_businesses', 'recent_audit_logs']]);
        $this->getJson('/api/v1/admin/users')->assertOk()->assertJsonStructure(['data' => ['users', 'plans']]);
        $this->getJson('/api/v1/admin/businesses')->assertOk()->assertJsonStructure(['data' => ['businesses', 'allUsersSimple']]);
        $this->getJson("/api/v1/admin/businesses/{$business->id}/team")->assertOk()->assertJsonCount(1, 'data.members');
        $this->getJson('/api/v1/admin/finance')->assertOk()->assertJsonStructure(['data' => ['plans', 'addonPacks', 'paymentTransactions', 'topupRequests']]);
        $this->getJson('/api/v1/admin/integrations')->assertOk()->assertJsonStructure(['data' => ['appSettings', 'aiPricing']]);
        $this->getJson('/api/v1/admin/system/settings')->assertOk()->assertJsonStructure(['data' => ['announcement', 'maintenance', 'allUsersSimple']]);

        $this->assertGreaterThanOrEqual(0, AdminAuditLog::count());
        $this->getJson('/api/v1/admin/audit-logs')->assertOk()->assertJsonStructure(['data' => ['auditLogs', 'actions', 'admins']]);
    }

    public function test_super_admin_excluded_from_users_list_and_dashboard_kpis(): void
    {
        $admin = $this->makeAdmin();
        [$owner, , $plan] = $this->makeMerchantWithBusiness();

        // Remove factory default trial subscription on $owner so MRR reflects only the $plan (300 EGP)
        $owner->subscriptions()->where('plan_id', '!=', $plan->id)->delete();

        Http::fake(['*/api/sessions' => Http::response(['sessions' => []], 200)]);
        Sanctum::actingAs($admin, ['role:super_admin']);

        $usersRes = $this->getJson('/api/v1/admin/users')->assertOk();
        $userEmails = collect($usersRes->json('data.users.data'))->pluck('email')->all();
        $this->assertContains($owner->email, $userEmails);
        $this->assertNotContains($admin->email, $userEmails);

        $dashboard = $this->getJson('/api/v1/admin/dashboard')->assertOk();
        $this->assertSame(1, $dashboard->json('data.kpis.total_users'));
        $this->assertEquals(300.0, (float) $dashboard->json('data.kpis.mrr_egp'));
        $this->assertEquals(3600.0, (float) $dashboard->json('data.kpis.arr_egp'));
        $this->assertEquals(500.0, (float) $dashboard->json('data.kpis.total_wallet_balance_egp'));
        $dashboard->assertJsonStructure([
            'data' => [
                'kpis' => ['arr_egp', 'orders_revenue_egp', 'total_wallet_balance_egp', 'total_free_ai_balance_egp', 'ai_margin_pct', 'subscriptions_active'],
                'plans_breakdown',
                'trends' => ['dates', 'labels', 'messages', 'users', 'revenue_egp', 'ai_revenue_egp'],
                'recent_users',
                'recent_transactions',
                'pending_topups',
                'checked_at',
            ],
        ]);
        $this->assertCount(14, $dashboard->json('data.trends.labels'));
    }

    public function test_super_admin_personal_account_profile_password_and_sessions(): void
    {
        $admin = $this->makeAdmin();
        $otherToken = $admin->createToken('old-laptop', ['role:super_admin']);
        $currentToken = $admin->createToken('current-browser', ['role:super_admin']);

        $this->withToken($currentToken->plainTextToken)
            ->getJson('/api/v1/admin/account')
            ->assertOk()
            ->assertJsonPath('data.user.email', $admin->email)
            ->assertJsonCount(2, 'data.tokens');

        // Update profile
        $this->withToken($currentToken->plainTextToken)
            ->patchJson('/api/v1/admin/account/profile', [
                'name' => 'Root Owner Updated',
                'email' => 'root.updated@vertex.app',
            ])
            ->assertOk()
            ->assertJsonPath('data.user.name', 'Root Owner Updated')
            ->assertJsonPath('data.user.email', 'root.updated@vertex.app');

        $this->assertDatabaseHas('admin_audit_logs', [
            'admin_id' => $admin->id,
            'action' => 'admin.profile_update',
        ]);

        // Wrong current password returns 422
        $this->withToken($currentToken->plainTextToken)
            ->putJson('/api/v1/admin/account/password', [
                'current_password' => 'wrong-password',
                'password' => 'NewSecret123!',
                'password_confirmation' => 'NewSecret123!',
            ])
            ->assertUnprocessable();

        // Valid password update
        $this->withToken($currentToken->plainTextToken)
            ->putJson('/api/v1/admin/account/password', [
                'current_password' => 'password',
                'password' => 'NewSecret123!',
                'password_confirmation' => 'NewSecret123!',
            ])
            ->assertOk();

        $this->assertDatabaseHas('admin_audit_logs', [
            'admin_id' => $admin->id,
            'action' => 'admin.password_update',
        ]);

        // Cannot revoke current token
        $this->withToken($currentToken->plainTextToken)
            ->deleteJson("/api/v1/admin/account/sessions/{$currentToken->accessToken->id}")
            ->assertUnprocessable();

        // Revoke other token
        $this->withToken($currentToken->plainTextToken)
            ->deleteJson("/api/v1/admin/account/sessions/{$otherToken->accessToken->id}")
            ->assertOk()
            ->assertJsonPath('data.revoked', true);

        // Revoke others when multiple exist
        $admin->createToken('extra-1', ['role:super_admin']);
        $admin->createToken('extra-2', ['role:super_admin']);
        $this->withToken($currentToken->plainTextToken)
            ->postJson('/api/v1/admin/account/sessions/revoke-others')
            ->assertOk()
            ->assertJsonPath('data.revoked_count', 2);

        $this->assertSame(1, $admin->fresh()->tokens()->count());
        $this->assertDatabaseHas('admin_audit_logs', [
            'admin_id' => $admin->id,
            'action' => 'admin.session_revoke',
        ]);
    }

    public function test_super_admin_is_permanently_isolated_in_admins_table_without_id_collision(): void
    {
        $admin = Admin::factory()->create([
            'email' => 'isolated-admin@vertex.app',
            'password' => 'SuperSecret123!',
        ]);
        $merchant = User::factory()->create([
            'email' => 'merchant-one@vertex.app',
            'password' => 'MerchantPass123!',
        ]);

        $this->assertFalse(Schema::hasColumn('users', 'is_super_admin'));
        $this->assertDatabaseHas('admins', ['id' => $admin->id, 'email' => 'isolated-admin@vertex.app']);
        $this->assertDatabaseMissing('users', ['email' => 'isolated-admin@vertex.app']);

        // Admin login authenticates from admins table and records last_login_at
        $this->postJson('/api/v1/auth/admin/login', [
            'email' => 'isolated-admin@vertex.app',
            'password' => 'SuperSecret123!',
        ])->assertOk()
            ->assertJsonPath('data.bootstrap.auth.is_super_admin', true)
            ->assertJsonPath('data.bootstrap.auth.role', 'super_admin');

        $this->assertNotNull($admin->fresh()->last_login_at);

        // Normal merchant rejected on admin login with 403
        $this->postJson('/api/v1/auth/admin/login', [
            'email' => 'merchant-one@vertex.app',
            'password' => 'MerchantPass123!',
        ])->assertForbidden();

        // Admin rejected on merchant login with 403
        $this->postJson('/api/v1/auth/login', [
            'email' => 'isolated-admin@vertex.app',
            'password' => 'SuperSecret123!',
        ])->assertForbidden();

        Sanctum::actingAs($admin, ['role:super_admin']);

        // Admin #1 does NOT collide with User #1 and never appears in users/allUsersSimple lists
        $usersResponse = $this->getJson('/api/v1/admin/users')->assertOk();
        $userEmails = collect($usersResponse->json('data.users.data'))->pluck('email')->all();
        $this->assertContains('merchant-one@vertex.app', $userEmails);
        $this->assertNotContains('isolated-admin@vertex.app', $userEmails);

        $businessesResponse = $this->getJson('/api/v1/admin/businesses')->assertOk();
        $simpleEmails = collect($businessesResponse->json('data.allUsersSimple'))->pluck('email')->all();
        $this->assertNotContains('isolated-admin@vertex.app', $simpleEmails);

        // Even when $admin->id === $merchant->id, Admin CAN suspend and delete Merchant
        $this->assertSame($admin->id, $merchant->id);
        $this->postJson("/api/v1/admin/users/{$merchant->id}/suspend", [
            'is_suspended' => true,
            'reason' => 'Policy test',
        ])->assertOk();
        $this->assertTrue((bool) $merchant->fresh()->is_suspended);

        $this->deleteJson("/api/v1/admin/users/{$merchant->id}")->assertOk();
        $this->assertDatabaseMissing('users', ['id' => $merchant->id]);
        $this->assertDatabaseHas('admins', ['id' => $admin->id]);
    }
}
