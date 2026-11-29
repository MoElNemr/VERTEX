<?php

namespace Tests\Feature\Auth;

use App\Models\Plan;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\MetaOAuthService;
use App\Services\OAuthHandoffService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class SocialAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_facebook_url_endpoint_sets_stateless_state_and_returns_url(): void
    {
        SystemSetting::set('meta_app_id', '1234567890');
        SystemSetting::set('meta_app_secret', 'meta_secret_key', true);

        $response = $this->getJson('/api/v1/auth/facebook/url?client=web');

        $response->assertOk()
            ->assertJsonStructure(['data' => ['url']]);

        $targetUrl = (string) $response->json('data.url');
        $this->assertStringContainsString('facebook.com', $targetUrl);
        $this->assertStringContainsString('public_profile', $targetUrl);
    }

    public function test_callback_with_state_mismatch_fails_via_handoff(): void
    {
        $response = $this->get(route('auth.facebook.callback', [
            'code' => 'fake_code',
            'state' => 'wrong_state_456',
        ]));

        $response->assertRedirect();
        $location = (string) $response->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        $this->postJson('/api/v1/oauth/exchange', ['code' => $query['code'] ?? ''])
            ->assertStatus(422)
            ->assertJsonPath('data.status', 'error');
    }

    public function test_callback_creates_new_user_and_issues_token_on_handoff_exchange(): void
    {
        Plan::create([
            'name' => 'Standard Plan',
            'type' => 'standard',
            'price_monthly' => 199,
            'price_yearly' => 1990,
            'max_businesses' => 1,
            'is_active' => true,
        ]);

        $mockMetaService = Mockery::mock(MetaOAuthService::class);
        $mockMetaService->shouldReceive('exchangeCodeForToken')
            ->once()
            ->with('valid_code', Mockery::any())
            ->andReturn(['access_token' => 'mock_token']);

        $mockMetaService->shouldReceive('getUserProfile')
            ->once()
            ->with('mock_token')
            ->andReturn([
                'id' => 'fb_123456789',
                'name' => 'Ahmed Facebook',
                'email' => 'ahmed.fb@example.com',
                'picture' => ['data' => ['url' => 'https://graph.facebook.com/pic.jpg']],
            ]);

        $this->app->instance(MetaOAuthService::class, $mockMetaService);

        $state = app(OAuthHandoffService::class)->storeState([
            'flow' => 'facebook_login',
            'client' => 'web',
        ]);

        $response = $this->get(route('auth.facebook.callback', [
            'code' => 'valid_code',
            'state' => $state,
        ]));

        $response->assertRedirect();
        $location = (string) $response->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->assertArrayHasKey('code', $query);

        $exchange = $this->postJson('/api/v1/oauth/exchange', ['code' => $query['code']]);
        $exchange->assertOk()
            ->assertJsonStructure(['data' => ['token', 'bootstrap']]);

        $user = User::where('email', 'ahmed.fb@example.com')->first();
        $this->assertNotNull($user);
        $this->assertEquals('fb_123456789', $user->facebook_id);
        $this->assertCount(1, $user->businesses);
        $this->assertNotNull($user->activeSubscription);
    }
}
