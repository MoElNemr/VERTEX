<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\SystemSetting;
use App\Models\TiktokAccount;
use App\Models\User;
use App\Services\Channels\TikTokChannelService;
use App\Services\OAuthHandoffService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TikTokIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected Business $business;

    protected string $clientKey = 'test_tiktok_client_key';

    protected string $clientSecret = 'test_tiktok_client_secret_xyz123';

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('services.tiktok.client_key', $this->clientKey);
        Config::set('services.tiktok.client_secret', $this->clientSecret);
        Config::set('services.tiktok.redirect_uri', 'https://vertex.test/channels/tiktok/callback');

        $this->user = User::factory()->create();
        $this->business = Business::create([
            'user_id' => $this->user->id,
            'name' => 'TikTok Test Boutique',
        ]);
    }

    public function test_tiktok_oauth_redirect_generates_valid_authorization_url(): void
    {
        Sanctum::actingAs($this->user, ['role:owner']);

        $response = $this->withHeaders(['X-Business-Id' => $this->business->id])
            ->postJson("/api/v1/businesses/{$this->business->id}/channels/tiktok/oauth-url", [
                'client' => 'web',
            ]);

        $response->assertOk()
            ->assertJsonStructure(['data' => ['url']]);
        $targetUrl = (string) $response->json('data.url');

        $this->assertStringContainsString('https://www.tiktok.com/v2/auth/authorize/', $targetUrl);
        $this->assertStringContainsString('client_key='.$this->clientKey, $targetUrl);
        $this->assertStringContainsString('response_type=code', $targetUrl);
        $this->assertStringContainsString('code_challenge=', $targetUrl);
        $this->assertStringContainsString('code_challenge_method=S256', $targetUrl);
        $this->assertStringContainsString('user.info.basic', $targetUrl);
        $this->assertStringNotContainsString('user.info.profile', $targetUrl);
        $this->assertStringNotContainsString('comment.list', $targetUrl);
        $this->assertStringNotContainsString('im.chat', $targetUrl);
    }

    public function test_tiktok_oauth_redirect_missing_client_key_returns_422(): void
    {
        Config::set('services.tiktok.client_key', null);
        Sanctum::actingAs($this->user, ['role:owner']);

        $response = $this->withHeaders(['X-Business-Id' => $this->business->id])
            ->postJson("/api/v1/businesses/{$this->business->id}/channels/tiktok/oauth-url");

        $response->assertStatus(422)
            ->assertJsonStructure(['message']);
    }

    public function test_tiktok_oauth_supports_superadmin_extra_scopes(): void
    {
        SystemSetting::set('tiktok_scopes', 'im.chat,comment.list', 'tiktok');
        Sanctum::actingAs($this->user, ['role:owner']);

        $response = $this->withHeaders(['X-Business-Id' => $this->business->id])
            ->postJson("/api/v1/businesses/{$this->business->id}/channels/tiktok/oauth-url");

        $response->assertOk();
        $targetUrl = (string) $response->json('data.url');

        $this->assertStringContainsString('user.info.basic', $targetUrl);
        $this->assertStringContainsString('im.chat', $targetUrl);
        $this->assertStringContainsString('comment.list', $targetUrl);
    }

    public function test_tiktok_oauth_callback_exchanges_code_with_pkce_and_works_for_non_paid_accounts(): void
    {
        Http::fake([
            'https://open.tiktokapis.com/v2/oauth/token/' => Http::response([
                'data' => [
                    'access_token' => 'act_tiktok_sample_access_token_123',
                    'refresh_token' => 'rft_tiktok_sample_refresh_token_456',
                    'open_id' => 'tiktok_user_open_id_999',
                    'expires_in' => 86400,
                    'refresh_expires_in' => 31536000,
                    'scope' => 'user.info.basic,user.info.profile',
                ],
                'error' => ['code' => 'ok', 'message' => ''],
            ], 200),
            'https://open.tiktokapis.com/v2/user/info/*' => Http::sequence()
                ->push([
                    'error' => ['code' => 'scope_not_authorized', 'message' => 'username scope missing'],
                ], 403)
                ->push([
                    'data' => [
                        'user' => [
                            'open_id' => 'tiktok_user_open_id_999',
                            'avatar_url' => 'https://p16.tiktokcdn.com/avatar.jpg',
                            'display_name' => 'Boutique Official',
                        ],
                    ],
                    'error' => ['code' => 'ok', 'message' => ''],
                ], 200),
        ]);

        $verifier = 'test_pkce_code_verifier_abcdefghijklmnopqrstuvwxyz0123456789ABCD';
        $state = app(OAuthHandoffService::class)->storeState([
            'flow' => 'tiktok_channel',
            'client' => 'web',
            'business_id' => $this->business->id,
            'actor_type' => User::class,
            'actor_id' => $this->user->id,
            'code_verifier' => $verifier,
        ]);

        // User has NO active subscription (non-paid/expired trial) - callback must still succeed
        $response = $this->get(route('tiktok.callback')."?code=valid_auth_code&state={$state}");

        $response->assertRedirect();
        $location = (string) $response->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        $this->postJson('/api/v1/oauth/exchange', ['code' => $query['code'] ?? ''])
            ->assertOk()
            ->assertJsonPath('data.status', 'success')
            ->assertJsonPath('data.business_id', $this->business->id);

        Http::assertSent(function (HttpClientRequest $req) use ($verifier) {
            return $req->url() === 'https://open.tiktokapis.com/v2/oauth/token/'
                && ($req->data()['code_verifier'] ?? null) === $verifier;
        });

        $this->assertDatabaseHas('tiktok_accounts', [
            'business_id' => $this->business->id,
            'open_id' => 'tiktok_user_open_id_999',
            'union_id' => null,
            'display_name' => 'Boutique Official',
            'status' => 'connected',
        ]);

        $account = TiktokAccount::where('business_id', $this->business->id)->first();
        $this->assertNull($account->union_id);
        $this->assertEquals('act_tiktok_sample_access_token_123', $account->access_token);
        $this->assertEquals('rft_tiktok_sample_refresh_token_456', $account->refresh_token);
    }

    public function test_tiktok_disconnect_removes_account(): void
    {
        TiktokAccount::create([
            'business_id' => $this->business->id,
            'open_id' => 'open_123',
            'username' => 'to_disconnect',
            'access_token' => 'token_xyz',
            'status' => 'connected',
        ]);

        Sanctum::actingAs($this->user, ['role:owner']);

        $response = $this->withHeaders(['X-Business-Id' => $this->business->id])
            ->deleteJson("/api/v1/businesses/{$this->business->id}/channels/tiktok");

        $response->assertOk();
        $this->assertDatabaseMissing('tiktok_accounts', [
            'business_id' => $this->business->id,
        ]);
    }

    public function test_tiktok_webhook_verifies_valid_signature_and_rejects_invalid(): void
    {
        $payload = [
            'event' => 'ping',
            'timestamp' => time(),
        ];
        $rawBody = json_encode($payload);
        $timestamp = (string) time();

        // 1. Invalid signature
        $invalidSigHeader = "t={$timestamp},s=invalid_fake_signature";
        $invalidResponse = $this->call(
            'POST',
            route('webhooks.tiktok'),
            [],
            [],
            [],
            [
                'HTTP_TikTok-Signature' => $invalidSigHeader,
                'CONTENT_TYPE' => 'application/json',
            ],
            $rawBody
        );

        $invalidResponse->assertStatus(401);

        // 2. Valid signature
        $messageToSign = $timestamp.'.'.$rawBody;
        $validHash = hash_hmac('sha256', $messageToSign, $this->clientSecret);
        $validSigHeader = "t={$timestamp},s={$validHash}";

        $validResponse = $this->call(
            'POST',
            route('webhooks.tiktok'),
            [],
            [],
            [],
            [
                'HTTP_TikTok-Signature' => $validSigHeader,
                'CONTENT_TYPE' => 'application/json',
            ],
            $rawBody
        );

        $validResponse->assertOk();
    }

    public function test_tiktok_webhook_processes_inbound_direct_message(): void
    {
        $account = TiktokAccount::create([
            'business_id' => $this->business->id,
            'open_id' => 'tiktok_bot_account_open_id',
            'username' => 'official_store',
            'access_token' => 'token_valid',
            'status' => 'connected',
        ]);

        $payload = [
            'event' => 'im.direct_message',
            'user_open_id' => 'tiktok_bot_account_open_id',
            'data' => [
                'from_user_id' => 'customer_tiktok_user_555',
                'to_user_id' => 'tiktok_bot_account_open_id',
                'conversation_id' => 'conv_tiktok_999',
                'message_id' => 'msg_tiktok_111',
                'type' => 'text',
                'content' => json_encode(['text' => 'مرحباً، ما هي أوقات العمل لديكم؟']),
                'create_time' => time(),
            ],
        ];

        $rawBody = json_encode($payload);
        $timestamp = (string) time();
        $messageToSign = $timestamp.'.'.$rawBody;
        $validHash = hash_hmac('sha256', $messageToSign, $this->clientSecret);

        $response = $this->call(
            'POST',
            route('webhooks.tiktok'),
            [],
            [],
            [],
            [
                'HTTP_TikTok-Signature' => "t={$timestamp},s={$validHash}",
                'CONTENT_TYPE' => 'application/json',
            ],
            $rawBody
        );

        $response->assertOk();

        // Assert contact created
        $this->assertDatabaseHas('contacts', [
            'business_id' => $this->business->id,
            'platform' => 'tiktok',
            'platform_sender_id' => 'customer_tiktok_user_555',
        ]);

        // Assert conversation created
        $this->assertDatabaseHas('conversations', [
            'business_id' => $this->business->id,
            'platform' => 'tiktok',
        ]);

        // Assert message persisted
        $this->assertDatabaseHas('messages', [
            'sender_type' => 'contact',
            'body' => 'مرحباً، ما هي أوقات العمل لديكم؟',
            'platform_message_id' => 'msg_tiktok_111',
        ]);
    }

    public function test_tiktok_webhook_handles_verification_challenge(): void
    {
        $payload = ['challenge' => 'tiktok_verify_challenge_777'];
        $rawBody = json_encode($payload);
        $timestamp = (string) time();
        $validHash = hash_hmac('sha256', $timestamp.'.'.$rawBody, $this->clientSecret);

        $response = $this->call(
            'POST',
            route('webhooks.tiktok'),
            [],
            [],
            [],
            [
                'HTTP_TikTok-Signature' => "t={$timestamp},s={$validHash}",
                'CONTENT_TYPE' => 'application/json',
            ],
            $rawBody
        );

        $response->assertOk();
        $response->assertExactJson(['challenge' => 'tiktok_verify_challenge_777']);
    }

    public function test_tiktok_send_message_does_not_mutate_token_expiry_and_marks_failed_without_mock_mode(): void
    {
        $expiresAt = Carbon::now()->addMinutes(10);
        $account = TiktokAccount::create([
            'business_id' => $this->business->id,
            'open_id' => 'tt_open_nomock',
            'access_token' => 'valid_tok',
            'refresh_token' => 'valid_refresh',
            'token_expires_at' => $expiresAt,
            'status' => 'connected',
        ]);

        $contact = Contact::create([
            'business_id' => $this->business->id,
            'platform' => 'tiktok',
            'platform_sender_id' => 'tt_cust_1',
            'name' => 'TT Customer',
        ]);

        $conversation = Conversation::create([
            'business_id' => $this->business->id,
            'contact_id' => $contact->id,
            'platform' => 'tiktok',
            'status' => 'open',
            'last_message_at' => now(),
        ]);

        $message = Message::create([
            'conversation_id' => $conversation->id,
            'sender_type' => 'agent',
            'type' => 'text',
            'body' => 'Test message',
            'status' => 'pending',
        ]);

        Config::set('services.channel_mock_mode', false);
        Http::fake([
            'https://open.tiktokapis.com/v2/business/im/message/send/' => Http::response([
                'message' => 'Permission denied',
            ], 403),
        ]);

        $result = app(TikTokChannelService::class)->sendMessage($conversation, $message);

        $this->assertEquals('failed', $result['status']);
        $this->assertEquals('failed', $message->fresh()->status);
        $this->assertEquals($expiresAt->timestamp, $account->token_expires_at->timestamp);
    }

    public function test_tiktok_refresh_failure_marks_account_disconnected(): void
    {
        $account = TiktokAccount::create([
            'business_id' => $this->business->id,
            'open_id' => 'tt_open_expired',
            'access_token' => 'expired_tok',
            'refresh_token' => 'invalid_refresh_tok',
            'token_expires_at' => Carbon::now()->subMinute(),
            'status' => 'connected',
        ]);

        $contact = Contact::create([
            'business_id' => $this->business->id,
            'platform' => 'tiktok',
            'platform_sender_id' => 'tt_cust_2',
            'name' => 'TT Customer 2',
        ]);

        $conversation = Conversation::create([
            'business_id' => $this->business->id,
            'contact_id' => $contact->id,
            'platform' => 'tiktok',
            'status' => 'open',
            'last_message_at' => now(),
        ]);

        $message = Message::create([
            'conversation_id' => $conversation->id,
            'sender_type' => 'agent',
            'type' => 'text',
            'body' => 'Hello',
            'status' => 'pending',
        ]);

        Http::fake([
            'https://open.tiktokapis.com/v2/oauth/token/' => Http::response([
                'error' => 'invalid_grant',
                'error_description' => 'Refresh token expired',
            ], 400),
        ]);

        $result = app(TikTokChannelService::class)->sendMessage($conversation, $message);

        $this->assertEquals('failed', $result['status']);
        $this->assertEquals('disconnected', $account->fresh()->status);
        $this->assertEquals('failed', $message->fresh()->status);
    }
}
