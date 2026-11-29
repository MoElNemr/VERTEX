<?php

namespace Tests\Feature\Api;

use App\Models\Business;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ApiAuthAndTenancyTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_api_request_returns_standard_401_envelope(): void
    {
        $this->getJson('/api/v1/dashboard')
            ->assertStatus(401)
            ->assertJson([
                'message' => 'Unauthenticated.',
                'code' => 'UNAUTHENTICATED',
            ]);
    }

    public function test_merchant_can_register_and_bootstrap_with_trial_subscription(): void
    {
        $plan = Plan::create([
            'name' => 'Starter Trial',
            'type' => 'standard',
            'monthly_message_quota' => 500,
            'monthly_ai_quota' => 100,
            'daily_summarize_limit' => 20,
            'price_monthly' => 199,
            'price_yearly' => 1990,
            'is_active' => true,
            'is_trial_default' => true,
        ]);

        $this->getJson('/api/v1/public/plans')
            ->assertOk()
            ->assertJsonPath('data.plans.0.id', $plan->id);

        $res = $this->postJson('/api/v1/auth/register', [
            'name' => 'Merchant Ali',
            'email' => 'ali@example.com',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ]);

        $res->assertCreated()
            ->assertJsonStructure([
                'data' => [
                    'token',
                    'bootstrap' => [
                        'auth' => ['user', 'is_owner', 'role', 'can_manage_channels'],
                        'currentBusiness',
                        'businesses',
                        'subscription_state',
                        'message_quota',
                    ],
                ],
                'message',
            ])
            ->assertJsonPath('data.bootstrap.auth.role', 'owner')
            ->assertJsonPath('data.bootstrap.auth.is_owner', true)
            ->assertJsonPath('data.bootstrap.subscription_state.is_active', true);

        $token = $res->json('data.token');
        $this->withToken($token)
            ->getJson('/api/v1/bootstrap')
            ->assertOk()
            ->assertJsonPath('data.auth.user.email', 'ali@example.com');
    }

    public function test_three_role_auth_and_deactivated_team_member_token_revocation(): void
    {
        $admin = User::factory()->create([
            'email' => 'root@example.com',
            'password' => Hash::make('AdminPass123!'),
            'is_super_admin' => true,
        ]);
        $owner = User::factory()->create([
            'email' => 'owner@example.com',
            'password' => Hash::make('OwnerPass123!'),
            'is_super_admin' => false,
        ]);
        $store = Business::create(['user_id' => $owner->id, 'name' => 'Main Store']);

        $member = TeamMember::create([
            'user_id' => $owner->id,
            'name' => 'Agent Ziad',
            'email' => 'ziad@example.com',
            'password' => Hash::make('TeamPass123!'),
            'role' => 'agent',
            'is_active' => true,
        ]);
        $member->businesses()->attach($store->id, ['role' => 'agent']);

        // Super admin login denied on merchant login, allowed on admin login
        $this->postJson('/api/v1/auth/login', [
            'email' => 'root@example.com',
            'password' => 'AdminPass123!',
        ])->assertStatus(403);

        $this->postJson('/api/v1/auth/admin/login', [
            'email' => 'owner@example.com',
            'password' => 'OwnerPass123!',
        ])->assertStatus(403);

        $adminToken = $this->postJson('/api/v1/auth/admin/login', [
            'email' => 'root@example.com',
            'password' => 'AdminPass123!',
        ])->assertOk()->json('data.token');

        $ownerToken = $this->postJson('/api/v1/auth/login', [
            'email' => 'owner@example.com',
            'password' => 'OwnerPass123!',
        ])->assertOk()->json('data.token');

        $teamToken = $this->postJson('/api/v1/auth/team/login', [
            'email' => 'ziad@example.com',
            'password' => 'TeamPass123!',
        ])->assertOk()->json('data.token');

        // Ability isolation
        $this->withToken($ownerToken)->getJson('/api/v1/admin/overview')->assertStatus(403);
        $this->app['auth']->forgetGuards();
        $this->withToken($adminToken)->getJson('/api/v1/admin/overview')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withToken($teamToken)->getJson('/api/v1/businesses')->assertStatus(403);
        $this->withToken($teamToken)->getJson('/api/v1/subscription')->assertStatus(403);
        $this->withToken($teamToken)->getJson('/api/v1/profile')->assertStatus(403);

        // Disable team member -> active token immediately rejected and deleted
        $member->update(['is_active' => false]);

        $this->app['auth']->forgetGuards();
        $this->withToken($teamToken)
            ->getJson('/api/v1/bootstrap')
            ->assertStatus(403)
            ->assertJsonPath('code', 'ACCOUNT_DISABLED');

        $this->assertDatabaseCount('personal_access_tokens', 2);

        $this->postJson('/api/v1/auth/team/login', [
            'email' => 'ziad@example.com',
            'password' => 'TeamPass123!',
        ])->assertStatus(403)->assertJsonPath('code', 'ACCOUNT_DISABLED');
    }

    public function test_x_business_id_header_isolation_and_per_store_roles(): void
    {
        $owner = User::factory()->create();
        $otherOwner = User::factory()->create();
        $storeA = Business::create(['user_id' => $owner->id, 'name' => 'Store A']);
        $storeB = Business::create(['user_id' => $owner->id, 'name' => 'Store B']);
        $foreignStore = Business::create(['user_id' => $otherOwner->id, 'name' => 'Foreign Store']);

        $member = TeamMember::create([
            'user_id' => $owner->id,
            'name' => 'Multi Role User',
            'email' => 'multi@example.com',
            'password' => Hash::make('Password123!'),
            'role' => 'agent',
            'is_active' => true,
        ]);
        $member->businesses()->attach($storeA->id, ['role' => 'admin']);
        $member->businesses()->attach($storeB->id, ['role' => 'agent']);

        $token = $member->createToken('test', ['role:team'])->plainTextToken;

        $this->withToken($token)
            ->withHeaders(['X-Business-Id' => (string) $storeA->id])
            ->getJson('/api/v1/bootstrap')
            ->assertOk()
            ->assertJsonPath('data.auth.role', 'admin')
            ->assertJsonPath('data.auth.can_manage_channels', true)
            ->assertJsonPath('data.currentBusiness.id', $storeA->id);

        $this->withToken($token)
            ->withHeaders(['X-Business-Id' => (string) $storeB->id])
            ->getJson('/api/v1/bootstrap')
            ->assertOk()
            ->assertJsonPath('data.auth.role', 'agent')
            ->assertJsonPath('data.auth.can_manage_channels', false)
            ->assertJsonPath('data.currentBusiness.id', $storeB->id);

        $this->withToken($token)
            ->withHeaders(['X-Business-Id' => (string) $foreignStore->id])
            ->getJson('/api/v1/dashboard')
            ->assertStatus(403);
    }

    public function test_expired_subscription_enforces_402_read_only_mode_on_api(): void
    {
        $plan = Plan::create([
            'name' => 'Expired Plan',
            'type' => 'standard',
            'price_monthly' => 100,
            'price_yearly' => 1000,
            'is_active' => true,
        ]);

        $owner = User::factory()->create();
        Subscription::create([
            'user_id' => $owner->id,
            'plan_id' => $plan->id,
            'status' => 'expired',
            'starts_at' => now()->subMonth(),
            'ends_at' => now()->subDay(),
        ]);

        $store = Business::create(['user_id' => $owner->id, 'name' => 'Read Only Store']);
        $contact = Contact::create([
            'business_id' => $store->id,
            'name' => 'Customer',
            'platform' => 'whatsapp',
            'platform_sender_id' => '201012345678',
        ]);
        $conv = Conversation::create([
            'business_id' => $store->id,
            'contact_id' => $contact->id,
            'platform' => 'whatsapp',
            'status' => 'open',
            'last_message_at' => now(),
        ]);

        $token = $owner->createToken('test', ['role:owner'])->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/bootstrap')
            ->assertOk()
            ->assertJsonPath('data.subscription_state.is_read_only', true);

        $this->withToken($token)->getJson('/api/v1/dashboard')->assertOk();
        $this->withToken($token)->getJson('/api/v1/inbox')->assertOk();
        $this->withToken($token)->getJson('/api/v1/contacts')->assertOk();

        $this->withToken($token)
            ->postJson("/api/v1/inbox/{$conv->id}/messages", ['body' => 'Blocked reply'])
            ->assertStatus(402)
            ->assertJsonPath('code', 'SUBSCRIPTION_READ_ONLY');
    }
}
