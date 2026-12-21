<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageAttachment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Models\WhatsappAccount;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PhaseThreeDataIntegrityTest extends TestCase
{
    use RefreshDatabase;

    protected User $owner;

    protected Business $businessA;

    protected Business $businessB;

    protected function setUp(): void
    {
        parent::setUp();

        $plan = Plan::create([
            'name' => 'Pro',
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

        config(['services.whatsapp.api_key' => 'phase3_wa_secret']);
    }

    public function test_transfer_merges_messages_deduplicates_platform_message_ids_and_soft_deletes_source(): void
    {
        Sanctum::actingAs($this->owner, ['role:owner']);

        $contactA = Contact::create([
            'business_id' => $this->businessA->id,
            'platform' => 'whatsapp',
            'platform_sender_id' => '201099887766@s.whatsapp.net',
            'name' => 'Shared Customer',
            'phone' => '201099887766',
        ]);

        $contactB = Contact::create([
            'business_id' => $this->businessB->id,
            'platform' => 'whatsapp',
            'platform_sender_id' => '201099887766@s.whatsapp.net',
            'name' => 'Shared Customer',
            'phone' => '201099887766',
        ]);

        $convA = Conversation::create([
            'business_id' => $this->businessA->id,
            'contact_id' => $contactA->id,
            'platform' => 'whatsapp',
            'status' => 'open',
            'last_message_at' => now()->subMinute(),
        ]);

        $convB = Conversation::create([
            'business_id' => $this->businessB->id,
            'contact_id' => $contactB->id,
            'platform' => 'whatsapp',
            'status' => 'closed',
            'last_message_at' => now()->subHour(),
        ]);

        // Colliding platform_message_id present in both conversations
        Message::create([
            'conversation_id' => $convA->id,
            'sender_type' => 'contact',
            'platform_message_id' => 'WA_SHARED_001',
            'type' => 'text',
            'body' => 'Synced message in A',
            'status' => 'delivered',
        ]);
        Message::create([
            'conversation_id' => $convB->id,
            'sender_type' => 'contact',
            'platform_message_id' => 'WA_SHARED_001',
            'type' => 'text',
            'body' => 'Synced message in B',
            'status' => 'delivered',
        ]);

        // Unique message only in source conversation A
        $uniqueMsgA = Message::create([
            'conversation_id' => $convA->id,
            'sender_type' => 'contact',
            'platform_message_id' => 'WA_ONLY_A_002',
            'type' => 'text',
            'body' => 'Only in A',
            'status' => 'delivered',
        ]);

        // Outbound pending message with NULL platform_message_id in A
        $nullMsgA = Message::create([
            'conversation_id' => $convA->id,
            'sender_type' => 'agent',
            'platform_message_id' => null,
            'type' => 'text',
            'body' => 'Pending outbound in A',
            'status' => 'pending',
        ]);

        $response = $this->withHeaders(['X-Business-Id' => $this->businessA->id])
            ->postJson("/api/v1/inbox/{$convA->id}/transfer", [
                'target_business_id' => $this->businessB->id,
            ]);

        $response->assertOk()
            ->assertJsonPath('data.target_conversation_id', $convB->id);

        // Source conversation is soft-deleted, target is open
        $this->assertSoftDeleted('conversations', ['id' => $convA->id]);
        $this->assertDatabaseHas('conversations', [
            'id' => $convB->id,
            'status' => 'open',
        ]);

        // No messages left on soft-deleted source conversation
        $this->assertSame(0, Message::where('conversation_id', $convA->id)->count());

        // Target conversation has 3 messages: kept WA_SHARED_001 + moved WA_ONLY_A_002 + moved NULL outbound
        $this->assertSame(3, Message::where('conversation_id', $convB->id)->count());
        $this->assertDatabaseHas('messages', [
            'id' => $uniqueMsgA->id,
            'conversation_id' => $convB->id,
        ]);
        $this->assertDatabaseHas('messages', [
            'id' => $nullMsgA->id,
            'conversation_id' => $convB->id,
        ]);
    }

    public function test_transfer_restores_soft_deleted_target_contact_and_conversation(): void
    {
        Sanctum::actingAs($this->owner, ['role:owner']);

        $contactA = Contact::create([
            'business_id' => $this->businessA->id,
            'platform' => 'whatsapp',
            'platform_sender_id' => '201055556666@s.whatsapp.net',
            'name' => 'Returning Customer',
            'phone' => '201055556666',
        ]);
        $convA = Conversation::create([
            'business_id' => $this->businessA->id,
            'contact_id' => $contactA->id,
            'platform' => 'whatsapp',
            'status' => 'open',
        ]);
        $msgA = Message::create([
            'conversation_id' => $convA->id,
            'sender_type' => 'contact',
            'platform_message_id' => 'WA_RESTORE_001',
            'type' => 'text',
            'body' => 'Hello again',
            'status' => 'delivered',
        ]);

        $contactB = Contact::create([
            'business_id' => $this->businessB->id,
            'platform' => 'whatsapp',
            'platform_sender_id' => '201055556666@s.whatsapp.net',
            'name' => 'Old Deleted Customer',
            'phone' => '201055556666',
        ]);
        $convB = Conversation::create([
            'business_id' => $this->businessB->id,
            'contact_id' => $contactB->id,
            'platform' => 'whatsapp',
            'status' => 'closed',
        ]);
        $convB->delete();
        $contactB->delete();

        $response = $this->withHeaders(['X-Business-Id' => $this->businessA->id])
            ->postJson("/api/v1/inbox/{$convA->id}/transfer", [
                'target_business_id' => $this->businessB->id,
            ]);

        $response->assertOk()
            ->assertJsonPath('data.target_conversation_id', $convB->id);

        $this->assertNotSoftDeleted('contacts', ['id' => $contactB->id]);
        $this->assertNotSoftDeleted('conversations', ['id' => $convB->id]);
        $this->assertSoftDeleted('conversations', ['id' => $convA->id]);
        $this->assertDatabaseHas('messages', [
            'id' => $msgA->id,
            'conversation_id' => $convB->id,
        ]);
    }

    public function test_unique_platform_message_constraint_rejects_duplicates_and_allows_multiple_nulls(): void
    {
        $contact = Contact::create([
            'business_id' => $this->businessA->id,
            'platform' => 'whatsapp',
            'platform_sender_id' => '201000000001@s.whatsapp.net',
            'name' => 'Constraint Tester',
        ]);
        $conversation = Conversation::create([
            'business_id' => $this->businessA->id,
            'contact_id' => $contact->id,
            'platform' => 'whatsapp',
            'status' => 'open',
        ]);

        // Multiple NULL platform_message_id outbound pending messages must be allowed
        $pending1 = Message::create([
            'conversation_id' => $conversation->id,
            'sender_type' => 'agent',
            'platform_message_id' => null,
            'type' => 'text',
            'body' => 'Pending 1',
            'status' => 'pending',
        ]);
        $pending2 = Message::create([
            'conversation_id' => $conversation->id,
            'sender_type' => 'agent',
            'platform_message_id' => null,
            'type' => 'text',
            'body' => 'Pending 2',
            'status' => 'pending',
        ]);

        $this->assertNotSame($pending1->id, $pending2->id);

        // First non-null platform_message_id succeeds
        Message::create([
            'conversation_id' => $conversation->id,
            'sender_type' => 'contact',
            'platform_message_id' => 'EXT_MSG_123',
            'type' => 'text',
            'body' => 'First',
            'status' => 'delivered',
        ]);

        // Duplicate non-null (conversation_id, platform_message_id) throws UniqueConstraintViolationException
        $this->expectException(UniqueConstraintViolationException::class);

        Message::create([
            'conversation_id' => $conversation->id,
            'sender_type' => 'contact',
            'platform_message_id' => 'EXT_MSG_123',
            'type' => 'text',
            'body' => 'Duplicate',
            'status' => 'delivered',
        ]);
    }

    public function test_soft_deletes_exclude_from_default_queries_return_404_on_route_binding_and_retain_with_trashed(): void
    {
        Storage::fake('local');
        Sanctum::actingAs($this->owner, ['role:owner']);

        $contact = Contact::create([
            'business_id' => $this->businessA->id,
            'platform' => 'whatsapp',
            'platform_sender_id' => '201022223333@s.whatsapp.net',
            'name' => 'Soft Delete Target',
        ]);
        $conversation = Conversation::create([
            'business_id' => $this->businessA->id,
            'contact_id' => $contact->id,
            'platform' => 'whatsapp',
            'status' => 'open',
        ]);
        $message = Message::create([
            'conversation_id' => $conversation->id,
            'sender_type' => 'contact',
            'platform_message_id' => 'WA_MEDIA_1',
            'type' => 'image',
            'body' => '[صورة]',
            'status' => 'delivered',
        ]);
        Storage::disk('local')->put('media/sample.jpg', 'img-bytes');
        $attachment = MessageAttachment::create([
            'message_id' => $message->id,
            'disk' => 'local',
            'file_path' => 'media/sample.jpg',
            'file_type' => 'image',
            'file_size' => 9,
            'file_name' => 'sample.jpg',
            'expires_at' => now()->addDays(3),
            'is_expired' => false,
        ]);

        // Soft delete conversation -> 404 on inbox route binding & media endpoint, retained via withTrashed()
        $conversation->delete();

        $this->assertNull(Conversation::find($conversation->id));
        $this->assertNotNull(Conversation::withTrashed()->find($conversation->id));

        $this->withHeaders(['X-Business-Id' => $this->businessA->id])
            ->getJson("/api/v1/inbox/{$conversation->id}/messages")
            ->assertNotFound();

        $this->withHeaders(['X-Business-Id' => $this->businessA->id])
            ->get("/api/v1/media/attachments/{$attachment->id}")
            ->assertNotFound();

        // Soft delete contact -> 404 on contact route binding, retained via withTrashed()
        $contact->delete();

        $this->assertNull(Contact::find($contact->id));
        $this->assertNotNull(Contact::withTrashed()->find($contact->id));

        $this->withHeaders(['X-Business-Id' => $this->businessA->id])
            ->getJson("/api/v1/contacts/{$contact->id}")
            ->assertNotFound();

        // Soft delete business -> 404 on business route binding, retained via withTrashed()
        $businessBId = $this->businessB->id;
        $this->businessB->delete();

        $this->assertNull(Business::find($businessBId));
        $this->assertNotNull(Business::withTrashed()->find($businessBId));

        $this->withHeaders(['X-Business-Id' => $this->businessA->id])
            ->postJson("/api/v1/businesses/{$businessBId}/switch")
            ->assertNotFound();
    }

    public function test_inbound_whatsapp_webhook_restores_soft_deleted_contact_and_conversation_cleanly(): void
    {
        WhatsappAccount::create([
            'business_id' => $this->businessA->id,
            'session_id' => 'session_alpha',
            'phone_number' => '201012345678',
            'status' => 'connected',
        ]);

        $contact = Contact::create([
            'business_id' => $this->businessA->id,
            'platform' => 'whatsapp',
            'platform_sender_id' => '201077778888@s.whatsapp.net',
            'phone' => '201077778888',
            'name' => 'Archived Customer',
        ]);
        $conversation = Conversation::create([
            'business_id' => $this->businessA->id,
            'contact_id' => $contact->id,
            'platform' => 'whatsapp',
            'status' => 'closed',
        ]);

        $conversation->delete();
        $contact->delete();

        $payload = [
            'event' => 'messages.upsert',
            'data' => [
                'session_id' => 'session_alpha',
                'business_id' => $this->businessA->id,
                'account_phone_number' => '201012345678',
                'from' => '201077778888@s.whatsapp.net',
                'is_from_me' => false,
                'push_name' => 'Restored Customer',
                'message_id' => 'WA_REAPPEAR_001',
                'text' => 'مرحباً عدت للتواصل',
            ],
        ];

        $response = $this->withHeaders(['x-api-key' => 'phase3_wa_secret'])
            ->postJson(route('webhooks.whatsapp', $this->businessA->id), $payload);

        $response->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertNotSoftDeleted('contacts', ['id' => $contact->id]);
        $this->assertNotSoftDeleted('conversations', ['id' => $conversation->id]);
        $this->assertDatabaseHas('contacts', [
            'id' => $contact->id,
            'name' => 'Restored Customer',
        ]);
        $this->assertDatabaseHas('messages', [
            'conversation_id' => $conversation->id,
            'platform_message_id' => 'WA_REAPPEAR_001',
            'body' => 'مرحباً عدت للتواصل',
        ]);
    }
}
