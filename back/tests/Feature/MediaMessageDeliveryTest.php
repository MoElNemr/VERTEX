<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\FacebookAccount;
use App\Models\Message;
use App\Models\User;
use App\Services\Channels\MetaChannelService;
use App\Services\Channels\WhatsAppChannelService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MediaMessageDeliveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_incoming_meta_webhook_with_image_downloads_to_local_storage_with_three_day_ttl(): void
    {
        Storage::fake('local');

        Http::fake([
            'https://cdn.facebook.com/v21.0/image_direct_link.jpg' => Http::response(
                "\xFF\xD8\xFF\xE0fake_jpeg_binary_content",
                200,
                ['Content-Type' => 'image/jpeg']
            ),
        ]);

        $user = User::factory()->create();
        $business = Business::create(['name' => 'متجر الأحذية', 'user_id' => $user->id]);

        FacebookAccount::create([
            'business_id' => $business->id,
            'page_id' => '100200300',
            'page_name' => 'Shoes Store',
            'page_access_token' => 'token_abc',
        ]);

        $payload = [
            'object' => 'page',
            'entry' => [
                [
                    'id' => '100200300',
                    'messaging' => [
                        [
                            'sender' => ['id' => 'customer_sender_111'],
                            'recipient' => ['id' => '100200300'],
                            'message' => [
                                'mid' => 'mid_img_99999',
                                'attachments' => [
                                    [
                                        'type' => 'image',
                                        'payload' => [
                                            'url' => 'https://cdn.facebook.com/v21.0/image_direct_link.jpg',
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $request = Request::create('/webhooks/meta', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode($payload));
        $metaService = app(MetaChannelService::class);
        $result = $metaService->handleIncomingWebhook($request, $business);

        $this->assertEquals('success', $result['status']);
        $this->assertEquals(1, $result['processed_count']);

        $message = Message::where('platform_message_id', 'mid_img_99999')->first();
        $this->assertNotNull($message);
        $this->assertEquals('image', $message->type);
        $this->assertCount(1, $message->attachments);

        $attachment = $message->attachments->first();
        $this->assertEquals('local', $attachment->disk);
        $this->assertStringStartsWith("chat-media/{$business->id}/", $attachment->file_path);
        $this->assertFalse($attachment->is_expired);
        $this->assertNotNull($attachment->expires_at);
        $this->assertTrue($attachment->expires_at->isAfter(now()->addDays(2)));
        Storage::disk('local')->assertExists($attachment->file_path);
        $this->assertEquals(route('api.v1.media.show', $attachment->id), $attachment->url);

        // Authorized owner can stream via MediaController::show; outsider receives 403
        Sanctum::actingAs($user, ['role:owner']);
        $this->get(route('api.v1.media.show', $attachment->id))->assertOk();

        $outsider = User::factory()->create();
        Sanctum::actingAs($outsider, ['role:owner']);
        $this->get(route('api.v1.media.show', $attachment->id))->assertForbidden();
    }

    public function test_incoming_meta_webhook_with_audio_voice_note_downloads_to_local_storage(): void
    {
        Storage::fake('local');

        Http::fake([
            'https://cdn.facebook.com/v21.0/voice_note_direct.mp3' => Http::response(
                'ID3fake_mp3_audio_bytes',
                200,
                ['Content-Type' => 'audio/mpeg']
            ),
        ]);

        $user = User::factory()->create();
        $business = Business::create(['name' => 'متجر الأحذية', 'user_id' => $user->id]);

        FacebookAccount::create([
            'business_id' => $business->id,
            'page_id' => '100200300',
            'page_name' => 'Shoes Store',
            'page_access_token' => 'token_abc',
        ]);

        $payload = [
            'object' => 'page',
            'entry' => [
                [
                    'id' => '100200300',
                    'messaging' => [
                        [
                            'sender' => ['id' => 'customer_sender_222'],
                            'recipient' => ['id' => '100200300'],
                            'message' => [
                                'mid' => 'mid_audio_88888',
                                'attachments' => [
                                    [
                                        'type' => 'audio',
                                        'payload' => [
                                            'url' => 'https://cdn.facebook.com/v21.0/voice_note_direct.mp3',
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $request = Request::create('/webhooks/meta', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode($payload));
        app(MetaChannelService::class)->handleIncomingWebhook($request, $business);

        $message = Message::where('platform_message_id', 'mid_audio_88888')->first();
        $this->assertNotNull($message);
        $this->assertEquals('audio', $message->type);
        $attachment = $message->attachments->first();
        $this->assertNotNull($attachment);
        $this->assertEquals('audio', $attachment->file_type);
        Storage::disk('local')->assertExists($attachment->file_path);
    }

    public function test_incoming_whatsapp_media_message_stores_base64_on_local_disk(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $business = Business::create(['name' => 'متجر تجريبي', 'user_id' => $user->id]);

        $payload = [
            'event' => 'messages.upsert',
            'data' => [
                'from' => '201011112222@s.whatsapp.net',
                'message_id' => 'WA_IMG_55555',
                'type' => 'image',
                'media' => [
                    'type' => 'image',
                    'mimetype' => 'image/png',
                    'filename' => 'photo.png',
                    'base64' => base64_encode('fake_png_bytes'),
                ],
            ],
        ];

        $request = Request::create('/webhooks/whatsapp', 'POST', $payload);
        app(WhatsAppChannelService::class)->handleWebhook($business, $request);

        $message = Message::where('platform_message_id', 'WA_IMG_55555')->first();
        $this->assertNotNull($message);
        $this->assertEquals('image', $message->type);
        $attachment = $message->attachments->first();
        $this->assertNotNull($attachment);
        $this->assertEquals('local', $attachment->disk);
        Storage::disk('local')->assertExists($attachment->file_path);
    }
}
