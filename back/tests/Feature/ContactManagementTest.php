<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ContactManagementTest extends TestCase
{
    use RefreshDatabase;

    protected User $owner;

    protected Business $business;

    protected Contact $contact;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create();
        $this->business = Business::create([
            'user_id' => $this->owner->id,
            'name' => 'Contacts Hub Store',
        ]);

        $this->contact = Contact::create([
            'business_id' => $this->business->id,
            'name' => 'Mahmoud Hassan',
            'phone' => '+201099887766',
            'email' => 'mahmoud@example.com',
            'platform' => 'whatsapp',
            'platform_sender_id' => '201099887766@s.whatsapp.net',
            'tags' => ['VIP', 'عميل قديم'],
            'notes' => 'يفضل التواصل بعد الظهر.',
        ]);

        Sanctum::actingAs($this->owner, ['role:owner']);
    }

    public function test_user_can_view_contacts_index(): void
    {
        $res = $this->withHeaders(['X-Business-Id' => $this->business->id])
            ->getJson('/api/v1/contacts');

        $res->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_contacts_search_filters_results(): void
    {
        Contact::create([
            'business_id' => $this->business->id,
            'name' => 'Khaled Zaki',
            'phone' => '+201122334455',
            'platform' => 'telegram',
            'platform_sender_id' => '998811',
        ]);

        $res = $this->withHeaders(['X-Business-Id' => $this->business->id])
            ->getJson('/api/v1/contacts?search=Mahmoud');

        $res->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Mahmoud Hassan');
    }

    public function test_user_can_view_contact_details(): void
    {
        Conversation::create([
            'business_id' => $this->business->id,
            'contact_id' => $this->contact->id,
            'platform' => 'whatsapp',
            'status' => 'open',
            'last_message_at' => now(),
        ]);

        $res = $this->withHeaders(['X-Business-Id' => $this->business->id])
            ->getJson("/api/v1/contacts/{$this->contact->id}");

        $res->assertOk()
            ->assertJsonPath('data.contact.name', 'Mahmoud Hassan')
            ->assertJsonPath('data.contact.conversations_count', 1);
    }

    public function test_user_can_update_contact(): void
    {
        $res = $this->withHeaders(['X-Business-Id' => $this->business->id])
            ->patchJson("/api/v1/contacts/{$this->contact->id}", [
                'name' => 'Mahmoud H. Ali',
                'phone' => '+201099887700',
                'email' => 'updated@example.com',
                'notes' => 'تم تغيير رقم الهاتف الرئيسي',
                'tags' => ['VIP', 'مهتم_بالعروض'],
            ]);

        $res->assertOk()
            ->assertJsonPath('data.contact.name', 'Mahmoud H. Ali');

        $this->assertDatabaseHas('contacts', [
            'id' => $this->contact->id,
            'name' => 'Mahmoud H. Ali',
            'email' => 'updated@example.com',
            'notes' => 'تم تغيير رقم الهاتف الرئيسي',
        ]);
    }

    public function test_user_can_export_contacts_as_csv(): void
    {
        $res = $this->withHeaders(['X-Business-Id' => $this->business->id])
            ->get('/api/v1/contacts/export');

        $res->assertOk();
        $this->assertStringContainsString('text/csv', (string) $res->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment;', (string) $res->headers->get('Content-Disposition'));
    }

    public function test_user_can_manually_create_contact(): void
    {
        $res = $this->withHeaders(['X-Business-Id' => $this->business->id])
            ->postJson('/api/v1/contacts', [
                'name' => 'Tarek Nour',
                'platform' => 'whatsapp',
                'phone' => '+201011223344',
                'email' => 'tarek@example.com',
                'tags' => ['جديد'],
            ]);

        $res->assertCreated()
            ->assertJsonPath('data.contact.name', 'Tarek Nour');

        $this->assertDatabaseHas('contacts', [
            'business_id' => $this->business->id,
            'name' => 'Tarek Nour',
            'platform' => 'whatsapp',
            'phone' => '201011223344',
        ]);
    }

    public function test_contacts_export_neutralizes_csv_formula_injection(): void
    {
        Contact::create([
            'business_id' => $this->business->id,
            'name' => '=CMD|calc',
            'phone' => '+201055566677',
            'platform' => 'telegram',
            'platform_sender_id' => '-12345',
            'notes' => '@SUM(1+1)',
        ]);

        $res = $this->withHeaders(['X-Business-Id' => $this->business->id])
            ->get('/api/v1/contacts/export');

        $res->assertOk();
        $csvContent = $res->streamedContent();
        $this->assertStringContainsString("'=CMD|calc", $csvContent);
        $this->assertStringContainsString("'+201055566677", $csvContent);
        $this->assertStringContainsString("'-12345", $csvContent);
        $this->assertStringContainsString("'@SUM(1+1)", $csvContent);
    }
}
