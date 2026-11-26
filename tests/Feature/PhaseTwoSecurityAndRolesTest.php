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

        $response = $this->post(route('login'), [
            'email' => 'disabled_main@example.com',
            'password' => 'secret1234',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest('team');
        $this->assertGuest('web');
    }

    public function test_deactivated_team_member_with_existing_session_is_logged_out_without_sql_crash(): void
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

        $response = $this->actingAs($member, 'team')
            ->get(route('inbox.index'));

        $response->assertRedirect(route('team.login'));
        $response->assertSessionHas('error');
        $this->assertGuest('team');
    }

    public function test_per_store_roles_update_inertia_auth_and_permissions_dynamically(): void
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

        // In Store A: acting member is admin
        $resA = $this->actingAs($member, 'team')
            ->withSession(['current_business_id' => $storeA->id])
            ->get(route('team.index', ['role' => 'agent']));

        $resA->assertOk();
        $resA->assertInertia(fn ($page) => $page
            ->where('auth.role', 'admin')
            ->where('auth.can_manage_channels', true)
            ->where('auth.can_manage_team', true)
            ->where('auth.can_view_all_conversations', true)
        );

        $this->actingAs($member, 'team')
            ->withSession(['current_business_id' => $storeA->id])
            ->get(route('channels.index', $storeA->id))
            ->assertOk();

        // Switch to Store B: role dynamically becomes agent
        $this->actingAs($member, 'team')
            ->withSession(['current_business_id' => $storeA->id])
            ->post(route('businesses.switch', $storeB->id))
            ->assertRedirect();

        $resB = $this->actingAs($member, 'team')
            ->withSession(['current_business_id' => $storeB->id])
            ->get(route('inbox.index'));

        $resB->assertOk();
        $resB->assertInertia(fn ($page) => $page
            ->where('auth.role', 'agent')
            ->where('auth.can_manage_channels', false)
            ->where('auth.can_manage_team', false)
            ->where('auth.can_view_all_conversations', false)
        );

        // Forbidden from admin/supervisor actions in Store B
        $this->actingAs($member, 'team')
            ->withSession(['current_business_id' => $storeB->id])
            ->get(route('channels.index', $storeB->id))
            ->assertForbidden();

        $this->actingAs($member, 'team')
            ->withSession(['current_business_id' => $storeB->id])
            ->get(route('team.index'))
            ->assertForbidden();

        $this->actingAs($member, 'team')
            ->withSession(['current_business_id' => $storeB->id])
            ->patchJson(route('inbox.assign', $convB->id), ['assigned_to' => $member->id])
            ->assertForbidden();

        $this->actingAs($member, 'team')
            ->withSession(['current_business_id' => $storeB->id])
            ->postJson(route('inbox.transfer', $convB->id), ['target_business_id' => $storeA->id])
            ->assertForbidden();

        $this->actingAs($member, 'team')
            ->withSession(['current_business_id' => $storeB->id])
            ->getJson(route('inbox.messages', $convB->id))
            ->assertForbidden();
    }

    public function test_team_member_controller_supports_per_store_assignments_and_protects_admins(): void
    {
        $owner = $this->createActiveOwner();
        $storeA = Business::create(['user_id' => $owner->id, 'name' => 'Store A']);
        $storeB = Business::create(['user_id' => $owner->id, 'name' => 'Store B']);

        $this->actingAs($owner, 'web')
            ->post(route('team.store'), [
                'name' => 'Hybrid Member',
                'email' => 'hybrid@example.com',
                'password' => 'secret1234',
                'assignments' => [
                    ['business_id' => $storeA->id, 'role' => 'admin'],
                    ['business_id' => $storeB->id, 'role' => 'agent'],
                ],
            ])
            ->assertRedirect(route('team.index'));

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

        // Team admin cannot toggle or delete another admin
        $this->actingAs($hybrid, 'team')
            ->withSession(['current_business_id' => $storeA->id])
            ->patch(route('team.toggle-status', $otherAdmin->id))
            ->assertForbidden();

        $this->actingAs($hybrid, 'team')
            ->withSession(['current_business_id' => $storeA->id])
            ->delete(route('team.destroy', $otherAdmin->id))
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

        foreach (['businesses.index', 'subscription.index', 'profile.edit'] as $routeName) {
            $response = $this->actingAs($member, 'team')->get(route($routeName));
            $this->assertNotEquals(500, $response->getStatusCode(), "Route {$routeName} crashed for team guard");
            $response->assertRedirect(route('login'));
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

        // Read endpoints succeed in Read-Only Mode
        $this->actingAs($owner, 'web')
            ->withSession(['current_business_id' => $business->id])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('subscription_state.is_read_only', true));

        $this->actingAs($owner, 'web')
            ->withSession(['current_business_id' => $business->id])
            ->get(route('inbox.index'))
            ->assertOk();

        $this->actingAs($owner, 'web')
            ->withSession(['current_business_id' => $business->id])
            ->getJson(route('inbox.messages', $conversation->id))
            ->assertOk();

        $this->actingAs($owner, 'web')
            ->withSession(['current_business_id' => $business->id])
            ->get(route('contacts.index'))
            ->assertOk();

        // JSON write endpoints return 402
        $this->actingAs($owner, 'web')
            ->withSession(['current_business_id' => $business->id])
            ->postJson(route('inbox.send', $conversation->id), ['body' => 'Hello'])
            ->assertStatus(402)
            ->assertJson(['message' => EnsureWritableSubscription::READ_ONLY_MESSAGE]);

        $this->actingAs($owner, 'web')
            ->withSession(['current_business_id' => $business->id])
            ->postJson(route('inbox.ai-suggest', $conversation->id))
            ->assertStatus(402);

        $this->actingAs($owner, 'web')
            ->withSession(['current_business_id' => $business->id])
            ->postJson(route('inbox.summarize', $conversation->id))
            ->assertStatus(402);

        // Inertia/form write endpoints redirect back with Arabic read-only error
        $this->actingAs($owner, 'web')
            ->from(route('team.index'))
            ->withSession(['current_business_id' => $business->id])
            ->post(route('team.store'), [
                'name' => 'New Member',
                'email' => 'blocked_member@example.com',
                'password' => 'secret1234',
                'role' => 'agent',
                'business_ids' => [$business->id],
            ])
            ->assertRedirect(route('team.index'))
            ->assertSessionHas('error', EnsureWritableSubscription::READ_ONLY_MESSAGE);
    }

    public function test_untrusted_x_business_id_header_is_ignored(): void
    {
        $owner1 = $this->createActiveOwner();
        $owner2 = $this->createActiveOwner();
        $store1 = Business::create(['user_id' => $owner1->id, 'name' => 'Owner 1 Store']);
        $store2 = Business::create(['user_id' => $owner2->id, 'name' => 'Owner 2 Store']);

        $response = $this->actingAs($owner1, 'web')
            ->withSession(['current_business_id' => $store1->id])
            ->withHeader('X-Business-Id', (string) $store2->id)
            ->get(route('inbox.index'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page->where('currentBusiness.id', $store1->id));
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

        $this->actingAs($owner, 'web')
            ->withSession(['current_business_id' => $store->id])
            ->get(route('inbox.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('has_ai', true));

        SystemSetting::set('groq_enabled', false, 'groq');

        $this->actingAs($owner, 'web')
            ->withSession(['current_business_id' => $store->id])
            ->get(route('inbox.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('has_ai', false));
    }
}
