<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\FacebookAccount;
use App\Models\InstagramAccount;
use App\Models\Message;
use App\Models\MessageAttachment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Channels\MetaChannelService;
use App\Services\MetaOAuthService;
use App\Services\OAuthHandoffService;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MetaOAuthSystemTest extends TestCase
{
    use RefreshDatabase;

    protected User $owner;

    protected User $otherUser;

    protected Business $business;

    protected Business $otherBusiness;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('services.meta.app_id', 'test_app_id_999');
        Config::set('services.meta.client_id', 'test_app_id_999');
        Config::set('services.meta.app_secret', 'test_app_secret_888');
        Config::set('services.meta.client_secret', 'test_app_secret_888');
        Config::set('services.meta.redirect_uri', 'https://vertex.test/channels/meta/callback');
        Config::set('services.meta.scopes', null);

        $plan = Plan::create([
            'name' => 'Pro Business Plan',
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
            'name' => 'Owner Store',
        ]);

        $this->otherUser = User::factory()->create();
        Subscription::create([
            'user_id' => $this->otherUser->id,
            'plan_id' => $plan->id,
            'status' => 'active',
            'starts_at' => now(),
            'ends_at' => now()->addYear(),
        ]);

        $this->otherBusiness = Business::create([
            'user_id' => $this->otherUser->id,
            'name' => 'Other Store',
        ]);
    }

    public function test_redirect_to_meta_generates_state_and_redirects(): void
    {
        Sanctum::actingAs($this->owner, ['role:owner']);

        $response = $this->withHeaders(['X-Business-Id' => $this->business->id])
            ->postJson("/api/v1/businesses/{$this->business->id}/channels/meta/oauth-url", [
                'client' => 'web',
            ]);

        $response->assertOk()
            ->assertJsonStructure(['data' => ['url']]);
        $targetUrl = (string) $response->json('data.url');

        $this->assertStringContainsString('https://www.facebook.com/v21.0/dialog/oauth', $targetUrl);
        $this->assertStringContainsString('client_id=test_app_id_999', $targetUrl);
        $this->assertStringContainsString('auth_type=rerequest', $targetUrl);
        $this->assertStringContainsString('pages_messaging', $targetUrl);
        $this->assertStringContainsString('instagram_manage_messages', $targetUrl);
        $this->assertStringNotContainsString('pages_manage_posts', $targetUrl);
    }

    public function test_redirect_to_meta_unauthorized_user_forbidden(): void
    {
        Sanctum::actingAs($this->otherUser, ['role:owner']);

        $response = $this->postJson("/api/v1/businesses/{$this->business->id}/channels/meta/oauth-url");

        $response->assertStatus(403);
    }

    public function test_redirect_to_meta_missing_credentials_returns_422_with_error(): void
    {
        Config::set('services.meta.app_id', null);
        Config::set('services.meta.client_id', null);

        Sanctum::actingAs($this->owner, ['role:owner']);

        $response = $this->withHeaders(['X-Business-Id' => $this->business->id])
            ->postJson("/api/v1/businesses/{$this->business->id}/channels/meta/oauth-url");

        $response->assertStatus(422)
            ->assertJsonStructure(['message']);
    }

    public function test_callback_fails_when_state_mismatch(): void
    {
        $response = $this->get(route('meta.callback', [
            'state' => 'tampered_state_999',
            'code' => 'meta_code_abc',
        ]));

        $response->assertRedirect();
        $location = (string) $response->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        $this->postJson('/api/v1/oauth/exchange', ['code' => $query['code'] ?? ''])
            ->assertStatus(422)
            ->assertJsonPath('data.status', 'error');
    }

    public function test_callback_handles_user_cancellation_or_meta_error(): void
    {
        $state = app(OAuthHandoffService::class)->storeState([
            'flow' => 'meta_channel',
            'client' => 'web',
            'business_id' => $this->business->id,
            'actor_type' => User::class,
            'actor_id' => $this->owner->id,
        ]);

        $response = $this->get(route('meta.callback', [
            'state' => $state,
            'error' => 'access_denied',
            'error_description' => 'Permissions error occurred.',
        ]));

        $response->assertRedirect();
        $location = (string) $response->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        $this->postJson('/api/v1/oauth/exchange', ['code' => $query['code'] ?? ''])
            ->assertStatus(422)
            ->assertJsonPath('data.status', 'error');
    }

    public function test_callback_missing_code_redirects_with_error(): void
    {
        $state = app(OAuthHandoffService::class)->storeState([
            'flow' => 'meta_channel',
            'client' => 'web',
            'business_id' => $this->business->id,
            'actor_type' => User::class,
            'actor_id' => $this->owner->id,
        ]);

        $response = $this->get(route('meta.callback', [
            'state' => $state,
        ]));

        $response->assertRedirect();
        $location = (string) $response->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        $this->postJson('/api/v1/oauth/exchange', ['code' => $query['code'] ?? ''])
            ->assertStatus(422)
            ->assertJsonPath('data.status', 'error');
    }

    public function test_callback_executes_three_tier_token_exchange_and_caches_accounts(): void
    {
        $state = app(OAuthHandoffService::class)->storeState([
            'flow' => 'meta_channel',
            'client' => 'web',
            'business_id' => $this->business->id,
            'actor_type' => User::class,
            'actor_id' => $this->owner->id,
        ]);

        Http::fake([
            // 1. Code -> Short-lived token
            'https://graph.facebook.com/v21.0/oauth/access_token*code=auth_code_xyz*' => Http::response([
                'access_token' => 'short_token_111',
                'token_type' => 'bearer',
                'expires_in' => 3600,
            ], 200),

            // 2. Short-lived -> Long-lived token
            'https://graph.facebook.com/v21.0/oauth/access_token*grant_type=fb_exchange_token*' => Http::response([
                'access_token' => 'long_token_222',
                'token_type' => 'bearer',
                'expires_in' => 5184000,
            ], 200),

            // Profile info
            'https://graph.facebook.com/v21.0/me?*' => Http::response([
                'id' => 'admin_user_444',
                'name' => 'Owner Admin',
            ], 200),

            // 3. Long-lived token -> Accounts with permanent page token
            'https://graph.facebook.com/v21.0/me/accounts*' => Http::response([
                'data' => [
                    [
                        'id' => 'page_777',
                        'name' => 'Prime Electronics Page',
                        'category' => 'Electronics Store',
                        'access_token' => 'permanent_page_token_777',
                        'picture' => [
                            'data' => [
                                'url' => 'https://facebook.com/page777.jpg',
                            ],
                        ],
                        'instagram_business_account' => [
                            'id' => 'ig_biz_888',
                            'username' => 'prime_electronics_ig',
                            'profile_picture_url' => 'https://instagram.com/ig888.jpg',
                        ],
                    ],
                ],
            ], 200),
        ]);

        $response = $this->get(route('meta.callback', [
            'state' => $state,
            'code' => 'auth_code_xyz',
        ]));

        $response->assertRedirect();
        $location = (string) $response->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        $this->postJson('/api/v1/oauth/exchange', ['code' => $query['code'] ?? ''])
            ->assertOk()
            ->assertJsonPath('data.status', 'success')
            ->assertJsonPath('data.select_meta_asset', true);

        $accountsKey = MetaOAuthService::accountsCacheKey($this->owner, $this->business->id);
        $metaKey = MetaOAuthService::metaCacheKey($this->owner, $this->business->id);

        $cachedAccounts = Cache::get($accountsKey);
        $cachedMeta = Cache::get($metaKey);

        $this->assertEquals('admin_user_444', $cachedMeta['meta_user_id']);
        $this->assertNotEmpty($cachedAccounts);
        $this->assertEquals('page_777', $cachedAccounts[0]['id']);
        $this->assertEquals('permanent_page_token_777', $cachedAccounts[0]['access_token']);
    }

    public function test_callback_when_no_accounts_found_redirects_with_warning(): void
    {
        $state = app(OAuthHandoffService::class)->storeState([
            'flow' => 'meta_channel',
            'client' => 'web',
            'business_id' => $this->business->id,
            'actor_type' => User::class,
            'actor_id' => $this->owner->id,
        ]);

        Http::fake([
            'https://graph.facebook.com/v21.0/oauth/access_token*code=auth_code_xyz*' => Http::response([
                'access_token' => 'short_token_111',
            ], 200),
            'https://graph.facebook.com/v21.0/oauth/access_token*grant_type=fb_exchange_token*' => Http::response([
                'access_token' => 'long_token_222',
            ], 200),
            'https://graph.facebook.com/v21.0/me?*' => Http::response([
                'id' => 'admin_user_444',
            ], 200),
            'https://graph.facebook.com/v21.0/me/accounts*' => Http::response([
                'data' => [],
            ], 200),
        ]);

        $response = $this->get(route('meta.callback', [
            'state' => $state,
            'code' => 'auth_code_xyz',
        ]));

        $response->assertRedirect();
        $location = (string) $response->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        $this->postJson('/api/v1/oauth/exchange', ['code' => $query['code'] ?? ''])
            ->assertStatus(422)
            ->assertJsonPath('data.status', 'error');
    }

    public function test_persist_asset_validates_required_fields(): void
    {
        Sanctum::actingAs($this->owner, ['role:owner']);

        $response = $this->withHeaders(['X-Business-Id' => $this->business->id])
            ->postJson("/api/v1/businesses/{$this->business->id}/channels/meta/persist", []);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['page_id']);
    }

    public function test_persist_asset_unauthorized_user_forbidden(): void
    {
        Sanctum::actingAs($this->otherUser, ['role:owner']);

        $response = $this->postJson("/api/v1/businesses/{$this->business->id}/channels/meta/persist", [
            'page_id' => 'page_777',
        ]);

        $response->assertStatus(403);
    }

    public function test_persist_asset_session_expired_returns_422_error(): void
    {
        Cache::forget(MetaOAuthService::accountsCacheKey($this->owner, $this->business->id));
        Sanctum::actingAs($this->owner, ['role:owner']);

        $response = $this->withHeaders(['X-Business-Id' => $this->business->id])
            ->postJson("/api/v1/businesses/{$this->business->id}/channels/meta/persist", [
                'page_id' => 'page_777',
            ]);

        $response->assertStatus(422)
            ->assertJsonStructure(['message']);
    }

    public function test_persist_asset_selected_page_not_in_cache_returns_error(): void
    {
        Cache::put(MetaOAuthService::accountsCacheKey($this->owner, $this->business->id), [
            ['id' => 'other_page_555', 'name' => 'Other', 'access_token' => 'tok'],
        ], now()->addMinutes(10));
        Cache::put(MetaOAuthService::metaCacheKey($this->owner, $this->business->id), [
            'meta_user_id' => 'admin_123',
        ], now()->addMinutes(10));

        Sanctum::actingAs($this->owner, ['role:owner']);

        $response = $this->withHeaders(['X-Business-Id' => $this->business->id])
            ->postJson("/api/v1/businesses/{$this->business->id}/channels/meta/persist", [
                'page_id' => 'unauthorized_page_999',
            ]);

        $response->assertStatus(422)
            ->assertJsonStructure(['message']);
    }

    public function test_persist_asset_facebook_only(): void
    {
        $accountsKey = MetaOAuthService::accountsCacheKey($this->owner, $this->business->id);
        $metaKey = MetaOAuthService::metaCacheKey($this->owner, $this->business->id);

        Cache::put($accountsKey, [
            [
                'id' => 'page_100',
                'name' => 'Alpha Motors',
                'access_token' => 'permanent_page_token_alpha',
                'picture' => [
                    'data' => [
                        'url' => 'https://facebook.com/avatar_alpha.jpg',
                    ],
                ],
                'instagram_business_account' => [
                    'id' => 'ig_alpha',
                    'username' => 'alpha_motors_ig',
                ],
            ],
        ], now()->addMinutes(10));
        Cache::put($metaKey, [
            'meta_user_id' => 'meta_admin_alpha',
            'meta_token_expires_at' => now()->addDays(60)->toDateTimeString(),
            'meta_granted_scopes' => MetaOAuthService::SCOPES,
        ], now()->addMinutes(10));

        Http::fake([
            'https://graph.facebook.com/v21.0/page_100/subscribed_apps' => Http::response([
                'success' => true,
            ], 200),
        ]);

        Sanctum::actingAs($this->owner, ['role:owner']);

        $response = $this->withHeaders(['X-Business-Id' => $this->business->id])
            ->postJson("/api/v1/businesses/{$this->business->id}/channels/meta/persist", [
                'page_id' => 'page_100',
                'connect_instagram' => false,
            ]);

        $response->assertOk()
            ->assertJsonStructure(['data' => ['facebook'], 'message']);

        // Check FacebookAccount persisted
        $this->assertDatabaseHas('facebook_accounts', [
            'business_id' => $this->business->id,
            'page_id' => 'page_100',
            'page_name' => 'Alpha Motors',
            'meta_user_id' => 'meta_admin_alpha',
            'token_type' => 'oauth',
            'avatar_url' => 'https://facebook.com/avatar_alpha.jpg',
            'status' => 'connected',
        ]);

        // Instagram should not be connected
        $this->assertDatabaseMissing('instagram_accounts', [
            'business_id' => $this->business->id,
        ]);

        // Temporary cache data cleared
        $this->assertNull(Cache::get($accountsKey));
        $this->assertNull(Cache::get($metaKey));
    }

    public function test_persist_asset_facebook_and_instagram_connected(): void
    {
        $accountsKey = MetaOAuthService::accountsCacheKey($this->owner, $this->business->id);
        $metaKey = MetaOAuthService::metaCacheKey($this->owner, $this->business->id);

        Cache::put($accountsKey, [
            [
                'id' => 'page_200',
                'name' => 'Omega Watches',
                'access_token' => 'permanent_token_omega',
                'picture' => [
                    'data' => [
                        'url' => 'https://facebook.com/omega_page.jpg',
                    ],
                ],
                'instagram_business_account' => [
                    'id' => 'ig_omega_watch',
                    'username' => 'omega_official',
                    'profile_picture_url' => 'https://instagram.com/omega_ig.jpg',
                ],
            ],
        ], now()->addMinutes(10));
        Cache::put($metaKey, [
            'meta_user_id' => 'meta_admin_omega',
            'meta_token_expires_at' => now()->addDays(60)->toDateTimeString(),
            'meta_granted_scopes' => MetaOAuthService::SCOPES,
        ], now()->addMinutes(10));

        Http::fake([
            'https://graph.facebook.com/v21.0/page_200/subscribed_apps' => Http::response([
                'success' => true,
            ], 200),
        ]);

        Sanctum::actingAs($this->owner, ['role:owner']);

        $response = $this->withHeaders(['X-Business-Id' => $this->business->id])
            ->postJson("/api/v1/businesses/{$this->business->id}/channels/meta/persist", [
                'page_id' => 'page_200',
                'connect_instagram' => true,
            ]);

        $response->assertOk()
            ->assertJsonStructure(['data' => ['facebook', 'instagram'], 'message']);

        // Facebook page connected
        $this->assertDatabaseHas('facebook_accounts', [
            'business_id' => $this->business->id,
            'page_id' => 'page_200',
            'page_name' => 'Omega Watches',
            'meta_user_id' => 'meta_admin_omega',
            'token_type' => 'oauth',
            'avatar_url' => 'https://facebook.com/omega_page.jpg',
            'status' => 'connected',
        ]);

        // Instagram connected with permanent page token
        $this->assertDatabaseHas('instagram_accounts', [
            'business_id' => $this->business->id,
            'instagram_business_id' => 'ig_omega_watch',
            'username' => 'omega_official',
            'meta_user_id' => 'meta_admin_omega',
            'linked_facebook_page_id' => 'page_200',
            'token_type' => 'oauth',
            'avatar_url' => 'https://instagram.com/omega_ig.jpg',
            'status' => 'connected',
        ]);

        $fbAccount = FacebookAccount::withoutGlobalScopes()->where('business_id', $this->business->id)->first();
        $igAccount = InstagramAccount::withoutGlobalScopes()->where('business_id', $this->business->id)->first();

        // Must share the exact same permanent access token
        $this->assertEquals('permanent_token_omega', $fbAccount->page_access_token);
        $this->assertEquals('permanent_token_omega', $igAccount->access_token);
    }

    public function test_disconnect_channel_facebook_only(): void
    {
        FacebookAccount::create([
            'business_id' => $this->business->id,
            'page_id' => 'fb_123',
            'page_name' => 'Test FB',
            'page_access_token' => 'tok',
        ]);

        InstagramAccount::create([
            'business_id' => $this->business->id,
            'instagram_business_id' => 'ig_123',
            'username' => 'test_ig',
            'access_token' => 'tok',
        ]);

        Sanctum::actingAs($this->owner, ['role:owner']);

        $res = $this->withHeaders(['X-Business-Id' => $this->business->id])
            ->deleteJson("/api/v1/businesses/{$this->business->id}/channels/meta/facebook");

        $res->assertOk();
        $this->assertDatabaseMissing('facebook_accounts', ['business_id' => $this->business->id]);
        $this->assertDatabaseHas('instagram_accounts', ['business_id' => $this->business->id]);
    }

    public function test_disconnect_channel_both(): void
    {
        FacebookAccount::create([
            'business_id' => $this->business->id,
            'page_id' => 'fb_123',
            'page_name' => 'Test FB',
            'page_access_token' => 'tok',
        ]);

        InstagramAccount::create([
            'business_id' => $this->business->id,
            'instagram_business_id' => 'ig_123',
            'username' => 'test_ig',
            'access_token' => 'tok',
        ]);

        Sanctum::actingAs($this->owner, ['role:owner']);

        $res = $this->withHeaders(['X-Business-Id' => $this->business->id])
            ->deleteJson("/api/v1/businesses/{$this->business->id}/channels/meta/both");

        $res->assertOk();
        $this->assertDatabaseMissing('facebook_accounts', ['business_id' => $this->business->id]);
        $this->assertDatabaseMissing('instagram_accounts', ['business_id' => $this->business->id]);
    }

    public function test_compliance_data_deletion_endpoint_csrf_exempt_and_purges_tokens(): void
    {
        FacebookAccount::create([
            'business_id' => $this->business->id,
            'page_id' => 'fb_del_1',
            'page_name' => 'Del Page',
            'meta_user_id' => 'meta_target_user_777',
            'page_access_token' => 'secret_token_to_purge',
        ]);

        InstagramAccount::create([
            'business_id' => $this->business->id,
            'instagram_business_id' => 'ig_del_1',
            'meta_user_id' => 'meta_target_user_777',
            'access_token' => 'secret_token_to_purge',
        ]);

        $secret = 'test_app_secret_888';
        $payload = [
            'user_id' => 'meta_target_user_777',
            'algorithm' => 'HMAC-SHA256',
        ];

        $encodedPayload = strtr(rtrim(base64_encode(json_encode($payload)), '='), '+/', '-_');
        $rawSig = hash_hmac('sha256', $encodedPayload, $secret, true);
        $encodedSig = strtr(rtrim(base64_encode($rawSig), '='), '+/', '-_');
        $signedRequest = $encodedSig.'.'.$encodedPayload;

        $response = $this->postJson(route('meta.data-deletion'), [
            'signed_request' => $signedRequest,
        ]);

        $response->assertOk();
        $response->assertJsonStructure(['url', 'confirmation_code']);

        // Accounts must be purged
        $this->assertDatabaseMissing('facebook_accounts', ['meta_user_id' => 'meta_target_user_777']);
        $this->assertDatabaseMissing('instagram_accounts', ['meta_user_id' => 'meta_target_user_777']);

        // Test status confirmation endpoint
        $statusUrl = $response->json('url');
        $statusRes = $this->getJson($statusUrl);
        $statusRes->assertOk();
        $statusRes->assertJson(['status' => 'completed']);
    }

    public function test_compliance_data_deletion_invalid_signature_rejected(): void
    {
        $signedRequest = 'invalid_sig.invalid_payload';

        $response = $this->postJson(route('meta.data-deletion'), [
            'signed_request' => $signedRequest,
        ]);

        $response->assertStatus(403);
    }

    public function test_webhook_security_hardening_missing_signature_rejected(): void
    {
        $response = $this->post(route('webhooks.meta', $this->business->id), [
            'object' => 'page',
        ]);

        $response->assertStatus(403);
    }

    public function test_webhook_security_hardening_invalid_signature_rejected(): void
    {
        $response = $this->withHeaders([
            'X-Hub-Signature-256' => 'sha256=invalid_hash_value_123',
        ])->post(route('webhooks.meta', $this->business->id), [
            'object' => 'page',
        ]);

        $response->assertStatus(403);
    }

    public function test_webhook_security_hardening_valid_signature_accepted(): void
    {
        FacebookAccount::create([
            'business_id' => $this->business->id,
            'page_id' => '100200300',
            'page_name' => 'Security Test Page',
            'page_access_token' => 'EAATokenSec',
            'status' => 'connected',
        ]);

        $payload = json_encode([
            'object' => 'page',
            'entry' => [
                [
                    'id' => '100200300',
                    'time' => 1728000000000,
                    'messaging' => [
                        [
                            'sender' => ['id' => 'psid_user_security'],
                            'recipient' => ['id' => '100200300'],
                            'message' => [
                                'mid' => 'mid.sec_msg_1',
                                'text' => 'Hello security check',
                            ],
                        ],
                    ],
                ],
            ],
        ]);

        $expectedSig = hash_hmac('sha256', $payload, 'test_app_secret_888');

        $response = $this->call(
            'POST',
            route('webhooks.meta', $this->business->id),
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.$expectedSig,
            ],
            $payload
        );

        $response->assertOk();
    }

    public function test_tenant_scoping_and_isolation(): void
    {
        // Business 1 connects Facebook
        FacebookAccount::create([
            'business_id' => $this->business->id,
            'page_id' => 'page_tenant_1',
            'page_name' => 'Tenant 1 Page',
            'page_access_token' => 'tok_1',
        ]);

        // Business 2 connects Facebook
        FacebookAccount::create([
            'business_id' => $this->otherBusiness->id,
            'page_id' => 'page_tenant_2',
            'page_name' => 'Tenant 2 Page',
            'page_access_token' => 'tok_2',
        ]);

        // Tenant 1 acting as owner 1 tries to disconnect Tenant 2's channel
        Sanctum::actingAs($this->owner, ['role:owner']);

        $res = $this->deleteJson("/api/v1/businesses/{$this->otherBusiness->id}/channels/meta/facebook");

        $res->assertStatus(403);

        // Tenant 2's Facebook account remains intact
        $this->assertDatabaseHas('facebook_accounts', [
            'business_id' => $this->otherBusiness->id,
            'page_id' => 'page_tenant_2',
        ]);

        // BelongsToBusiness global scope when TenantContext is active
        app(TenantContext::class)->set($this->business->id);
        $scopedAccount = FacebookAccount::first();
        $this->assertEquals('page_tenant_1', $scopedAccount->page_id);

        app(TenantContext::class)->set($this->otherBusiness->id);
        $scopedAccount2 = FacebookAccount::first();
        $this->assertEquals('page_tenant_2', $scopedAccount2->page_id);
    }

    public function test_persist_asset_returns_warning_when_webhook_subscription_fails(): void
    {
        $accountsKey = MetaOAuthService::accountsCacheKey($this->owner, $this->business->id);
        $metaKey = MetaOAuthService::metaCacheKey($this->owner, $this->business->id);

        Cache::put($accountsKey, [
            [
                'id' => 'page_warn_300',
                'name' => 'Warn Page',
                'access_token' => 'perm_token_warn',
            ],
        ], now()->addMinutes(10));
        Cache::put($metaKey, [
            'meta_user_id' => 'meta_warn_user',
        ], now()->addMinutes(10));

        Http::fake([
            'https://graph.facebook.com/v21.0/page_warn_300/subscribed_apps' => Http::response([
                'error' => ['message' => 'Missing pages_manage_metadata permission'],
            ], 403),
        ]);

        Sanctum::actingAs($this->owner, ['role:owner']);

        $response = $this->withHeaders(['X-Business-Id' => $this->business->id])
            ->postJson("/api/v1/businesses/{$this->business->id}/channels/meta/persist", [
                'page_id' => 'page_warn_300',
                'connect_instagram' => false,
            ]);

        $response->assertOk()
            ->assertJsonPath('message', 'تم ربط الصفحة، لكن فشل الاشتراك التلقائي في الـ Webhook. تحقق من صلاحيات تطبيق Meta.');

        $this->assertDatabaseHas('facebook_accounts', [
            'business_id' => $this->business->id,
            'page_id' => 'page_warn_300',
            'status' => 'connected',
        ]);
    }

    public function test_instagram_outbound_uses_linked_page_id_bearer_token_and_handles_24h_window_error(): void
    {
        InstagramAccount::create([
            'business_id' => $this->business->id,
            'instagram_business_id' => 'ig_900',
            'username' => 'ig_store',
            'linked_facebook_page_id' => 'fb_page_900',
            'access_token' => 'secret_ig_bearer_token',
            'status' => 'connected',
        ]);

        $contact = Contact::create([
            'business_id' => $this->business->id,
            'platform' => 'instagram',
            'platform_sender_id' => 'igsid_555',
            'name' => 'IG Customer',
        ]);

        $conversation = Conversation::create([
            'business_id' => $this->business->id,
            'contact_id' => $contact->id,
            'platform' => 'instagram',
            'status' => 'open',
            'last_message_at' => now(),
        ]);

        $message = Message::create([
            'conversation_id' => $conversation->id,
            'sender_type' => 'agent',
            'type' => 'text',
            'body' => 'مرحباً بك في متجرنا',
            'status' => 'pending',
        ]);

        Http::fake([
            'https://graph.facebook.com/v21.0/fb_page_900/messages' => Http::response([
                'error' => [
                    'message' => 'This message is sent outside of allowed window.',
                    'code' => 10,
                    'error_subcode' => 2018278,
                ],
            ], 400),
        ]);

        $result = app(MetaChannelService::class)->sendMessage($conversation, $message);

        $this->assertEquals('failed', $result['status']);
        $this->assertStringContainsString('24 ساعة', $result['error']);

        $message->refresh();
        $this->assertEquals('failed', $message->status);
        $this->assertStringContainsString('24 ساعة', $message->metadata['error']);

        Http::assertSent(function (HttpClientRequest $req) {
            return $req->url() === 'https://graph.facebook.com/v21.0/fb_page_900/messages'
                && $req->hasHeader('Authorization', 'Bearer secret_ig_bearer_token')
                && ! str_contains($req->url(), 'access_token=');
        });
    }

    public function test_facebook_outbound_supports_media_attachment_and_bearer_auth(): void
    {
        FacebookAccount::create([
            'business_id' => $this->business->id,
            'page_id' => 'fb_page_media_1',
            'page_name' => 'Media Page',
            'page_access_token' => 'secret_fb_bearer_token',
            'status' => 'connected',
        ]);

        $contact = Contact::create([
            'business_id' => $this->business->id,
            'platform' => 'facebook',
            'platform_sender_id' => 'psid_media_1',
            'name' => 'FB Customer',
        ]);

        $conversation = Conversation::create([
            'business_id' => $this->business->id,
            'contact_id' => $contact->id,
            'platform' => 'facebook',
            'status' => 'open',
            'last_message_at' => now(),
        ]);

        $message = Message::create([
            'conversation_id' => $conversation->id,
            'sender_type' => 'agent',
            'type' => 'image',
            'body' => '[صورة]',
            'status' => 'pending',
        ]);

        MessageAttachment::create([
            'message_id' => $message->id,
            'file_path' => 'https://cdn.vertex.test/product.jpg',
            'file_type' => 'image',
            'file_name' => 'product.jpg',
        ]);

        Http::fake([
            'https://graph.facebook.com/v21.0/me/messages' => Http::response([
                'message_id' => 'mid.out_media_1',
            ], 200),
        ]);

        $result = app(MetaChannelService::class)->sendMessage($conversation, $message);

        $this->assertEquals('delivered', $result['status']);
        $this->assertEquals('mid.out_media_1', $result['platform_message_id']);

        Http::assertSent(function (HttpClientRequest $req) {
            return $req->url() === 'https://graph.facebook.com/v21.0/me/messages'
                && $req->hasHeader('Authorization', 'Bearer secret_fb_bearer_token')
                && data_get($req->data(), 'message.attachment.type') === 'image'
                && data_get($req->data(), 'message.attachment.payload.url') === 'https://cdn.vertex.test/product.jpg';
        });
    }

    public function test_verify_webhook_uses_system_setting_and_fails_when_unconfigured(): void
    {
        $service = app(MetaChannelService::class);
        Config::set('services.meta.verify_token', null);
        Config::set('services.meta.webhook_verify_token', null);

        $reqMissing = Request::create('/webhooks/meta', 'GET', [
            'hub_mode' => 'subscribe',
            'hub_verify_token' => 'any_token',
            'hub_challenge' => 'challenge_123',
        ]);
        $this->assertNull($service->verifyWebhook(null, $reqMissing));

        SystemSetting::set('meta_webhook_verify_token', 'configured_global_verify_tok', 'meta');

        $reqValid = Request::create('/webhooks/meta', 'GET', [
            'hub_mode' => 'subscribe',
            'hub_verify_token' => 'configured_global_verify_tok',
            'hub_challenge' => 'challenge_999',
        ]);
        $this->assertEquals('challenge_999', $service->verifyWebhook(null, $reqValid));
    }
}
