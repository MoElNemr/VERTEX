<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TeamManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_view_team_management_endpoint(): void
    {
        $owner = User::factory()->create();
        $business = Business::create(['user_id' => $owner->id, 'name' => 'Store A']);

        Sanctum::actingAs($owner, ['role:owner']);

        $response = $this->withHeaders(['X-Business-Id' => $business->id])
            ->getJson('/api/v1/team');

        $response->assertOk()
            ->assertJsonStructure(['data' => ['members', 'businesses', 'stats']]);
    }

    public function test_owner_can_create_team_member_with_store_scoping(): void
    {
        $owner = User::factory()->create();
        $business = Business::create(['user_id' => $owner->id, 'name' => 'Store A']);

        Sanctum::actingAs($owner, ['role:owner']);

        $response = $this->postJson('/api/v1/team', [
            'name' => 'Ali Agent',
            'email' => 'ali@example.com',
            'password' => 'secret1234',
            'assignments' => [
                ['business_id' => $business->id, 'role' => 'agent'],
            ],
        ]);

        $response->assertCreated();
        $this->assertDatabaseHas('team_members', [
            'email' => 'ali@example.com',
            'role' => 'agent',
            'user_id' => $owner->id,
            'is_active' => true,
        ]);

        $member = TeamMember::where('email', 'ali@example.com')->first();
        $this->assertTrue($member->businesses->contains($business));
    }

    public function test_tenant_isolation_prevents_linking_other_owners_stores(): void
    {
        $owner1 = User::factory()->create();
        $owner2 = User::factory()->create();
        $businessOfOwner2 = Business::create(['user_id' => $owner2->id, 'name' => 'Foreign Store']);

        Sanctum::actingAs($owner1, ['role:owner']);

        $response = $this->postJson('/api/v1/team', [
            'name' => 'Hacker Agent',
            'email' => 'hacker@example.com',
            'password' => 'secret1234',
            'assignments' => [
                ['business_id' => $businessOfOwner2->id, 'role' => 'agent'],
            ],
        ]);

        $response->assertForbidden();
        $this->assertDatabaseMissing('team_members', ['email' => 'hacker@example.com']);
    }

    public function test_team_member_can_login_via_team_portal(): void
    {
        $owner = User::factory()->create();
        $business = Business::create(['user_id' => $owner->id, 'name' => 'Store A']);

        $member = TeamMember::create([
            'user_id' => $owner->id,
            'name' => 'Sara Admin',
            'email' => 'sara@example.com',
            'password' => Hash::make('password123'),
            'role' => 'admin',
            'is_active' => true,
        ]);
        $member->businesses()->attach($business->id, ['role' => 'admin']);

        $response = $this->postJson('/api/v1/auth/team/login', [
            'email' => 'sara@example.com',
            'password' => 'password123',
        ]);

        $response->assertOk()
            ->assertJsonStructure(['data' => ['token', 'bootstrap']])
            ->assertJsonPath('data.bootstrap.auth.user.email', 'sara@example.com');
    }

    public function test_inactive_member_cannot_login(): void
    {
        $owner = User::factory()->create();
        $member = TeamMember::create([
            'user_id' => $owner->id,
            'name' => 'Disabled Member',
            'email' => 'disabled@example.com',
            'password' => Hash::make('password123'),
            'role' => 'agent',
            'is_active' => false,
        ]);

        $response = $this->postJson('/api/v1/auth/team/login', [
            'email' => 'disabled@example.com',
            'password' => 'password123',
        ]);

        $response->assertStatus(403)
            ->assertJsonStructure(['message']);
        $this->assertCount(0, $member->fresh()->tokens);
    }

    public function test_agent_is_isolated_to_assigned_stores_only(): void
    {
        $owner = User::factory()->create();
        $store1 = Business::create(['user_id' => $owner->id, 'name' => 'Store 1']);
        $store2 = Business::create(['user_id' => $owner->id, 'name' => 'Store 2']);

        $agent = TeamMember::create([
            'user_id' => $owner->id,
            'name' => 'Agent Isolated',
            'email' => 'isolated@example.com',
            'password' => Hash::make('password123'),
            'role' => 'agent',
            'is_active' => true,
        ]);
        $agent->businesses()->attach($store1->id);

        Sanctum::actingAs($agent, ['role:team']);

        $response = $this->postJson("/api/v1/businesses/{$store2->id}/switch");

        $response->assertForbidden();
    }

    public function test_agent_sees_only_assigned_conversations_in_inbox(): void
    {
        $owner = User::factory()->create();
        $store = Business::create(['user_id' => $owner->id, 'name' => 'Store 1']);

        $agent1 = TeamMember::create([
            'user_id' => $owner->id,
            'name' => 'Agent 1',
            'email' => 'agent1@example.com',
            'password' => Hash::make('password123'),
            'role' => 'agent',
            'is_active' => true,
        ]);
        $agent1->businesses()->attach($store->id);

        $contact = Contact::create([
            'business_id' => $store->id,
            'platform' => 'whatsapp',
            'platform_sender_id' => '12345',
            'name' => 'Customer',
        ]);

        $convAssigned = Conversation::create([
            'business_id' => $store->id,
            'contact_id' => $contact->id,
            'platform' => 'whatsapp',
            'status' => 'open',
            'assigned_to' => $agent1->id,
        ]);

        $contact2 = Contact::create([
            'business_id' => $store->id,
            'platform' => 'telegram',
            'platform_sender_id' => '67890',
            'name' => 'Customer 2',
        ]);

        $agent2 = TeamMember::create([
            'user_id' => $owner->id,
            'name' => 'Agent 2',
            'email' => 'agent2@example.com',
            'password' => Hash::make('password123'),
            'role' => 'agent',
            'is_active' => true,
        ]);
        $agent2->businesses()->attach($store->id);

        $convOther = Conversation::create([
            'business_id' => $store->id,
            'contact_id' => $contact2->id,
            'platform' => 'telegram',
            'status' => 'open',
            'assigned_to' => $agent2->id,
        ]);

        Sanctum::actingAs($agent1, ['role:team']);

        $this->withHeaders(['X-Business-Id' => $store->id])
            ->getJson("/api/v1/inbox/{$convAssigned->id}/messages")
            ->assertOk();

        $this->withHeaders(['X-Business-Id' => $store->id])
            ->getJson("/api/v1/inbox/{$convOther->id}/messages")
            ->assertForbidden();
    }

    public function test_supervisor_or_admin_can_assign_agent_to_conversation(): void
    {
        $owner = User::factory()->create();
        $store = Business::create(['user_id' => $owner->id, 'name' => 'Store 1']);

        $supervisor = TeamMember::create([
            'user_id' => $owner->id,
            'name' => 'Supervisor Sam',
            'email' => 'sam@example.com',
            'password' => Hash::make('password123'),
            'role' => 'supervisor',
            'is_active' => true,
        ]);
        $supervisor->businesses()->attach($store->id, ['role' => 'supervisor']);

        $agent = TeamMember::create([
            'user_id' => $owner->id,
            'name' => 'Agent Alex',
            'email' => 'alex@example.com',
            'password' => Hash::make('password123'),
            'role' => 'agent',
            'is_active' => true,
        ]);
        $agent->businesses()->attach($store->id, ['role' => 'agent']);

        $contact = Contact::create([
            'business_id' => $store->id,
            'platform' => 'telegram',
            'platform_sender_id' => '999',
            'name' => 'Client',
        ]);

        $conversation = Conversation::create([
            'business_id' => $store->id,
            'contact_id' => $contact->id,
            'platform' => 'telegram',
            'status' => 'open',
            'assigned_to' => null,
        ]);

        Sanctum::actingAs($supervisor, ['role:team']);

        $response = $this->withHeaders(['X-Business-Id' => $store->id])
            ->patchJson("/api/v1/inbox/{$conversation->id}/assign", [
                'assigned_to' => $agent->id,
            ]);

        $response->assertOk();
        $this->assertDatabaseHas('conversations', [
            'id' => $conversation->id,
            'assigned_to' => $agent->id,
        ]);
    }

    public function test_owner_can_toggle_and_delete_member(): void
    {
        $owner = User::factory()->create();
        $store = Business::create(['user_id' => $owner->id, 'name' => 'Store 1']);

        $member = TeamMember::create([
            'user_id' => $owner->id,
            'name' => 'Member to Toggle',
            'email' => 'toggle@example.com',
            'password' => Hash::make('password123'),
            'role' => 'agent',
            'is_active' => true,
        ]);
        $member->businesses()->attach($store->id);

        Sanctum::actingAs($owner, ['role:owner']);

        $this->patchJson("/api/v1/team/{$member->id}/toggle-status")
            ->assertOk();

        $this->assertFalse($member->fresh()->is_active);

        $this->deleteJson("/api/v1/team/{$member->id}")
            ->assertOk();

        $this->assertDatabaseMissing('team_members', ['id' => $member->id]);
    }
}
