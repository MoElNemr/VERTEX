<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected User $ownerA;

    protected User $ownerB;

    protected Business $businessA;

    protected Business $businessB;

    protected Contact $contactB;

    protected Conversation $conversationB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ownerA = User::factory()->create();
        $this->businessA = Business::create([
            'user_id' => $this->ownerA->id,
            'name' => 'Store Alpha',
        ]);

        $this->ownerB = User::factory()->create();
        $this->businessB = Business::create([
            'user_id' => $this->ownerB->id,
            'name' => 'Store Beta',
        ]);

        $this->contactB = Contact::create([
            'business_id' => $this->businessB->id,
            'name' => 'Customer of Store Beta',
            'platform' => 'whatsapp',
            'platform_sender_id' => '999888777',
        ]);

        $this->conversationB = Conversation::create([
            'business_id' => $this->businessB->id,
            'contact_id' => $this->contactB->id,
            'platform' => 'whatsapp',
            'status' => 'open',
            'last_message_at' => now(),
        ]);
    }

    public function test_merchant_cannot_read_messages_of_another_business(): void
    {
        Sanctum::actingAs($this->ownerA, ['role:owner']);

        // Merchant A tries to access conversation belonging to Store B
        $res = $this->withHeaders(['X-Business-Id' => $this->businessA->id])
            ->getJson("/api/v1/inbox/{$this->conversationB->id}/messages");

        $res->assertStatus(403);
    }

    public function test_merchant_cannot_send_messages_to_another_business_conversation(): void
    {
        Sanctum::actingAs($this->ownerA, ['role:owner']);

        $res = $this->withHeaders(['X-Business-Id' => $this->businessA->id])
            ->postJson("/api/v1/inbox/{$this->conversationB->id}/messages", [
                'body' => 'حياك الله من متجر ألفا',
            ]);

        $res->assertStatus(403);
    }

    public function test_merchant_cannot_access_or_update_contact_of_another_business(): void
    {
        Sanctum::actingAs($this->ownerA, ['role:owner']);

        $res = $this->withHeaders(['X-Business-Id' => $this->businessA->id])
            ->getJson("/api/v1/contacts/{$this->contactB->id}");

        $res->assertStatus(403);

        $updateRes = $this->withHeaders(['X-Business-Id' => $this->businessA->id])
            ->patchJson("/api/v1/contacts/{$this->contactB->id}", [
                'name' => 'Hacked Name',
            ]);

        $updateRes->assertStatus(403);
    }

    public function test_merchant_cannot_access_ai_settings_of_another_business(): void
    {
        Sanctum::actingAs($this->ownerA, ['role:owner']);

        $res = $this->getJson("/api/v1/businesses/{$this->businessB->id}/ai-settings");

        $res->assertStatus(403);

        $updateRes = $this->postJson("/api/v1/businesses/{$this->businessB->id}/ai-settings", [
            'ai_enabled' => true,
        ]);

        $updateRes->assertStatus(403);
    }
}
