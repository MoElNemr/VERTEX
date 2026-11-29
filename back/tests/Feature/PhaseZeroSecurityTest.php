<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\BusinessAiSetting;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\TeamMember;
use App\Models\User;
use App\Services\GoogleAuthService;
use App\Services\MetaOAuthService;
use App\Services\OAuthHandoffService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Mockery;
use Tests\TestCase;

class PhaseZeroSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_login_is_throttled_after_consecutive_failed_attempts(): void
    {
        User::factory()->create([
            'email' => 'master@vertex.com',
            'password' => Hash::make('correct_pass'),
            'is_super_admin' => true,
        ]);

        for ($i = 0; $i < 5; $i++) {
            $response = $this->postJson('/api/v1/auth/admin/login', [
                'email' => 'master@vertex.com',
                'password' => 'wrong_pass',
            ]);
            $response->assertStatus(422)
                ->assertJsonValidationErrors('email');
        }

        // 6th attempt should be throttled (422 with Lockout message or 429)
        $response = $this->postJson('/api/v1/auth/admin/login', [
            'email' => 'master@vertex.com',
            'password' => 'wrong_pass',
        ]);

        $this->assertContains($response->getStatusCode(), [422, 429]);
        $msg = (string) ($response->json('errors.email.0') ?? $response->json('message') ?? '');
        $this->assertTrue(str_contains($msg, 'seconds') || str_contains($msg, 'ثانية') || str_contains($msg, 'Too many'));
    }

    public function test_team_login_is_throttled_after_consecutive_failed_attempts(): void
    {
        $owner = User::factory()->create();
        TeamMember::create([
            'user_id' => $owner->id,
            'name' => 'Agent Test',
            'email' => 'team_agent@vertex.com',
            'password' => 'secret123',
            'role' => 'agent',
            'is_active' => true,
        ]);

        for ($i = 0; $i < 5; $i++) {
            $response = $this->postJson('/api/v1/auth/team/login', [
                'email' => 'team_agent@vertex.com',
                'password' => 'wrong_pass',
            ]);
            $response->assertStatus(422)
                ->assertJsonValidationErrors('email');
        }

        $response = $this->postJson('/api/v1/auth/team/login', [
            'email' => 'team_agent@vertex.com',
            'password' => 'wrong_pass',
        ]);

        $this->assertContains($response->getStatusCode(), [422, 429]);
        $msg = (string) ($response->json('errors.email.0') ?? $response->json('message') ?? '');
        $this->assertTrue(str_contains($msg, 'seconds') || str_contains($msg, 'ثانية') || str_contains($msg, 'Too many'));
    }

    public function test_team_member_enters_read_only_mode_without_owner_active_subscription(): void
    {
        $owner = User::factory()->create();
        $owner->subscriptions()->delete();

        $business = Business::create([
            'user_id' => $owner->id,
            'name' => 'Owner Store',
        ]);

        $team = TeamMember::create([
            'user_id' => $owner->id,
            'name' => 'Support Agent',
            'email' => 'agent_sub@vertex.com',
            'password' => 'password123',
            'role' => 'agent',
            'is_active' => true,
        ]);
        $team->businesses()->attach($business->id, ['role' => 'agent']);

        $contact = $business->contacts()->create([
            'platform' => 'whatsapp',
            'platform_sender_id' => '201000000001',
            'name' => 'Customer',
        ]);
        $conversation = $business->conversations()->create([
            'contact_id' => $contact->id,
            'platform' => 'whatsapp',
            'status' => 'open',
            'assigned_to' => $team->id,
        ]);

        Sanctum::actingAs($team, ['role:team']);

        $response = $this->withHeaders(['X-Business-Id' => $business->id])
            ->getJson('/api/v1/bootstrap');

        $response->assertOk()
            ->assertJsonPath('data.subscription_state.is_read_only', true);

        $sendResponse = $this->withHeaders(['X-Business-Id' => $business->id])
            ->postJson("/api/v1/inbox/{$conversation->id}/messages", ['body' => 'Blocked reply']);

        $sendResponse->assertStatus(402);
    }

    public function test_team_admin_cannot_escalate_role_or_assign_unauthorized_stores(): void
    {
        $owner = User::factory()->create();
        $plan = Plan::create([
            'name' => 'Plan Pro',
            'type' => 'premium',
            'price_monthly' => 100,
            'price_yearly' => 1000,
            'is_active' => true,
        ]);
        Subscription::create([
            'user_id' => $owner->id,
            'plan_id' => $plan->id,
            'status' => 'active',
            'starts_at' => now(),
            'ends_at' => now()->addMonth(),
        ]);

        $store1 = Business::create(['user_id' => $owner->id, 'name' => 'Store 1']);
        $store2 = Business::create(['user_id' => $owner->id, 'name' => 'Store 2']);

        $admin = TeamMember::create([
            'user_id' => $owner->id,
            'name' => 'Admin User',
            'email' => 'admin_test@vertex.com',
            'password' => 'password123',
            'role' => 'admin',
            'is_active' => true,
        ]);
        $admin->businesses()->attach($store1->id, ['role' => 'admin']);

        $agent = TeamMember::create([
            'user_id' => $owner->id,
            'name' => 'Agent User',
            'email' => 'agent_under@vertex.com',
            'password' => 'password123',
            'role' => 'agent',
            'is_active' => true,
        ]);
        $agent->businesses()->attach($store1->id, ['role' => 'agent']);

        Sanctum::actingAs($admin, ['role:team']);

        // 1. Team admin tries to create another admin -> 403
        $resCreate = $this->withHeaders(['X-Business-Id' => $store1->id])
            ->postJson('/api/v1/team', [
                'name' => 'Rogue Admin',
                'email' => 'rogue_admin@vertex.com',
                'password' => 'password123',
                'assignments' => [['business_id' => $store1->id, 'role' => 'admin']],
            ]);
        $resCreate->assertStatus(403);

        // 2. Team admin tries to assign store2 (which they do not have access to) -> 403
        $resAssign = $this->withHeaders(['X-Business-Id' => $store1->id])
            ->postJson('/api/v1/team', [
                'name' => 'New Agent',
                'email' => 'new_agent@vertex.com',
                'password' => 'password123',
                'assignments' => [
                    ['business_id' => $store1->id, 'role' => 'agent'],
                    ['business_id' => $store2->id, 'role' => 'agent'],
                ],
            ]);
        $resAssign->assertStatus(403);

        // 3. Team admin tries to promote agent to admin -> 403
        $resPromote = $this->withHeaders(['X-Business-Id' => $store1->id])
            ->putJson("/api/v1/team/{$agent->id}", [
                'name' => $agent->name,
                'email' => $agent->email,
                'is_active' => true,
                'assignments' => [['business_id' => $store1->id, 'role' => 'admin']],
            ]);
        $resPromote->assertStatus(403);
    }

    public function test_ai_settings_cannot_be_accessed_by_team_agent(): void
    {
        $owner = User::factory()->create();
        $plan = Plan::create([
            'name' => 'Plan Pro',
            'type' => 'premium',
            'price_monthly' => 100,
            'price_yearly' => 1000,
            'is_active' => true,
        ]);
        Subscription::create([
            'user_id' => $owner->id,
            'plan_id' => $plan->id,
            'status' => 'active',
            'starts_at' => now(),
            'ends_at' => now()->addMonth(),
        ]);

        $business = Business::create(['user_id' => $owner->id, 'name' => 'AI Store']);

        $agent = TeamMember::create([
            'user_id' => $owner->id,
            'name' => 'Agent Role',
            'email' => 'agent_ai@vertex.com',
            'password' => 'password123',
            'role' => 'agent',
            'is_active' => true,
        ]);
        $agent->businesses()->attach($business->id);

        Sanctum::actingAs($agent, ['role:team']);

        $response = $this->withHeaders(['X-Business-Id' => $business->id])
            ->getJson("/api/v1/businesses/{$business->id}/ai-settings");
        $response->assertStatus(403);

        $responseUpdate = $this->withHeaders(['X-Business-Id' => $business->id])
            ->postJson("/api/v1/businesses/{$business->id}/ai-settings", [
                'ai_enabled' => true,
            ]);
        $responseUpdate->assertStatus(403);
    }

    public function test_ai_api_key_is_hidden_from_serialization(): void
    {
        $owner = User::factory()->create();
        $business = Business::create(['user_id' => $owner->id, 'name' => 'Secret AI Store']);

        $aiSetting = BusinessAiSetting::create([
            'business_id' => $business->id,
            'api_key' => 'gsk_secret_1234567890abcdef',
            'provider' => 'groq',
        ]);

        $serialized = $aiSetting->toArray();
        $this->assertArrayNotHasKey('api_key', $serialized);

        $json = json_encode($aiSetting);
        $this->assertStringNotContainsString('gsk_secret_1234567890abcdef', $json);
    }

    public function test_google_login_rejects_unverified_email(): void
    {
        $googleMock = Mockery::mock(GoogleAuthService::class);
        $googleMock->shouldReceive('isEnabled')->andReturn(true);
        $googleMock->shouldReceive('getClientId')->andReturn('google_client_id');
        $googleMock->shouldReceive('handleCallback')
            ->with('auth_code_123')
            ->once()
            ->andReturn([
                'id' => '12345',
                'email' => 'unverified@example.com',
                'name' => 'Unverified User',
                'avatar' => null,
                'email_verified' => false,
            ]);

        $this->app->instance(GoogleAuthService::class, $googleMock);

        $state = app(OAuthHandoffService::class)->storeState([
            'flow' => 'google_login',
            'client' => 'web',
        ]);

        $response = $this->get(route('auth.google.callback', [
            'state' => $state,
            'code' => 'auth_code_123',
        ]));

        $response->assertRedirect();
        $location = (string) $response->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        $exchange = $this->postJson('/api/v1/oauth/exchange', ['code' => $query['code'] ?? '']);
        $exchange->assertStatus(422)
            ->assertJsonPath('data.status', 'error');
        $this->assertStringContainsString('غير موثق', (string) $exchange->json('message'));
    }

    public function test_super_admin_cannot_be_linked_or_logged_in_via_facebook(): void
    {
        User::factory()->create([
            'email' => 'admin_super@vertex.com',
            'is_super_admin' => true,
        ]);

        $metaMock = Mockery::mock(MetaOAuthService::class);
        $metaMock->shouldReceive('exchangeCodeForToken')
            ->once()
            ->andReturn(['access_token' => 'fb_user_token_999']);
        $metaMock->shouldReceive('getUserProfile')
            ->once()
            ->andReturn([
                'id' => 'fb_admin_id_999',
                'name' => 'Admin Hacker',
                'email' => 'admin_super@vertex.com',
            ]);

        $this->app->instance(MetaOAuthService::class, $metaMock);

        $state = app(OAuthHandoffService::class)->storeState([
            'flow' => 'facebook_login',
            'client' => 'web',
        ]);

        $response = $this->get(route('auth.facebook.callback', [
            'state' => $state,
            'code' => 'valid_code',
        ]));

        $response->assertRedirect();
        $location = (string) $response->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        $this->postJson('/api/v1/oauth/exchange', ['code' => $query['code'] ?? ''])
            ->assertStatus(422)
            ->assertJsonPath('data.status', 'error');
    }
}
