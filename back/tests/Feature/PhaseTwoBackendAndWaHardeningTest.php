<?php

namespace Tests\Feature;

use App\Events\ConversationTyping;
use App\Jobs\SendOutboundMessageJob;
use App\Models\Business;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageAttachment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Models\WhatsappAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PhaseTwoBackendAndWaHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_expired_sanctum_token_is_rejected_with_401(): void
    {
        $this->assertSame(43200, config('sanctum.expiration'));

        $user = User::factory()->create();
        Business::create([
            'user_id' => $user->id,
            'name' => 'Test Store',
        ]);

        $newToken = $user->createToken('mobile-app');

        $this->withToken($newToken->plainTextToken)
            ->getJson(route('api.v1.bootstrap'))
            ->assertOk();

        $newToken->accessToken->forceFill([
            'created_at' => now()->subMinutes(config('sanctum.expiration') + 5),
        ])->save();

        app('auth')->forgetGuards();

        $this->withToken($newToken->plainTextToken)
            ->getJson(route('api.v1.bootstrap'))
            ->assertStatus(401);
    }

    public function test_whatsapp_media_ingest_and_media_ref_sync_across_stores_without_base64(): void
    {
        Storage::fake('local');
        config(['services.whatsapp.api_key' => 'test_wa_media_secret']);

        $owner = User::factory()->create();
        $businessA = Business::create([
            'user_id' => $owner->id,
            'name' => 'Store Alpha',
        ]);
        $businessB = Business::create([
            'user_id' => $owner->id,
            'name' => 'Store Beta',
        ]);

        $sharedPhone = '201012345678';
        WhatsappAccount::create([
            'business_id' => $businessA->id,
            'session_id' => 'session_alpha',
            'phone_number' => $sharedPhone,
            'status' => 'connected',
        ]);
        WhatsappAccount::create([
            'business_id' => $businessB->id,
            'session_id' => 'session_beta',
            'phone_number' => $sharedPhone,
            'status' => 'connected',
        ]);

        // Invalid API key -> 403
        $this->withHeaders(['x-api-key' => 'wrong_secret'])
            ->postJson(route('webhooks.whatsapp.media', $businessA->id))
            ->assertStatus(403);

        // Multipart upload -> 201
        $multipartResponse = $this->withHeaders(['x-api-key' => 'test_wa_media_secret'])
            ->post(route('webhooks.whatsapp.media', $businessA->id), [
                'file' => UploadedFile::fake()->image('upload.jpg', 100, 100),
            ]);

        $multipartResponse->assertStatus(201)
            ->assertJsonPath('status', 'stored')
            ->assertJsonPath('file_type', 'image');

        // Raw binary upload -> 201
        $fakePng = UploadedFile::fake()->image('raw.png', 80, 80);
        $pngBinary = $fakePng->getContent();
        $binaryResponse = $this->call(
            'POST',
            route('webhooks.whatsapp.media', $businessA->id),
            [],
            [],
            [],
            [
                'HTTP_X_API_KEY' => 'test_wa_media_secret',
                'HTTP_X_MEDIA_MIME' => 'image/png',
                'HTTP_X_FILE_NAME' => rawurlencode('customer photo.png'),
                'CONTENT_TYPE' => 'application/octet-stream',
            ],
            $pngBinary
        );

        $binaryResponse->assertStatus(201)
            ->assertJsonPath('status', 'stored')
            ->assertJsonPath('file_type', 'image')
            ->assertJsonPath('mime_type', 'image/png');

        $mediaRef = $binaryResponse->json('media_ref');
        $this->assertNotEmpty($mediaRef);

        // Webhook with media_ref (zero base64) -> syncs to both businesses with independent files
        $webhookResponse = $this->withHeaders(['x-api-key' => 'test_wa_media_secret'])
            ->postJson(route('webhooks.whatsapp', $businessA->id), [
                'event' => 'messages.upsert',
                'data' => [
                    'session_id' => 'session_alpha',
                    'business_id' => $businessA->id,
                    'account_phone_number' => $sharedPhone,
                    'from' => '201099887766@s.whatsapp.net',
                    'is_from_me' => false,
                    'push_name' => 'Customer One',
                    'message_id' => 'WA_MEDIA_REF_001',
                    'text' => 'صورة الطلب',
                    'type' => 'image',
                    'media' => [
                        'type' => 'image',
                        'mimetype' => 'image/png',
                        'filename' => 'customer photo.png',
                        'media_ref' => $mediaRef,
                    ],
                ],
            ]);

        $webhookResponse->assertOk();

        $messages = Message::where('platform_message_id', 'WA_MEDIA_REF_001')
            ->with('attachments')
            ->get();

        $this->assertCount(2, $messages);

        $paths = [];
        foreach ($messages as $msg) {
            $this->assertSame('image', $msg->type);
            $this->assertArrayNotHasKey('base64', $msg->metadata['raw_payload']['media'] ?? []);
            $this->assertCount(1, $msg->attachments);

            /** @var MessageAttachment $attachment */
            $attachment = $msg->attachments->first();
            $this->assertSame('image', $attachment->file_type);
            Storage::disk('local')->assertExists((string) $attachment->file_path);
            $paths[] = $attachment->file_path;
        }

        $this->assertCount(2, array_unique($paths));
    }

    public function test_retry_message_resets_failed_message_dispatches_job_and_rejects_non_failed(): void
    {
        Queue::fake();

        [$owner, $business, $conversation] = $this->createSubscribedInboxFixture();

        $failedMessage = $conversation->messages()->create([
            'sender_type' => 'agent',
            'body' => 'رسالة متعثرة',
            'type' => 'text',
            'status' => 'failed',
            'metadata' => ['error' => 'Temporary gateway timeout', 'custom_key' => 'keep_me'],
        ]);

        $deliveredMessage = $conversation->messages()->create([
            'sender_type' => 'agent',
            'body' => 'رسالة مرسلة',
            'type' => 'text',
            'status' => 'delivered',
        ]);

        Sanctum::actingAs($owner, ['role:owner']);

        $retryResponse = $this->postJson(route('api.v1.inbox.retry', [
            'conversation' => $conversation->id,
            'message' => $failedMessage->id,
        ]));

        $retryResponse->assertOk()
            ->assertJsonPath('data.message.status', 'pending');

        $failedMessage->refresh();
        $this->assertSame('pending', $failedMessage->status);
        $this->assertArrayNotHasKey('error', $failedMessage->metadata ?? []);
        $this->assertSame('keep_me', $failedMessage->metadata['custom_key'] ?? null);

        Queue::assertPushed(SendOutboundMessageJob::class, function (SendOutboundMessageJob $job) use ($conversation, $failedMessage): bool {
            return $job->conversationId === $conversation->id
                && $job->messageId === $failedMessage->id;
        });

        // Non-failed message -> 422
        $this->postJson(route('api.v1.inbox.retry', [
            'conversation' => $conversation->id,
            'message' => $deliveredMessage->id,
        ]))->assertStatus(422);

        Queue::assertPushed(SendOutboundMessageJob::class, 1);
    }

    public function test_typing_endpoint_returns_200_and_broadcasts_conversation_typing(): void
    {
        Event::fake([ConversationTyping::class]);

        [$owner, $business, $conversation] = $this->createSubscribedInboxFixture();

        Sanctum::actingAs($owner, ['role:owner']);

        $response = $this->postJson(route('api.v1.inbox.typing', $conversation->id), [
            'is_typing' => true,
        ]);

        $response->assertOk()
            ->assertExactJson(['status' => 'ok']);

        Event::assertDispatched(ConversationTyping::class, function (ConversationTyping $event) use ($owner, $business, $conversation): bool {
            $channelNames = array_map(fn ($ch): string => $ch->name, $event->broadcastOn());

            return $event->conversation->id === $conversation->id
                && $event->actorId === $owner->id
                && $event->actorType === 'user'
                && $event->actorName === $owner->name
                && $event->isTyping === true
                && $event->broadcastAs() === 'conversation.typing'
                && in_array('private-business.'.$business->id, $channelNames, true);
        });
    }

    /**
     * @return array{0: User, 1: Business, 2: Conversation}
     */
    private function createSubscribedInboxFixture(): array
    {
        $owner = User::factory()->create();
        $business = Business::create([
            'user_id' => $owner->id,
            'name' => 'Inbox Test Store',
        ]);

        $plan = Plan::create([
            'name' => 'Pro Plan',
            'type' => 'standard',
            'price_monthly' => 100,
            'price_yearly' => 1000,
            'monthly_message_quota' => 500,
            'monthly_ai_quota' => 200,
            'is_active' => true,
        ]);

        Subscription::create([
            'user_id' => $owner->id,
            'plan_id' => $plan->id,
            'billing_cycle' => 'monthly',
            'status' => 'active',
            'messages_limit' => 500,
            'ai_messages_limit' => 200,
            'messages_used' => 0,
            'ai_messages_used' => 0,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addMonth(),
        ]);

        $contact = Contact::create([
            'business_id' => $business->id,
            'platform' => 'whatsapp',
            'platform_sender_id' => '201055566677@s.whatsapp.net',
            'name' => 'Test Contact',
            'phone' => '201055566677',
        ]);

        $conversation = Conversation::create([
            'business_id' => $business->id,
            'contact_id' => $contact->id,
            'platform' => 'whatsapp',
            'status' => 'open',
            'last_message_at' => now(),
        ]);

        return [$owner, $business, $conversation];
    }
}
