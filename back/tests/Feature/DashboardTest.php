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

        $res = $this->actingAs($this->owner)
            ->withSession(['current_business_id' => $this->business->id])
            ->get(route('dashboard'));

        $res->assertOk();
        $page = $res->viewData('page');
        $this->assertEquals('Analytics Test Store', $page['props']['business']['name']);
        $this->assertEquals(1, $page['props']['stats']['total_conversations']);
        $this->assertEquals(1, $page['props']['stats']['open']);
        $this->assertEquals(1, $page['props']['stats']['messages_today']);
        $this->assertCount(1, $page['props']['teamPerformance']);
        $this->assertEquals('Agent Nour', $page['props']['teamPerformance'][0]['name']);
        $this->assertEquals(1, $page['props']['teamPerformance'][0]['handled']);
    }

    public function test_unauthenticated_user_redirected_to_login(): void
    {
        $this->get(route('dashboard'))
            ->assertRedirect(route('login'));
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
        DB::flushQueryLog();
        DB::enableQueryLog();

        $firstRes = $this->actingAs($this->owner)
            ->withSession(['current_business_id' => $this->business->id])
            ->get(route('dashboard'));

        $firstQueriesCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        $firstRes->assertOk();
        $props = $firstRes->viewData('page')['props'];
        $this->assertLessThan(25, $firstQueriesCount);
        $this->assertTrue(Cache::has("dashboard_stats:{$this->business->id}"));
        $this->assertEquals(75.0, $props['marketing']['delivery_rate']);
        $this->assertEquals(1, $props['marketing']['messages_failed']);
        $this->assertEquals(12.0, $props['stats']['avg_response_minutes']);
        $this->assertArrayNotHasKey('roi_multiplier', $props['marketing']);
        $this->assertCount(14, $props['marketing']['time_series']);

        // Second hit uses cached dashboard metrics
        DB::flushQueryLog();
        DB::enableQueryLog();
        $secondRes = $this->actingAs($this->owner)
            ->withSession(['current_business_id' => $this->business->id])
            ->get(route('dashboard'));
        $secondQueriesCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        $secondRes->assertOk();
        $this->assertLessThan($firstQueriesCount, $secondQueriesCount);
    }
}
