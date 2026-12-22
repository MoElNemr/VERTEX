<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\OAuthHandoffService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PhaseZeroOAuthTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;

    protected User $merchant;

    protected Business $business;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = User::factory()->create(['is_super_admin' => true]);
        $this->merchant = User::factory()->create(['is_super_admin' => false]);
        $this->business = Business::create([
            'user_id' => $this->merchant->id,
            'name' => 'Phase Zero Store',
        ]);
    }

    public function test_super_admin_can_save_meta_config_id_mode_and_scopes(): void
    {
        Sanctum::actingAs($this->superAdmin, ['role:super_admin']);

        $response = $this->postJson('/api/v1/admin/settings/meta', [
            'app_id' => '1234567890',
            'app_secret' => 'super_secret_meta_value',
            'config_id' => '555666777888',
            'oauth_mode' => 'development',
            'scopes' => 'public_profile,pages_show_list',
            'verify_token' => 'verify_123',
        ]);

        $response->assertOk()->assertJsonPath('data.updated', true);

        $this->assertSame('555666777888', SystemSetting::get('meta_config_id'));
        $this->assertSame('development', SystemSetting::get('meta_oauth_mode'));
        $this->assertSame('public_profile,pages_show_list', SystemSetting::get('meta_scopes'));

        $rawSecret = SystemSetting::where('key', 'meta_app_secret')->value('value');
        $this->assertNotSame('super_secret_meta_value', $rawSecret);
        $this->assertSame('super_secret_meta_value', SystemSetting::get('meta_app_secret'));
    }

    public function test_oauth_health_endpoint_forbidden_for_non_super_admin(): void
    {
        Sanctum::actingAs($this->merchant, ['role:owner']);

        $this->postJson('/api/v1/admin/settings/oauth-health')
            ->assertStatus(403);
    }

    public function test_oauth_health_endpoint_validates_providers_without_exposing_secrets(): void
    {
        SystemSetting::set('meta_app_id', 'meta_123', 'meta');
        SystemSetting::set('meta_app_secret', 'meta_plaintext_secret_999', 'meta');
        SystemSetting::set('meta_config_id', 'cfg_777', 'meta');
        Config::set('services.meta.redirect_uri', 'https://app.example.com/channels/meta/callback');

        SystemSetting::set('tiktok_client_key', 'tt_123', 'tiktok');
        SystemSetting::set('tiktok_client_secret', 'tt_plaintext_secret_999', 'tiktok');
        SystemSetting::set('tiktok_scopes', 'user.info.profile', 'tiktok');
        Config::set('services.tiktok.redirect_uri', 'https://app.example.com/channels/tiktok/callback');

        SystemSetting::set('google_client_id', 'gg_123.apps.googleusercontent.com', 'google');
        SystemSetting::set('google_client_secret', 'gg_plaintext_secret_999', 'google');
        SystemSetting::set('google_auth_enabled', true, 'google');
        Config::set('services.google.redirect_uri', 'https://app.example.com/auth/google/callback');

        Sanctum::actingAs($this->superAdmin, ['role:super_admin']);

        $response = $this->postJson('/api/v1/admin/settings/oauth-health');

        $response->assertOk()
            ->assertJsonPath('data.status', 'healthy')
            ->assertJsonPath('data.providers.meta.configured', true)
            ->assertJsonPath('data.providers.meta.secret_encrypted', true)
            ->assertJsonPath('data.providers.meta.uses_config_id', true)
            ->assertJsonPath('data.providers.meta.redirect_uri_valid', true)
            ->assertJsonPath('data.providers.tiktok.configured', true)
            ->assertJsonPath('data.providers.tiktok.secret_encrypted', true)
            ->assertJsonPath('data.providers.tiktok.active_scopes', ['user.info.basic', 'user.info.profile'])
            ->assertJsonPath('data.providers.google.configured', true)
            ->assertJsonPath('data.providers.google.secret_encrypted', true);

        $json = $response->getContent();
        $this->assertStringNotContainsString('meta_plaintext_secret_999', $json);
        $this->assertStringNotContainsString('tt_plaintext_secret_999', $json);
        $this->assertStringNotContainsString('gg_plaintext_secret_999', $json);
    }

    public function test_oauth_error_diagnostics_return_actionable_arabic_messages(): void
    {
        $handoff = app(OAuthHandoffService::class);

        $metaScopeMsg = $handoff->diagnoseProviderError('meta', '100', 'Invalid Scopes: instagram_manage_messages');
        $this->assertStringContainsString('config_id', $metaScopeMsg);

        $metaRedirectMsg = $handoff->diagnoseProviderError('meta', '191', 'URL Blocked: redirect_uri mismatch');
        $this->assertStringContainsString('Redirect URI', $metaRedirectMsg);

        $metaDevModeMsg = $handoff->diagnoseProviderError('meta', null, 'App not active: development mode');
        $this->assertStringContainsString('Development Mode', $metaDevModeMsg);

        $ttScopeMsg = $handoff->diagnoseProviderError('tiktok', 'scope_not_authorized', 'scope not approved');
        $this->assertStringContainsString('user.info.basic', $ttScopeMsg);

        $ggRedirectMsg = $handoff->diagnoseProviderError('google', 'redirect_uri_mismatch', 'Mismatch');
        $this->assertStringContainsString('Google Cloud Console', $ggRedirectMsg);
    }

    public function test_meta_callback_surfaces_actionable_arabic_diagnostic_on_invalid_scope(): void
    {
        $state = app(OAuthHandoffService::class)->storeState([
            'flow' => 'meta_channel',
            'client' => 'web',
            'business_id' => $this->business->id,
            'actor_type' => User::class,
            'actor_id' => $this->merchant->id,
        ]);

        $response = $this->get(route('meta.callback', [
            'state' => $state,
            'error' => 'access_denied',
            'error_description' => 'Invalid Scopes: pages_messaging',
        ]));

        $response->assertRedirect();
        parse_str((string) parse_url((string) $response->headers->get('Location'), PHP_URL_QUERY), $query);

        $exchange = $this->postJson('/api/v1/oauth/exchange', ['code' => $query['code'] ?? '']);
        $exchange->assertStatus(422)
            ->assertJsonPath('data.status', 'error');
        $this->assertStringContainsString('config_id', (string) $exchange->json('message'));
    }

    public function test_tiktok_callback_surfaces_actionable_arabic_diagnostic_on_scope_error(): void
    {
        $state = app(OAuthHandoffService::class)->storeState([
            'flow' => 'tiktok_channel',
            'client' => 'web',
            'business_id' => $this->business->id,
            'actor_type' => User::class,
            'actor_id' => $this->merchant->id,
        ]);

        $response = $this->get(route('tiktok.callback', [
            'state' => $state,
            'error' => 'scope_not_authorized',
            'error_description' => 'Unauthorized scope',
        ]));

        $response->assertRedirect();
        parse_str((string) parse_url((string) $response->headers->get('Location'), PHP_URL_QUERY), $query);

        $exchange = $this->postJson('/api/v1/oauth/exchange', ['code' => $query['code'] ?? '']);
        $exchange->assertStatus(422)
            ->assertJsonPath('data.status', 'error');
        $this->assertStringContainsString('user.info.basic', (string) $exchange->json('message'));
    }

    public function test_google_callback_surfaces_actionable_arabic_diagnostic_on_redirect_mismatch(): void
    {
        $state = app(OAuthHandoffService::class)->storeState([
            'flow' => 'google_login',
            'client' => 'web',
        ]);

        $response = $this->get(route('auth.google.callback', [
            'state' => $state,
            'error' => 'redirect_uri_mismatch',
            'error_description' => 'The redirect URI does not match.',
        ]));

        $response->assertRedirect();
        parse_str((string) parse_url((string) $response->headers->get('Location'), PHP_URL_QUERY), $query);

        $exchange = $this->postJson('/api/v1/oauth/exchange', ['code' => $query['code'] ?? '']);
        $exchange->assertStatus(422)
            ->assertJsonPath('data.status', 'error');
        $this->assertStringContainsString('Google Cloud Console', (string) $exchange->json('message'));
    }
}
