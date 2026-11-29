<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class InboxFeatureTest extends TestCase
{
    use RefreshDatabase;

    protected User $owner;

    protected Business $businessA;

    protected Business $businessB;

    protected TeamMember $agentA;

    protected TeamMember $agentB;

    protected Contact $contactA;

    protected Conversation $conversationA;

    protected function setUp(): void
    {
        parent::setUp();

        $plan = Plan::create([
            'name' => 'Unlimited',
            'type' => 'premium',
            'price_monthly' => 100,
            'price_yearly' => 1000,
            'is_active' => true,
        ]);

        $this->owner = User::factory()->create();
        Subscription::create([
            'user_id' => $this->owner->id,
            'plan_id' => $plan->id,
            'status' => 'active',
            'starts_at' => now(),
            'ends_at' => now()->addYear(),
        ]);

        $this->businessA = Business::create([
            'user_id' => $this->owner->id,
            'name' => 'Store Alpha',
        ]);

        $this->businessB = Business::create([
            'user_id' => $this->owner->id,
            'name' => 'Store Beta',
        ]);

        $this->agentA = TeamMember::create([
            'user_id' => $this->owner->id,
            'name' => 'Agent One',
            'email' => 'agent1@alpha.com',
            'password' => Hash::make('password123'),
            'role' => 'agent',
            'is_active' => true,
        ]);
        $this->agentA->businesses()->attach($this->businessA->id);

        $this->agentB = TeamMember::create([
            'user_id' => $this->owner->id,
            'name' => 'Agent Two',
            'email' => 'agent2@beta.com',
            'password' => Hash::make('password123'),
            'role' => 'agent',
            'is_active' => true,
        ]);
        $this->agentB->businesses()->attach($this->businessB->id);

        $this->contactA = Contact::create([
            'business_id' => $this->businessA->id,
            'name' => 'Test Customer',
            'phone' => '+201011112222',
            'platform' => 'whatsapp',
            'platform_sender_id' => '+201011112222',
        ]);

        $this->conversationA = Conversation::create([
            'business_id' => $this->businessA->id,
            'contact_id' => $this->contactA->id,
            'platform' => 'whatsapp',
            'status' => 'open',
            'unread_count' => 3,
            'assigned_to' => $this->agentA->id,
            'last_message_at' => now(),
        ]);

        Message::create([
            'conversation_id' => $this->conversationA->id,
            'body' => 'Hello there',
            'sender_type' => 'contact',
            'type' => 'text',
            'status' => 'delivered',
        ]);
    }

    public function test_owner_with_no_businesses_receives_404_on_inbox(): void
    {
        $userWithoutBusiness = User::factory()->create();
        Sanctum::actingAs($userWithoutBusiness, ['role:owner']);

        $res = $this->getJson('/api/v1/inbox');
        $res->assertStatus(404);
    }

    public function test_owner_with_businesses_auto_selects_first_business_or_uses_header(): void
    {
        Sanctum::actingAs($this->owner, ['role:owner']);

        $res = $this->getJson('/api/v1/inbox');
        $res->assertOk()
            ->assertJsonPath('business.id', $this->businessA->id);

        $resB = $this->withHeaders(['X-Business-Id' => $this->businessB->id])
            ->getJson('/api/v1/inbox');
        $resB->assertOk()
            ->assertJsonPath('business.id', $this->businessB->id);
    }

    public function test_agent_only_sees_assigned_conversations(): void
    {
        $contact2 = Contact::create([
            'business_id' => $this->businessA->id,
            'name' => 'Customer Two',
            'platform' => 'whatsapp',
            'platform_sender_id' => 'cust2',
        ]);
        Conversation::create([
            'business_id' => $this->businessA->id,
            'contact_id' => $contact2->id,
            'platform' => 'whatsapp',
            'status' => 'open',
            'assigned_to' => null,
        ]);

        Sanctum::actingAs($this->agentA, ['role:team']);

        $res = $this->withHeaders(['X-Business-Id' => $this->businessA->id])
            ->getJson('/api/v1/inbox');

        $res->assertOk();
        $conversations = $res->json('data');
        $this->assertCount(1, $conversations);
        $this->assertEquals($this->conversationA->id, $conversations[0]['id']);
    }

    public function test_fetching_messages_resets_unread_count(): void
    {
        $this->assertEquals(3, $this->conversationA->fresh()->unread_count);
        Sanctum::actingAs($this->owner, ['role:owner']);

        $res = $this->withHeaders(['X-Business-Id' => $this->businessA->id])
            ->getJson("/api/v1/inbox/{$this->conversationA->id}/messages");

        $res->assertOk();
        $this->assertCount(1, $res->json('data.messages'));
        $this->assertEquals(0, $this->conversationA->fresh()->unread_count);
    }

    public function test_send_message_updates_conversation_and_status(): void
    {
        $this->conversationA->update(['status' => 'closed']);
        Sanctum::actingAs($this->owner, ['role:owner']);

        $res = $this->withHeaders(['X-Business-Id' => $this->businessA->id])
            ->postJson("/api/v1/inbox/{$this->conversationA->id}/messages", [
                'body' => 'Thank you for contacting us!',
            ]);

        $res->assertOk()
            ->assertJsonStructure(['data' => ['message', 'conversation']]);

        $this->assertDatabaseHas('messages', [
            'conversation_id' => $this->conversationA->id,
            'body' => 'Thank you for contacting us!',
            'sender_type' => 'agent',
        ]);

        $this->assertEquals('open', $this->conversationA->fresh()->status);
    }

    public function test_update_conversation_status(): void
    {
        Sanctum::actingAs($this->owner, ['role:owner']);

        $res = $this->withHeaders(['X-Business-Id' => $this->businessA->id])
            ->patchJson("/api/v1/inbox/{$this->conversationA->id}/status", [
                'status' => 'closed',
            ]);

        $res->assertOk();
        $this->assertEquals('closed', $this->conversationA->fresh()->status);
    }

    public function test_assign_agent_validates_store_membership(): void
    {
        Sanctum::actingAs($this->owner, ['role:owner']);

        $res = $this->withHeaders(['X-Business-Id' => $this->businessA->id])
            ->patchJson("/api/v1/inbox/{$this->conversationA->id}/assign", [
                'assigned_to' => $this->agentB->id,
            ]);

        $res->assertStatus(422);

        $res = $this->withHeaders(['X-Business-Id' => $this->businessA->id])
            ->patchJson("/api/v1/inbox/{$this->conversationA->id}/assign", [
                'assigned_to' => $this->agentA->id,
            ]);

        $res->assertOk();
        $this->assertEquals($this->agentA->id, $this->conversationA->fresh()->assigned_to);

        $res = $this->withHeaders(['X-Business-Id' => $this->businessA->id])
            ->patchJson("/api/v1/inbox/{$this->conversationA->id}/assign", [
                'assigned_to' => null,
            ]);

        $res->assertOk();
        $this->assertNull($this->conversationA->fresh()->assigned_to);
    }

    public function test_agent_cannot_reassign_conversation(): void
    {
        Sanctum::actingAs($this->agentA, ['role:team']);

        $res = $this->withHeaders(['X-Business-Id' => $this->businessA->id])
            ->patchJson("/api/v1/inbox/{$this->conversationA->id}/assign", [
                'assigned_to' => null,
            ]);

        $res->assertStatus(403);
    }

    public function test_transfer_conversation_to_another_store_of_same_owner(): void
    {
        Sanctum::actingAs($this->owner, ['role:owner']);

        $res = $this->withHeaders(['X-Business-Id' => $this->businessA->id])
            ->postJson("/api/v1/inbox/{$this->conversationA->id}/transfer", [
                'target_business_id' => $this->businessB->id,
            ]);

        $res->assertOk()
            ->assertJsonPath('data.target_conversation_id', $this->conversationA->id);

        $this->assertEquals($this->businessB->id, $this->conversationA->fresh()->business_id);
    }

    public function test_transfer_conversation_forbidden_to_foreign_store(): void
    {
        $otherUser = User::factory()->create();
        $foreignBusiness = Business::create([
            'user_id' => $otherUser->id,
            'name' => 'Foreign Store',
        ]);

        Sanctum::actingAs($this->owner, ['role:owner']);

        $res = $this->withHeaders(['X-Business-Id' => $this->businessA->id])
            ->postJson("/api/v1/inbox/{$this->conversationA->id}/transfer", [
                'target_business_id' => $foreignBusiness->id,
            ]);

        $res->assertStatus(403);
    }
}
