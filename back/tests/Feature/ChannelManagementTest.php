<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ChannelManagementTest extends TestCase
{
    use RefreshDatabase;

    protected User $owner;

    protected Business $business;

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

        $this->business = Business::create([
            'user_id' => $this->owner->id,
            'name' => 'Store Tech',
        ]);
    }

    public function test_owner_can_view_channels_endpoint(): void
    {
        Sanctum::actingAs($this->owner, ['role:owner']);

        $res = $this->withHeaders(['X-Business-Id' => $this->business->id])
            ->getJson("/api/v1/businesses/{$this->business->id}/channels");

        $res->assertOk()
            ->assertJsonPath('data.business.id', $this->business->id);
    }

    public function test_unauthorized_user_cannot_access_channels_endpoint(): void
    {
        $otherUser = User::factory()->create();
        Sanctum::actingAs($otherUser, ['role:owner']);

        $res = $this->getJson("/api/v1/businesses/{$this->business->id}/channels");

        $res->assertStatus(403);
    }

    public function test_connect_telegram_with_valid_token(): void
    {
        Http::fake([
            'https://api.telegram.org/bot123456:ABC-DEF/getMe' => Http::response([
                'ok' => true,
                'result' => [
                    'username' => 'vertex_test_bot',
                ],
            ], 200),
            'https://api.telegram.org/bot123456:ABC-DEF/setWebhook' => Http::response([
                'ok' => true,
            ], 200),
        ]);

        Sanctum::actingAs($this->owner, ['role:owner']);

        $res = $this->withHeaders(['X-Business-Id' => $this->business->id])
            ->postJson("/api/v1/businesses/{$this->business->id}/channels/telegram", [
                'bot_token' => '123456:ABC-DEF',
            ]);

        $res->assertOk();
        $this->assertDatabaseHas('telegram_accounts', [
            'business_id' => $this->business->id,
            'bot_username' => 'vertex_test_bot',
            'status' => 'connected',
        ]);
    }

    public function test_manual_facebook_and_instagram_connect_routes_are_removed(): void
    {
        $this->assertFalse(Route::has('channels.facebook.connect'));
        $this->assertFalse(Route::has('channels.instagram.connect'));
    }

    public function test_disconnect_channel(): void
    {
        $this->business->telegramAccount()->create([
            'bot_username' => 'vertex_test_bot',
            'bot_token' => 'tok',
            'status' => 'connected',
        ]);

        Sanctum::actingAs($this->owner, ['role:owner']);

        $res = $this->withHeaders(['X-Business-Id' => $this->business->id])
            ->deleteJson("/api/v1/businesses/{$this->business->id}/channels/telegram");

        $res->assertOk();
        $this->assertDatabaseMissing('telegram_accounts', [
            'business_id' => $this->business->id,
        ]);
    }
}
