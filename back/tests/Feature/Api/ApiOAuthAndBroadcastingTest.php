<?php

namespace Tests\Feature\Api;

use App\Models\Business;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SystemSetting;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ApiOAuthAndBroadcastingTest extends TestCase
{
    use RefreshDatabase;

    public function test_stateless_google_oauth_mobile_and_web_handoff(): void
    {
        SystemSetting::set('google_auth_enabled', true, 'google');
        SystemSetting::set('google_client_id', 'google-client-id-123', 'google');
        SystemSetting::set('google_client_secret', 'google-client-secret-456', 'google');

        $urlRes = $this->getJson('/api/v1/auth/google/url?client=mobile');
        $urlRes->assertOk();
        $authUrl = (string) $urlRes->json('data.url');
        parse_str((string) parse_url($authUrl, PHP_URL_QUERY), $query);
        $state = $query['state'] ?? '';
        $this->assertNotEmpty($state);

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'g_access_123'], 200),
            'https://www.googleapis.com/oauth2/v3/userinfo' => Http::response([
                'email' => 'google.merchant@example.com',
                'email_verified' => true,
                'name' => 'Google Merchant',
                'picture' => 'https://example.com/avatar.jpg',
            ], 200),
        ]);

        $callbackRes = $this->get("/auth/google/callback?state={$state}&code=g_code_abc");
        $callbackRes->assertRedirect();
        $location = (string) $callbackRes->headers->get('Location');
        $this->assertStringStartsWith('vertex://oauth/callback?code=', $location);

        parse_str((string) parse_url($location, PHP_URL_QUERY), $cbQuery);
        $handoffCode = $cbQuery['code'] ?? '';
        $this->assertNotEmpty($handoffCode);

        $exchangeRes = $this->postJson('/api/v1/oauth/exchange', ['code' => $handoffCode]);
        $exchangeRes->assertOk()
            ->assertJsonPath('data.flow', 'login')
            ->assertJsonPath('data.bootstrap.auth.user.email', 'google.merchant@example.com');

        // One-time handoff code cannot be replayed
        $this->postJson('/api/v1/oauth/exchange', ['code' => $handoffCode])
            ->assertStatus(422);
    }

    public function test_stateless_meta_and_tiktok_channel_oauth_work_without_session_cookies(): void
    {
        $plan = Plan::create([
            'name' => 'Pro',
            'type' => 'premium',
            'price_monthly' => 200,
            'price_yearly' => 2000,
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
        $business = Business::create(['user_id' => $owner->id, 'name' => 'OAuth Store']);

        SystemSetting::set('meta_app_id', 'meta-app-1', 'meta');
        SystemSetting::set('meta_app_secret', 'meta-secret-1', 'meta');
        SystemSetting::set('tiktok_client_key', 'tt-key-1', 'tiktok');
        SystemSetting::set('tiktok_client_secret', 'tt-secret-1', 'tiktok');

        $token = $owner->createToken('mobile', ['role:owner'])->plainTextToken;

        // 1. Meta stateless flow
        $metaInit = $this->withToken($token)
            ->postJson("/api/v1/businesses/{$business->id}/channels/meta/oauth-url", ['client' => 'web'])
            ->assertOk();
        parse_str((string) parse_url((string) $metaInit->json('data.url'), PHP_URL_QUERY), $metaQ);

        Http::fake([
            'https://graph.facebook.com/v21.0/oauth/access_token*' => Http::response(['access_token' => 'long_meta_token', 'expires_in' => 5184000], 200),
            'https://graph.facebook.com/v21.0/me?*' => Http::response(['id' => 'meta_u1', 'name' => 'Owner Meta'], 200),
            'https://graph.facebook.com/v21.0/me/accounts*' => Http::response([
                'data' => [
                    [
                        'id' => 'page_101',
                        'name' => 'Vertex Shop FB',
                        'access_token' => 'secret_page_token_xyz',
                        'instagram_business_account' => ['id' => 'ig_202', 'username' => 'vertex_ig'],
                    ],
                ],
            ], 200),
            'https://graph.facebook.com/v21.0/page_101/subscribed_apps*' => Http::response(['success' => true], 200),
            'https://open.tiktokapis.com/v2/oauth/token/' => Http::response([
                'access_token' => 'tt_access_secret',
                'refresh_token' => 'tt_refresh_secret',
                'open_id' => 'tt_open_77',
                'expires_in' => 86400,
                'refresh_expires_in' => 31536000,
            ], 200),
            'https://open.tiktokapis.com/v2/user/info/*' => Http::response([
                'data' => ['user' => ['open_id' => 'tt_open_77', 'display_name' => 'TT Shop', 'username' => 'ttshop']],
            ], 200),
        ]);

        // Callback arrives with NO session/cookie auth (simulating external mobile browser)
        $metaCb = $this->get('/channels/meta/callback?state='.urlencode($metaQ['state']).'&code=meta_code_1');
        $metaCb->assertRedirect();
        parse_str((string) parse_url((string) $metaCb->headers->get('Location'), PHP_URL_QUERY), $metaHandoffQ);

        $this->postJson('/api/v1/oauth/exchange', ['code' => $metaHandoffQ['code']])
            ->assertOk()
            ->assertJsonPath('data.flow', 'meta_channel')
            ->assertJsonPath('data.select_meta_asset', true);

        $channelsRes = $this->withToken($token)->getJson("/api/v1/businesses/{$business->id}/channels");
        $channelsRes->assertOk()->assertJsonPath('data.metaAccounts.0.id', 'page_101');
        $this->assertStringNotContainsString('secret_page_token_xyz', $channelsRes->getContent());

        $this->withToken($token)
            ->postJson("/api/v1/businesses/{$business->id}/channels/meta/persist", [
                'page_id' => 'page_101',
                'connect_instagram' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.facebook.page_id', 'page_101')
            ->assertJsonPath('data.instagram.instagram_business_id', 'ig_202');

        // 2. TikTok stateless PKCE flow
        $ttInit = $this->withToken($token)
            ->postJson("/api/v1/businesses/{$business->id}/channels/tiktok/oauth-url", ['client' => 'mobile'])
            ->assertOk();
        parse_str((string) parse_url((string) $ttInit->json('data.url'), PHP_URL_QUERY), $ttQ);
        $this->assertArrayHasKey('code_challenge', $ttQ);
        $this->assertEquals('S256', $ttQ['code_challenge_method'] ?? null);

        $ttCb = $this->get('/channels/tiktok/callback?state='.urlencode($ttQ['state']).'&code=tt_code_1');
        $ttCb->assertRedirect();
        $ttLocation = (string) $ttCb->headers->get('Location');
        $this->assertStringStartsWith('vertex://oauth/callback?code=', $ttLocation);

        parse_str((string) parse_url($ttLocation, PHP_URL_QUERY), $ttHandoffQ);
        $this->postJson('/api/v1/oauth/exchange', ['code' => $ttHandoffQ['code']])
            ->assertOk()
            ->assertJsonPath('data.flow', 'tiktok_channel')
            ->assertJsonPath('data.business_id', $business->id);

        $afterChannels = $this->withToken($token)->getJson("/api/v1/businesses/{$business->id}/channels");
        $afterChannels->assertOk()->assertJsonPath('data.tiktok.open_id', 'tt_open_77');
        $this->assertStringNotContainsString('tt_access_secret', $afterChannels->getContent());
    }

    public function test_broadcasting_auth_enforces_sanctum_role_isolation(): void
    {
        config(['broadcasting.default' => 'reverb']);
        config([
            'broadcasting.connections.reverb' => [
                'driver' => 'reverb',
                'key' => 'test-key',
                'secret' => 'test-secret',
                'app_id' => '12345',
                'options' => ['host' => '127.0.0.1', 'port' => 8080, 'scheme' => 'http', 'useTLS' => false],
            ],
        ]);
        Broadcast::forgetDrivers();
        require base_path('routes/channels.php');

        $owner = User::factory()->create();
        $business = Business::create(['user_id' => $owner->id, 'name' => 'Reverb Store']);

        $adminMember = TeamMember::create([
            'user_id' => $owner->id,
            'name' => 'Store Admin',
            'email' => 'sadmin@example.com',
            'password' => bcrypt('password'),
            'role' => 'admin',
            'is_active' => true,
        ]);
        $adminMember->businesses()->attach($business->id, ['role' => 'admin']);

        $agentMember = TeamMember::create([
            'user_id' => $owner->id,
            'name' => 'Store Agent',
            'email' => 'sagent@example.com',
            'password' => bcrypt('password'),
            'role' => 'agent',
            'is_active' => true,
        ]);
        $agentMember->businesses()->attach($business->id, ['role' => 'agent']);

        $ownerToken = $owner->createToken('web', ['role:owner'])->plainTextToken;
        $adminToken = $adminMember->createToken('web', ['role:team'])->plainTextToken;
        $agentToken = $agentMember->createToken('web', ['role:team'])->plainTextToken;

        $this->withToken($ownerToken)->postJson('/api/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => "private-business.{$business->id}",
        ])->assertOk();

        $this->app['auth']->forgetGuards();
        $this->withToken($adminToken)->postJson('/api/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => "private-business.{$business->id}",
        ])->assertOk();

        // Agent denied on global business channel, allowed strictly on own agent channel
        $this->app['auth']->forgetGuards();
        $this->withToken($agentToken)->postJson('/api/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => "private-business.{$business->id}",
        ])->assertStatus(403);

        $this->withToken($agentToken)->postJson('/api/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => "private-business.{$business->id}.agent.{$agentMember->id}",
        ])->assertOk();

        $otherAgentId = $agentMember->id + 99;
        $this->withToken($agentToken)->postJson('/api/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => "private-business.{$business->id}.agent.{$otherAgentId}",
        ])->assertStatus(403);
    }
}
