<?php

namespace Tests\Feature\Webhooks;

use App\Models\Business;
use App\Models\FacebookAccount;
use App\Models\InstagramAccount;
use App\Models\TeamMember;
use App\Models\TelegramAccount;
use App\Models\User;
use App\Models\WhatsappAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ChannelWebhooksTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected Business $business;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->business = Business::create([
            'user_id' => $this->user->id,
            'name' => 'Test Business Hub',
        ]);

        config([
            'services.whatsapp.api_key' => 'wa_test_webhook_key_555',
            'services.meta.app_secret' => 'meta_test_webhook_secret_777',
        ]);
    }

    public function test_telegram_webhook_creates_contact_conversation_and_message(): void
    {
        TelegramAccount::create([
            'business_id' => $this->business->id,
            'bot_username' => 'TestBot',
            'bot_token' => '123456:ABC-DEF1234ghIkl-zyx57W2v1u123ew11',
            'webhook_secret' => 'tele_secret_xyz',
            'status' => 'connected',
        ]);

        $payload = [
            'update_id' => 987654,
            'message' => [
                'message_id' => 456,
                'from' => [
                    'id' => 99887766,
                    'first_name' => 'Omar',
                    'last_name' => 'El-Alfy',
                    'username' => 'omarelalfy',
                ],
                'chat' => [
                    'id' => 99887766,
                    'type' => 'private',
                ],
                'text' => 'مرحباً، هل يتوفر شحن للإسكندرية؟',
                'date' => time(),
            ],
        ];

        $response = $this->withHeaders([
            'X-Telegram-Bot-Api-Secret-Token' => 'tele_secret_xyz',
        ])->postJson(route('webhooks.telegram', $this->business->id), $payload);

        $response->assertOk();
        $response->assertJson(['status' => 'success']);

        $this->assertDatabaseHas('contacts', [
            'business_id' => $this->business->id,
            'platform' => 'telegram',
            'platform_sender_id' => '99887766',
            'name' => 'Omar El-Alfy',
        ]);

        $this->assertDatabaseHas('conversations', [
            'business_id' => $this->business->id,
            'platform' => 'telegram',
            'unread_count' => 1,
        ]);

        $this->assertDatabaseHas('messages', [
            'sender_type' => 'contact',
            'body' => 'مرحباً، هل يتوفر شحن للإسكندرية؟',
            'platform_message_id' => '456',
        ]);
    }

    public function test_telegram_webhook_rejects_missing_or_invalid_secret(): void
    {
        TelegramAccount::create([
            'business_id' => $this->business->id,
            'bot_username' => 'TestBot',
            'bot_token' => '123456:ABC-DEF1234ghIkl-zyx57W2v1u123ew11',
            'webhook_secret' => 'correct_secret',
            'status' => 'connected',
        ]);

        $payload = [
            'update_id' => 987654,
            'message' => [
                'message_id' => 456,
                'from' => ['id' => 99887766, 'first_name' => 'Omar'],
                'chat' => ['id' => 99887766, 'type' => 'private'],
                'text' => 'مرحبا',
            ],
        ];

        // Missing header -> 403
        $this->postJson(route('webhooks.telegram', $this->business->id), $payload)->assertStatus(403);

        // Invalid secret -> 403
        $this->withHeaders(['X-Telegram-Bot-Api-Secret-Token' => 'wrong_secret'])
            ->postJson(route('webhooks.telegram', $this->business->id), $payload)
            ->assertStatus(403);
    }

    public function test_telegram_webhook_rejects_business_without_telegram_account(): void
    {
        $this->withHeaders(['X-Telegram-Bot-Api-Secret-Token' => 'any_secret'])
            ->postJson(route('webhooks.telegram', $this->business->id), [
                'update_id' => 1,
                'message' => [
                    'message_id' => 1,
                    'from' => ['id' => 5, 'first_name' => 'Omar'],
                    'chat' => ['id' => 5, 'type' => 'private'],
                    'text' => 'hello',
                ],
            ])
            ->assertStatus(403);

        $this->assertDatabaseCount('messages', 0);
    }

    public function test_meta_webhook_rejects_requests_when_app_secret_is_not_configured(): void
    {
        config(['services.meta.app_secret' => null]);

        $body = json_encode(['object' => 'page']);

        $this->call('POST', route('webhooks.meta', $this->business->id), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, ''),
        ], $body)->assertStatus(403);
    }

    public function test_whatsapp_webhook_rejects_wrong_secret(): void
    {
        $this->withHeaders(['x-api-key' => 'wrong_key'])
            ->postJson(route('webhooks.whatsapp', $this->business->id), [
                'event' => 'connection.update',
                'data' => ['session_id' => 'session_'.$this->business->id, 'status' => 'qr', 'qr_code' => '2@attacker_qr'],
            ])
            ->assertStatus(403);
    }

    public function test_whatsapp_webhook_rejects_requests_when_secret_is_not_configured(): void
    {
        config(['services.whatsapp.api_key' => null, 'services.whatsapp.webhook_secret' => null]);

        $this->postJson(route('webhooks.whatsapp', $this->business->id), [
            'event' => 'connection.update',
            'data' => ['session_id' => 'session_'.$this->business->id, 'status' => 'qr', 'qr_code' => '2@attacker_qr'],
        ])->assertStatus(403);
    }

    public function test_meta_webhook_verification_returns_challenge(): void
    {
        $challenge = 'random_challenge_code_123456';

        $response = $this->get(route('webhooks.meta.verify', [
            'business' => $this->business->id,
            'hub_mode' => 'subscribe',
            'hub_verify_token' => 'vertex_meta_token_'.$this->business->id,
            'hub_challenge' => $challenge,
        ]));

        $response->assertOk();
        $this->assertEquals($challenge, $response->getContent());
    }

    public function test_meta_facebook_webhook_creates_message(): void
    {
        FacebookAccount::create([
            'business_id' => $this->business->id,
            'page_id' => '100200300',
            'page_name' => 'Test Page',
            'page_access_token' => 'EAATestToken',
            'status' => 'connected',
        ]);

        $payload = [
            'object' => 'page',
            'entry' => [
                [
                    'id' => '100200300',
                    'time' => 1728000000000,
                    'messaging' => [
                        [
                            'sender' => ['id' => 'psid_user_777'],
                            'recipient' => ['id' => '100200300'],
                            'message' => [
                                'mid' => 'mid.fb_message_777',
                                'text' => 'تفاصيل العرض لو سمحت',
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $body = json_encode($payload);
        $sig = 'sha256='.hash_hmac('sha256', $body, 'meta_test_webhook_secret_777');

        $response = $this->call(
            'POST',
            route('webhooks.meta', $this->business->id),
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_HUB_SIGNATURE_256' => $sig,
            ],
            $body
        );

        $response->assertOk();

        $this->assertDatabaseHas('contacts', [
            'business_id' => $this->business->id,
            'platform' => 'facebook',
            'platform_sender_id' => 'psid_user_777',
        ]);

        $this->assertDatabaseHas('messages', [
            'sender_type' => 'contact',
            'body' => 'تفاصيل العرض لو سمحت',
            'platform_message_id' => 'mid.fb_message_777',
        ]);
    }

    public function test_meta_instagram_webhook_creates_message(): void
    {
        InstagramAccount::create([
            'business_id' => $this->business->id,
            'instagram_business_id' => 'ig_biz_400',
            'username' => 'teststore.ig',
            'access_token' => 'EAATestTokenIG',
            'status' => 'connected',
        ]);

        $payload = [
            'object' => 'instagram',
            'entry' => [
                [
                    'id' => 'ig_biz_400',
                    'time' => 1728000000000,
                    'messaging' => [
                        [
                            'sender' => ['id' => 'igsid_user_999'],
                            'recipient' => ['id' => 'ig_biz_400'],
                            'message' => [
                                'mid' => 'mid.ig_message_999',
                                'text' => 'المنتج متوفر بالمقاس ده؟',
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $body = json_encode($payload);
        $sig = 'sha256='.hash_hmac('sha256', $body, 'meta_test_webhook_secret_777');

        $response = $this->call(
            'POST',
            route('webhooks.meta', $this->business->id),
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_HUB_SIGNATURE_256' => $sig,
            ],
            $body
        );

        $response->assertOk();

        $this->assertDatabaseHas('contacts', [
            'business_id' => $this->business->id,
            'platform' => 'instagram',
            'platform_sender_id' => 'igsid_user_999',
        ]);

        $this->assertDatabaseHas('messages', [
            'sender_type' => 'contact',
            'body' => 'المنتج متوفر بالمقاس ده؟',
            'platform_message_id' => 'mid.ig_message_999',
        ]);
    }

    public function test_meta_webhook_rejects_missing_or_invalid_signature(): void
    {
        $payload = ['object' => 'page'];
        $body = json_encode($payload);

        // Missing signature -> 403
        $this->call('POST', route('webhooks.meta', $this->business->id), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], $body)->assertStatus(403);

        // Invalid signature -> 403
        $this->call('POST', route('webhooks.meta', $this->business->id), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256=invalid_sig_here',
        ], $body)->assertStatus(403);
    }

    public function test_whatsapp_webhook_rejects_unauthenticated_request(): void
    {
        $connPayload = [
            'event' => 'connection.update',
            'data' => [
                'session_id' => 'session_'.$this->business->id,
                'status' => 'qr',
                'qr_code' => '2@mock_qr_string_data',
            ],
        ];

        // Line 208 fix: Corrected to expect rejection (403) when no auth token provided
        $connResponse = $this->postJson(route('webhooks.whatsapp', $this->business->id), $connPayload);
        $connResponse->assertStatus(403);
    }

    public function test_whatsapp_webhook_handles_connection_and_incoming_message(): void
    {
        // 1. Connection update with QR code
        $connPayload = [
            'event' => 'connection.update',
            'data' => [
                'session_id' => 'session_'.$this->business->id,
                'status' => 'qr',
                'qr_code' => '2@mock_qr_string_data',
            ],
        ];

        $connResponse = $this->withHeaders([
            'x-api-key' => 'wa_test_webhook_key_555',
        ])->postJson(route('webhooks.whatsapp', $this->business->id), $connPayload);
        $connResponse->assertOk();

        $this->assertDatabaseHas('whatsapp_accounts', [
            'business_id' => $this->business->id,
            'status' => 'connecting',
            'qr_code' => '2@mock_qr_string_data',
        ]);

        // 2. Incoming message update
        $msgPayload = [
            'event' => 'messages.upsert',
            'data' => [
                'from' => '201099887766@s.whatsapp.net',
                'push_name' => 'Mostafa Mahmoud',
                'message_id' => 'BAE5_MSG_12345',
                'text' => 'عاوز أطلب أوردر جديد',
            ],
        ];

        $msgResponse = $this->withHeaders([
            'x-api-key' => 'wa_test_webhook_key_555',
        ])->postJson(route('webhooks.whatsapp', $this->business->id), $msgPayload);
        $msgResponse->assertOk();

        $this->assertDatabaseHas('contacts', [
            'business_id' => $this->business->id,
            'platform' => 'whatsapp',
            'phone' => '201099887766',
            'name' => 'Mostafa Mahmoud',
        ]);

        $this->assertDatabaseHas('conversations', [
            'business_id' => $this->business->id,
            'platform' => 'whatsapp',
            'unread_count' => 1,
        ]);

        $this->assertDatabaseHas('messages', [
            'sender_type' => 'contact',
            'body' => 'عاوز أطلب أوردر جديد',
            'platform_message_id' => 'BAE5_MSG_12345',
        ]);
    }

    public function test_agent_can_reply_to_inbound_conversation(): void
    {
        Http::fake([
            '*/api/sessions/*/messages' => Http::response([
                'status' => 'success',
                'message_id' => 'WA_OUTBOUND_12345',
            ], 200),
        ]);

        $member = TeamMember::create([
            'user_id' => $this->business->user_id,
            'name' => 'Agent Member',
            'email' => 'agent@vertex.com',
            'password' => 'secret123',
            'role' => 'agent',
            'is_active' => true,
        ]);
        $member->businesses()->attach($this->business->id);

        WhatsappAccount::create([
            'business_id' => $this->business->id,
            'session_id' => 'session_'.$this->business->id,
            'phone_number' => '+201012345678',
            'status' => 'connected',
        ]);

        $contact = $this->business->contacts()->create([
            'platform' => 'whatsapp',
            'platform_sender_id' => '201012345678',
            'name' => 'Ahmed Wa Contact',
            'phone' => '201012345678',
        ]);

        $conversation = $this->business->conversations()->create([
            'contact_id' => $contact->id,
            'platform' => 'whatsapp',
            'status' => 'open',
            'assigned_to' => $member->id,
            'last_message_at' => now(),
        ]);

        Sanctum::actingAs($member, ['role:team']);

        $response = $this->withHeaders(['X-Business-Id' => $this->business->id])
            ->postJson("/api/v1/inbox/{$conversation->id}/messages", [
                'body' => 'أهلاً بك يا أحمد، تم استلام طلبك بنجاح!',
            ]);

        $response->assertOk()
            ->assertJsonStructure(['data' => ['message']]);

        $this->assertDatabaseHas('messages', [
            'conversation_id' => $conversation->id,
            'sender_type' => 'agent',
            'body' => 'أهلاً بك يا أحمد، تم استلام طلبك بنجاح!',
            'status' => 'delivered',
        ]);
    }

    public function test_webhook_simulator_creates_telegram_conversation(): void
    {
        Sanctum::actingAs($this->user, ['role:owner']);

        $response = $this->postJson(route('webhooks.simulate.telegram', $this->business->id), [
            'sender_id' => 'sim_12345',
            'sender_name' => 'Simulated User',
            'text' => 'رسالة محاكاة لاختبار تيليجرام',
        ]);

        $response->assertOk();
        $response->assertJson([
            'simulated_platform' => 'telegram',
            'result' => ['status' => 'success'],
        ]);

        $this->assertDatabaseHas('contacts', [
            'business_id' => $this->business->id,
            'platform' => 'telegram',
            'platform_sender_id' => 'sim_12345',
        ]);
    }

    public function test_webhook_simulator_rejects_unauthenticated_or_unauthorized_user(): void
    {
        // 1. Unauthenticated guest -> 401 or redirect to login
        $resGuest = $this->postJson(route('webhooks.simulate.telegram', $this->business->id), [
            'text' => 'test simulation',
        ]);
        $resGuest->assertStatus(401);

        // 2. Another user without access to this business -> 403
        $otherUser = User::factory()->create();
        $resForbidden = $this->actingAs($otherUser)->postJson(route('webhooks.simulate.telegram', $this->business->id), [
            'text' => 'test simulation',
        ]);
        $resForbidden->assertStatus(403);
    }
}
