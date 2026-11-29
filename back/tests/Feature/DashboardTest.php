<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected User $owner;

    protected Business $business;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create();
        $this->business = Business::create([
            'user_id' => $this->owner->id,
            'name' => 'Analytics Test Store',
        ]);
    }

    public function test_dashboard_renders_with_correct_metrics(): void
    {
        $contact = Contact::create([
            'business_id' => $this->business->id,
            'name' => 'Client One',
            'platform' => 'whatsapp',
            'platform_sender_id' => '11111',
        ]);

        $conv1 = Conversation::create([
            'business_id' => $this->business->id,
            'contact_id' => $contact->id,
            'platform' => 'whatsapp',
            'status' => 'open',
            'last_message_at' => now(),
        ]);

        Message::create([
            'conversation_id' => $conv1->id,
            'sender_type' => 'contact',
            'body' => 'مرحبا',
            'status' => 'delivered',
            'created_at' => now(),
        ]);

        $agent = TeamMember::create([
            'user_id' => $this->owner->id,
            'name' => 'Agent Nour',
            'email' => 'nour@example.com',
            'password' => bcrypt('password'),
            'role' => 'agent',
            'is_active' => true,
        ]);
        $this->business->teamMembers()->attach($agent->id, ['role' => 'agent']);
        $conv1->update(['assigned_to' => $agent->id]);

        Sanctum::actingAs($this->owner, ['role:owner']);

        $res = $this->withHeaders(['X-Business-Id' => $this->business->id])
            ->getJson('/api/v1/dashboard');

        $res->assertOk();
        $data = $res->json('data');
        $this->assertEquals('Analytics Test Store', $data['business']['name']);
        $this->assertEquals(1, $data['stats']['total_conversations']);
        $this->assertEquals(1, $data['stats']['open']);
        $this->assertEquals(1, $data['stats']['messages_today']);
        $this->assertCount(1, $data['teamPerformance']);
        $this->assertEquals('Agent Nour', $data['teamPerformance'][0]['name']);
        $this->assertEquals(1, $data['teamPerformance'][0]['handled']);
    }

    public function test_unauthenticated_user_receives_401(): void
    {
        $this->getJson('/api/v1/dashboard')
            ->assertStatus(401);
    }

    public function test_dashboard_uses_bounded_queries_caches_stats_and_computes_real_metrics(): void
    {
        $contact = Contact::create([
            'business_id' => $this->business->id,
            'name' => 'Metric Client',
            'platform' => 'whatsapp',
            'platform_sender_id' => '2010000001',
        ]);

        $createdAt = now()->subMinutes(30);
        $conv = Conversation::create([
            'business_id' => $this->business->id,
            'contact_id' => $contact->id,
            'platform' => 'whatsapp',
            'status' => 'open',
            'first_response_at' => $createdAt->copy()->addMinutes(12),
            'last_message_at' => now(),
        ]);
        $conv->forceFill(['created_at' => $createdAt])->save();

        Message::create([
            'conversation_id' => $conv->id,
            'sender_type' => 'agent',
            'body' => 'Delivered one',
            'status' => 'delivered',
        ]);
        Message::create([
            'conversation_id' => $conv->id,
            'sender_type' => 'bot',
            'body' => 'Sent two',
            'status' => 'sent',
        ]);
        Message::create([
            'conversation_id' => $conv->id,
            'sender_type' => 'agent',
            'body' => 'Read three',
            'status' => 'read',
        ]);
        Message::create([
            'conversation_id' => $conv->id,
            'sender_type' => 'agent',
            'body' => 'Failed four',
            'status' => 'failed',
        ]);

        Cache::forget("dashboard_stats:{$this->business->id}");
        Sanctum::actingAs($this->owner, ['role:owner']);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $firstRes = $this->withHeaders(['X-Business-Id' => $this->business->id])
            ->getJson('/api/v1/dashboard');

        $firstQueriesCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        $firstRes->assertOk();
        $data = $firstRes->json('data');
        $this->assertLessThan(25, $firstQueriesCount);
        $this->assertTrue(Cache::has("dashboard_stats:{$this->business->id}"));
        $this->assertEquals(75.0, $data['marketing']['delivery_rate']);
        $this->assertEquals(1, $data['marketing']['messages_failed']);
        $this->assertEquals(12.0, $data['stats']['avg_response_minutes']);
        $this->assertArrayNotHasKey('roi_multiplier', $data['marketing']);
        $this->assertCount(14, $data['marketing']['time_series']);

        // Second hit uses cached dashboard metrics
        DB::flushQueryLog();
        DB::enableQueryLog();
        $secondRes = $this->withHeaders(['X-Business-Id' => $this->business->id])
            ->getJson('/api/v1/dashboard');
        $secondQueriesCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        $secondRes->assertOk();
        $this->assertLessThan($firstQueriesCount, $secondQueriesCount);
    }
}
