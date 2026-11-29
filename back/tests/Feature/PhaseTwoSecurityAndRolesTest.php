<?php

namespace Tests\Feature;

use App\Events\ConversationUpdated;
use App\Events\MessageSent;
use App\Http\Middleware\EnsureWritableSubscription;
use App\Models\Business;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SystemSetting;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PhaseTwoSecurityAndRolesTest extends TestCase
{
    use RefreshDatabase;

    protected function createActiveOwner(): User
    {
        $plan = Plan::create([
            'name' => 'Starter',
            'type' => 'standard',
            'price_monthly' => 100,
            'price_yearly' => 1000,
            'max_businesses' => 5,
            'is_active' => true,
        ]);

        $owner = User::factory()->create();
        Subscription::create([
            'user_id' => $owner->id,
            'plan_id' => $plan->id,
            'status' => 'active',
            'starts_at' => now(),
            'ends_at' => now()->addMonth(),
        ]);

        return $owner;
    }

    public function test_deactivated_team_member_cannot_login_via_main_login_route(): void
    {
        $owner = $this->createActiveOwner();
        $store = Business::create(['user_id' => $owner->id, 'name' => 'Store A']);

        $member = TeamMember::create([
            'user_id' => $owner->id,
            'name' => 'Disabled Agent',
            'email' => 'disabled_main@example.com',
            'password' => Hash::make('secret1234'),
            'role' => 'agent',
            'is_active' => false,
        ]);
        $member->businesses()->attach($store->id, ['role' => 'agent']);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'disabled_main@example.com',
            'password' => 'secret1234',
        ]);

        $response->assertStatus(403)
            ->assertJsonPath('code', 'ACCOUNT_DISABLED');
        $this->assertCount(0, $member->fresh()->tokens);

        $teamRes = $this->postJson('/api/v1/auth/team/login', [
            'email' => 'disabled_main@example.com',
            'password' => 'secret1234',
        ]);
        $teamRes->assertStatus(403)
            ->assertJsonStructure(['message']);
    }

    public function test_deactivated_team_member_with_existing_token_is_blocked_without_sql_crash(): void
    {
        $owner = $this->createActiveOwner();
        $store = Business::create(['user_id' => $owner->id, 'name' => 'Store A']);

        $member = TeamMember::create([
            'user_id' => $owner->id,
            'name' => 'Revoked Agent',
            'email' => 'revoked@example.com',
            'password' => Hash::make('secret1234'),
            'role' => 'agent',
            'is_active' => false,
        ]);
        $member->businesses()->attach($store->id, ['role' => 'agent']);

        $token = $member->createToken('test-team', ['role:team'])->plainTextToken;

        $response = $this->withToken($token)
            ->getJson('/api/v1/inbox');

        $response->assertStatus(403)
            ->assertJsonPath('code', 'ACCOUNT_DISABLED');
        $this->assertCount(0, $member->fresh()->tokens);
    }

    public function test_per_store_roles_update_bootstrap_auth_and_permissions_dynamically(): void
    {
        $owner = $this->createActiveOwner();
        $storeA = Business::create(['user_id' => $owner->id, 'name' => 'Store A']);
        $storeB = Business::create(['user_id' => $owner->id, 'name' => 'Store B']);

        $member = TeamMember::create([
            'user_id' => $owner->id,
            'name' => 'Multi Role User',
            'email' => 'multirole@example.com',
            'password' => Hash::make('secret1234'),
            'role' => 'agent',
            'is_active' => true,
        ]);

        $member->businesses()->sync([
            $storeA->id => ['role' => 'admin'],
            $storeB->id => ['role' => 'agent'],
        ]);

        $contactB = Contact::create([
            'business_id' => $storeB->id,
            'platform' => 'whatsapp',
            'platform_sender_id' => '201099999999',
            'name' => 'Store B Customer',
        ]);
        $convB = Conversation::create([
            'business_id' => $storeB->id,
            'contact_id' => $contactB->id,
            'platform' => 'whatsapp',
            'status' => 'open',
            'assigned_to' => null,
        ]);

        Sanctum::actingAs($member, ['role:team']);

        // In Store A: acting member is admin
        $resA = $this->withHeaders(['X-Business-Id' => $storeA->id])
            ->getJson('/api/v1/bootstrap');

        $resA->assertOk()
            ->assertJsonPath('data.auth.role', 'admin')
            ->assertJsonPath('data.auth.can_manage_channels', true)
            ->assertJsonPath('data.auth.can_manage_team', true)
            ->assertJsonPath('data.auth.can_view_all_conversations', true);

        $this->withHeaders(['X-Business-Id' => $storeA->id])
            ->getJson("/api/v1/businesses/{$storeA->id}/channels")
            ->assertOk();

        // Switch to Store B: role dynamically becomes agent
        $switchRes = $this->withHeaders(['X-Business-Id' => $storeA->id])
            ->postJson("/api/v1/businesses/{$storeB->id}/switch");

        $switchRes->assertOk()
            ->assertJsonPath('data.bootstrap.auth.role', 'agent')
            ->assertJsonPath('data.bootstrap.auth.can_manage_channels', false)
            ->assertJsonPath('data.bootstrap.auth.can_manage_team', false)
            ->assertJsonPath('data.bootstrap.auth.can_view_all_conversations', false);

        // Forbidden from admin/supervisor actions in Store B
        $this->withHeaders(['X-Business-Id' => $storeB->id])
            ->getJson("/api/v1/businesses/{$storeB->id}/channels")
            ->assertForbidden();

        $this->withHeaders(['X-Business-Id' => $storeB->id])
            ->getJson('/api/v1/team')
            ->assertForbidden();

        $this->withHeaders(['X-Business-Id' => $storeB->id])
            ->patchJson("/api/v1/inbox/{$convB->id}/assign", ['assigned_to' => $member->id])
            ->assertForbidden();

        $this->withHeaders(['X-Business-Id' => $storeB->id])
            ->postJson("/api/v1/inbox/{$convB->id}/transfer", ['target_business_id' => $storeA->id])
            ->assertForbidden();

        $this->withHeaders(['X-Business-Id' => $storeB->id])
            ->getJson("/api/v1/inbox/{$convB->id}/messages")
            ->assertForbidden();
    }

    public function test_team_member_controller_supports_per_store_assignments_and_protects_admins(): void
    {
        $owner = $this->createActiveOwner();
        $storeA = Business::create(['user_id' => $owner->id, 'name' => 'Store A']);
        $storeB = Business::create(['user_id' => $owner->id, 'name' => 'Store B']);

        Sanctum::actingAs($owner, ['role:owner']);

        $this->postJson('/api/v1/team', [
            'name' => 'Hybrid Member',
            'email' => 'hybrid@example.com',
            'password' => 'secret1234',
            'assignments' => [
                ['business_id' => $storeA->id, 'role' => 'admin'],
                ['business_id' => $storeB->id, 'role' => 'agent'],
            ],
        ])->assertCreated();

        $hybrid = TeamMember::where('email', 'hybrid@example.com')->firstOrFail();
        $this->assertSame('admin', $hybrid->roleForBusiness($storeA->id));
        $this->assertSame('agent', $hybrid->roleForBusiness($storeB->id));
        $this->assertTrue($hybrid->hasBusinessRole($storeA->id, ['admin']));
        $this->assertFalse($hybrid->hasBusinessRole($storeB->id, ['admin']));

        $otherAdmin = TeamMember::create([
            'user_id' => $owner->id,
            'name' => 'Other Admin',
            'email' => 'otheradmin@example.com',
            'password' => Hash::make('secret1234'),
            'role' => 'admin',
            'is_active' => true,
        ]);
        $otherAdmin->businesses()->attach($storeA->id, ['role' => 'admin']);

        Sanctum::actingAs($hybrid, ['role:team']);

        // Team admin cannot toggle or delete another admin
        $this->withHeaders(['X-Business-Id' => $storeA->id])
            ->patchJson("/api/v1/team/{$otherAdmin->id}/toggle-status")
            ->assertForbidden();

        $this->withHeaders(['X-Business-Id' => $storeA->id])
            ->deleteJson("/api/v1/team/{$otherAdmin->id}")
            ->assertForbidden();
    }

    public function test_team_member_does_not_trigger_500_on_owner_only_routes(): void
    {
        $owner = $this->createActiveOwner();
        $store = Business::create(['user_id' => $owner->id, 'name' => 'Store A']);

        $member = TeamMember::create([
            'user_id' => $owner->id,
            'name' => 'Agent One',
            'email' => 'agent_owner_routes@example.com',
            'password' => Hash::make('secret1234'),
            'role' => 'agent',
            'is_active' => true,
        ]);
        $member->businesses()->attach($store->id, ['role' => 'agent']);

        Sanctum::actingAs($member, ['role:team']);

        foreach (['/api/v1/businesses', '/api/v1/subscription', '/api/v1/profile'] as $uri) {
            $response = $this->getJson($uri);
            $this->assertNotEquals(500, $response->getStatusCode(), "URI {$uri} crashed for team guard");
            $response->assertForbidden();
        }
    }

    public function test_expired_owner_can_read_inbox_and_dashboard_but_cannot_write(): void
    {
        $owner = User::factory()->unpaid()->create();
        $business = Business::create(['user_id' => $owner->id, 'name' => 'Expired Store']);
        $contact = Contact::create([
            'business_id' => $business->id,
            'platform' => 'telegram',
            'platform_sender_id' => '555111',
            'name' => 'Customer',
        ]);
        $conversation = Conversation::create([
            'business_id' => $business->id,
            'contact_id' => $contact->id,
            'platform' => 'telegram',
            'status' => 'open',
        ]);

        Sanctum::actingAs($owner, ['role:owner']);

        // Read endpoints succeed in Read-Only Mode
        $this->withHeaders(['X-Business-Id' => $business->id])
            ->getJson('/api/v1/bootstrap')
            ->assertOk()
            ->assertJsonPath('data.subscription_state.is_read_only', true);

        $this->withHeaders(['X-Business-Id' => $business->id])
            ->getJson('/api/v1/dashboard')
            ->assertOk();

        $this->withHeaders(['X-Business-Id' => $business->id])
            ->getJson('/api/v1/inbox')
            ->assertOk();

        $this->withHeaders(['X-Business-Id' => $business->id])
            ->getJson("/api/v1/inbox/{$conversation->id}/messages")
            ->assertOk();

        $this->withHeaders(['X-Business-Id' => $business->id])
            ->getJson('/api/v1/contacts')
            ->assertOk();

        // API write endpoints return 402 with Arabic read-only message
        $this->withHeaders(['X-Business-Id' => $business->id])
            ->postJson("/api/v1/inbox/{$conversation->id}/messages", ['body' => 'Hello'])
            ->assertStatus(402)
            ->assertJsonPath('message', EnsureWritableSubscription::READ_ONLY_MESSAGE);

        $this->withHeaders(['X-Business-Id' => $business->id])
            ->postJson("/api/v1/inbox/{$conversation->id}/ai-suggest")
            ->assertStatus(402);

        $this->withHeaders(['X-Business-Id' => $business->id])
            ->postJson("/api/v1/inbox/{$conversation->id}/summarize")
            ->assertStatus(402);

        $this->withHeaders(['X-Business-Id' => $business->id])
            ->postJson('/api/v1/team', [
                'name' => 'New Member',
                'email' => 'blocked_member@example.com',
                'password' => 'secret1234',
                'assignments' => [['business_id' => $business->id, 'role' => 'agent']],
            ])
            ->assertStatus(402)
            ->assertJsonPath('message', EnsureWritableSubscription::READ_ONLY_MESSAGE);
    }

    public function test_untrusted_x_business_id_header_is_rejected(): void
    {
        $owner1 = $this->createActiveOwner();
        $owner2 = $this->createActiveOwner();
        Business::create(['user_id' => $owner1->id, 'name' => 'Owner 1 Store']);
        $store2 = Business::create(['user_id' => $owner2->id, 'name' => 'Owner 2 Store']);

        Sanctum::actingAs($owner1, ['role:owner']);

        $response = $this->withHeader('X-Business-Id', (string) $store2->id)
            ->getJson('/api/v1/inbox');

        $response->assertStatus(403);
    }

    public function test_broadcast_channels_and_agent_isolation_events(): void
    {
        $owner = $this->createActiveOwner();
        $store = Business::create(['user_id' => $owner->id, 'name' => 'Broadcast Store']);

        $admin = TeamMember::create([
            'user_id' => $owner->id,
            'name' => 'Store Admin',
            'email' => 'bcast_admin@example.com',
            'password' => Hash::make('secret1234'),
            'role' => 'admin',
            'is_active' => true,
        ]);
        $admin->businesses()->attach($store->id, ['role' => 'admin']);

        $agent = TeamMember::create([
            'user_id' => $owner->id,
            'name' => 'Store Agent',
            'email' => 'bcast_agent@example.com',
            'password' => Hash::make('secret1234'),
            'role' => 'agent',
            'is_active' => true,
        ]);
        $agent->businesses()->attach($store->id, ['role' => 'agent']);

        $contact = Contact::create([
            'business_id' => $store->id,
            'platform' => 'whatsapp',
            'platform_sender_id' => '20111222333',
            'name' => 'Client',
        ]);
        $conversation = Conversation::create([
            'business_id' => $store->id,
            'contact_id' => $contact->id,
            'platform' => 'whatsapp',
            'status' => 'open',
            'assigned_to' => $agent->id,
        ]);
        $message = $conversation->messages()->create([
            'sender_type' => 'contact',
            'body' => 'Hi',
            'type' => 'text',
            'status' => 'delivered',
        ]);

        $sentChannels = collect((new MessageSent($conversation, $message))->broadcastOn())->pluck('name')->all();
        $this->assertSame([
            'private-business.'.$store->id,
            'private-business.'.$store->id.'.agent.'.$agent->id,
        ], $sentChannels);

        $updatedChannels = collect((new ConversationUpdated($conversation))->broadcastOn())->pluck('name')->all();
        $this->assertSame([
            'private-business.'.$store->id,
            'private-business.'.$store->id.'.agent.'.$agent->id,
        ], $updatedChannels);

        $channelCallbacks = Broadcast::getChannels();
        $businessCallback = $channelCallbacks->get('business.{businessId}');
        $agentCallback = $channelCallbacks->get('business.{businessId}.agent.{agentId}');

        $this->assertTrue($businessCallback($owner, $store->id));
        $this->assertTrue($businessCallback($admin, $store->id));
        $this->assertFalse($businessCallback($agent, $store->id));

        $this->assertTrue($agentCallback($agent, $store->id, $agent->id));
        $this->assertFalse($agentCallback($agent, $store->id, $admin->id));
    }

    public function test_shared_has_ai_uses_centralized_groq_system_settings(): void
    {
        $owner = $this->createActiveOwner();
        $store = Business::create(['user_id' => $owner->id, 'name' => 'AI Store']);

        SystemSetting::set('groq_enabled', true, 'groq');
        SystemSetting::set('groq_api_key', 'gsk_central_test_key', 'groq');

        Sanctum::actingAs($owner, ['role:owner']);

        $this->withHeaders(['X-Business-Id' => $store->id])
            ->getJson('/api/v1/bootstrap')
            ->assertOk()
            ->assertJsonPath('data.has_ai', true);

        SystemSetting::set('groq_enabled', false, 'groq');

        $this->withHeaders(['X-Business-Id' => $store->id])
            ->getJson('/api/v1/bootstrap')
            ->assertOk()
            ->assertJsonPath('data.has_ai', false);
    }
}
