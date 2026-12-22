<?php

namespace Tests\Feature;

use App\Events\ConversationUpdated;
use App\Jobs\ProcessBufferedAiReplyJob;
use App\Jobs\ProcessInboundWebhookJob;
use App\Jobs\SendOutboundMessageJob;
use App\Jobs\TranscribeVoiceNoteJob;
use App\Models\AutoReplyRule;
use App\Models\Business;
use App\Models\BusinessAiSetting;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\FacebookAccount;
use App\Models\Message;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SystemSetting;
use App\Models\TeamMember;
use App\Models\TelegramAccount;
use App\Models\User;
use App\Models\WhatsappAccount;
use App\Services\AiService;
use App\Services\AutoReplyService;
use App\Services\Channels\ChannelManager;
use App\Services\ConversationRoutingService;
use App\Services\MediaStorageService;
use App\Services\MessageQuotaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use InvalidArgumentException;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PhaseFiveAsyncMediaAiPipelineTest extends TestCase
{
    use RefreshDatabase;

    public function test_media_storage_validates_mime_and_size_and_stores_with_three_day_ttl(): void
    {
        Storage::fake('local');
        $service = app(MediaStorageService::class);

        // Reject SVG upload (XSS risk)
        $svgFile = UploadedFile::fake()->create('xss.svg', 10, 'image/svg+xml');
        try {
            $service->storeFromUpload($svgFile, 1);
            $this->fail('Expected SVG upload to throw InvalidArgumentException.');
        } catch (InvalidArgumentException $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        // Reject >15MB file
        $hugeFile = UploadedFile::fake()->create('huge.jpg', 16000, 'image/jpeg');
        try {
            $service->storeFromUpload($hugeFile, 1);
            $this->fail('Expected >15MB file to throw InvalidArgumentException.');
        } catch (InvalidArgumentException $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        // Accept valid PNG image
        $pngFile = UploadedFile::fake()->image('product.png', 200, 200);
        $stored = $service->storeFromUpload($pngFile, 7);

        $this->assertEquals('local', $stored['disk']);
        $this->assertEquals('image', $stored['file_type']);
        $this->assertStringStartsWith('chat-media/7/', $stored['file_path']);
        $this->assertTrue($stored['expires_at']->isAfter(now()->addDays(2)));
        Storage::disk('local')->assertExists($stored['file_path']);
    }

    public function test_media_controller_signed_route_streams_active_file_and_returns_410_when_expired(): void
    {
        Storage::fake('local');
        $owner = User::factory()->create();
        $business = Business::create(['user_id' => $owner->id, 'name' => 'متجر الوسائط']);
        $contact = Contact::create([
            'business_id' => $business->id,
            'platform' => 'whatsapp',
            'platform_sender_id' => '201099988877',
            'name' => 'عميل وسائط',
        ]);
        $conversation = Conversation::create([
            'business_id' => $business->id,
            'contact_id' => $contact->id,
            'platform' => 'whatsapp',
            'status' => 'open',
            'last_message_at' => now(),
        ]);
        $message = $conversation->messages()->create([
            'sender_type' => 'contact',
            'body' => '[صورة]',
            'type' => 'image',
        ]);

        Storage::disk('local')->put('chat-media/sample.jpg', 'binary_jpg_payload');
        $attachment = $message->attachments()->create([
            'disk' => 'local',
            'file_path' => 'chat-media/sample.jpg',
            'file_type' => 'image',
            'file_size' => 18,
            'file_name' => 'sample.jpg',
            'expires_at' => now()->addDays(3),
            'is_expired' => false,
        ]);

        // Unsigned hit to signed route -> 403
        $this->get(route('media.signed', $attachment->id))->assertForbidden();

        // Valid signed URL -> 200 OK
        $signedUrl = URL::temporarySignedRoute('media.signed', now()->addMinutes(15), ['attachment' => $attachment->id]);
        $this->get($signedUrl)->assertOk();

        // Expired attachment -> 410 Gone on both endpoints
        $attachment->update(['is_expired' => true, 'file_path' => null]);
        Sanctum::actingAs($owner, ['role:owner']);
        $this->get(route('api.v1.media.show', $attachment->id))->assertStatus(410);
        $this->get($signedUrl)->assertStatus(410);
    }

    public function test_media_prune_command_deletes_expired_files_and_marks_expired(): void
    {
        Storage::fake('local');
        $owner = User::factory()->create();
        $business = Business::create(['user_id' => $owner->id, 'name' => 'متجر الحذف التلقائي']);
        $contact = Contact::create([
            'business_id' => $business->id,
            'platform' => 'telegram',
            'platform_sender_id' => 'tg_prune_1',
        ]);
        $conversation = Conversation::create([
            'business_id' => $business->id,
            'contact_id' => $contact->id,
            'platform' => 'telegram',
            'status' => 'open',
            'last_message_at' => now(),
        ]);
        $message = $conversation->messages()->create([
            'sender_type' => 'contact',
            'body' => '[صورة]',
            'type' => 'image',
        ]);

        Storage::disk('local')->put('chat-media/expired.jpg', 'old_bytes');
        Storage::disk('local')->put('chat-media/fresh.jpg', 'fresh_bytes');

        $expiredAtt = $message->attachments()->create([
            'disk' => 'local',
            'file_path' => 'chat-media/expired.jpg',
            'file_type' => 'image',
            'expires_at' => now()->subHour(),
            'is_expired' => false,
        ]);
        $freshAtt = $message->attachments()->create([
            'disk' => 'local',
            'file_path' => 'chat-media/fresh.jpg',
            'file_type' => 'image',
            'expires_at' => now()->addDays(2),
            'is_expired' => false,
        ]);

        $this->artisan('media:prune')->assertExitCode(0);

        Storage::disk('local')->assertMissing('chat-media/expired.jpg');
        Storage::disk('local')->assertExists('chat-media/fresh.jpg');

        $this->assertTrue($expiredAtt->fresh()->is_expired);
        $this->assertNull($expiredAtt->fresh()->file_path);
        $this->assertFalse($freshAtt->fresh()->is_expired);
        $this->assertEquals('chat-media/fresh.jpg', $freshAtt->fresh()->file_path);
    }

    public function test_conversation_routing_assigns_only_active_agents_round_robin(): void
    {
        Event::fake([ConversationUpdated::class]);

        $owner = User::factory()->create();
        $business = Business::create(['user_id' => $owner->id, 'name' => 'متجر التوزيع']);

        $supervisor = TeamMember::create([
            'user_id' => $owner->id,
            'name' => 'Supervisor One',
            'email' => 'sup@vertex.test',
            'password' => 'secret123',
            'role' => 'supervisor',
            'is_active' => true,
        ]);
        $supervisor->businesses()->attach($business->id, ['role' => 'supervisor']);

        $inactiveAgent = TeamMember::create([
            'user_id' => $owner->id,
            'name' => 'Inactive Agent',
            'email' => 'inactive@vertex.test',
            'password' => 'secret123',
            'role' => 'agent',
            'is_active' => false,
        ]);
        $inactiveAgent->businesses()->attach($business->id, ['role' => 'agent']);

        $agentA = TeamMember::create([
            'user_id' => $owner->id,
            'name' => 'Agent A',
            'email' => 'agenta@vertex.test',
            'password' => 'secret123',
            'role' => 'agent',
            'is_active' => true,
        ]);
        $agentA->businesses()->attach($business->id, ['role' => 'agent']);

        $agentB = TeamMember::create([
            'user_id' => $owner->id,
            'name' => 'Agent B',
            'email' => 'agentb@vertex.test',
            'password' => 'secret123',
            'role' => 'agent',
            'is_active' => true,
        ]);
        $agentB->businesses()->attach($business->id, ['role' => 'agent']);

        $router = app(ConversationRoutingService::class);
        $assignedIds = [];
        for ($i = 1; $i <= 3; $i++) {
            $contact = Contact::create([
                'business_id' => $business->id,
                'platform' => 'whatsapp',
                'platform_sender_id' => "20100000000{$i}",
            ]);
            $conv = Conversation::create([
                'business_id' => $business->id,
                'contact_id' => $contact->id,
                'platform' => 'whatsapp',
                'status' => 'open',
                'last_message_at' => now(),
            ]);
            $assignedIds[] = $router->assignRoundRobin($conv);
        }

        $this->assertEquals([$agentA->id, $agentB->id, $agentA->id], $assignedIds);
        Event::assertDispatchedTimes(ConversationUpdated::class, 3);
    }

    public function test_webhooks_return_200_immediately_and_dispatch_queued_job_on_webhooks_inbound(): void
    {
        Queue::fake([ProcessInboundWebhookJob::class]);

        $owner = User::factory()->create();
        $business = Business::create(['user_id' => $owner->id, 'name' => 'متجر الويب هوك']);

        TelegramAccount::create([
            'business_id' => $business->id,
            'bot_token' => '12345:tg_token',
            'bot_username' => 'vertex_bot',
            'webhook_secret' => 'tg_secret_123',
            'status' => 'connected',
        ]);

        $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'tg_secret_123')
            ->postJson(route('webhooks.telegram', $business->id), ['message' => ['text' => 'hi']])
            ->assertOk()
            ->assertJson(['status' => 'success', 'queued' => true]);

        config(['services.whatsapp.webhook_secret' => 'wa_secret_123']);
        $this->withHeader('x-webhook-secret', 'wa_secret_123')
            ->postJson(route('webhooks.whatsapp', $business->id), ['event' => 'messages.upsert'])
            ->assertOk()
            ->assertJson(['status' => 'success', 'queued' => true]);

        SystemSetting::set('meta_app_secret', 'meta_secret_123', true);
        $metaPayload = json_encode(['object' => 'page', 'entry' => []]);
        $metaSig = 'sha256='.hash_hmac('sha256', $metaPayload, 'meta_secret_123');
        $this->call(
            'POST',
            route('webhooks.meta', $business->id),
            [],
            [],
            [],
            ['HTTP_X_HUB_SIGNATURE_256' => $metaSig, 'CONTENT_TYPE' => 'application/json'],
            $metaPayload
        )->assertOk();

        // TikTok verification challenge responds synchronously without queuing
        $this->postJson(route('webhooks.tiktok.business', $business->id), ['challenge' => 'tik_tok_challenge_99'])
            ->assertOk()
            ->assertJson(['challenge' => 'tik_tok_challenge_99']);

        // TikTok real event queues async processing
        $this->postJson(route('webhooks.tiktok.business', $business->id), ['event' => 'message.receive'])
            ->assertOk()
            ->assertJson(['status' => 'success', 'queued' => true]);

        Queue::assertPushedOn('webhooks-inbound', ProcessInboundWebhookJob::class);
    }

    public function test_inbound_message_with_expired_subscription_saves_in_read_only_mode_without_auto_reply(): void
    {
        Queue::fake([ProcessBufferedAiReplyJob::class, SendOutboundMessageJob::class]);

        $owner = User::factory()->unpaid()->create();
        $plan = Plan::create([
            'name' => 'Expired Plan',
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
            'status' => 'expired',
            'messages_limit' => 500,
            'ai_messages_limit' => 200,
            'starts_at' => now()->subMonth(),
            'ends_at' => now()->subDay(),
        ]);

        $business = Business::create(['user_id' => $owner->id, 'name' => 'متجر منتهي']);
        BusinessAiSetting::create([
            'business_id' => $business->id,
            'ai_enabled' => true,
            'auto_reply_platforms' => ['whatsapp'],
        ]);
        AutoReplyRule::create([
            'business_id' => $business->id,
            'name' => 'ترحيب',
            'platform' => 'all',
            'trigger_type' => 'welcome',
            'match_type' => 'contains',
            'reply_text' => 'أهلاً بك!',
            'is_active' => true,
            'priority' => 1,
        ]);

        (new ProcessInboundWebhookJob('whatsapp', $business->id, [
            'event' => 'messages.upsert',
            'data' => [
                'from' => '201055556666@s.whatsapp.net',
                'message_id' => 'WA_RO_1',
                'text' => 'هل يوجد توصيل؟',
                'type' => 'text',
            ],
        ]))->handle(app(ChannelManager::class));

        $this->assertDatabaseHas('messages', [
            'platform_message_id' => 'WA_RO_1',
            'sender_type' => 'contact',
            'body' => 'هل يوجد توصيل؟',
        ]);
        $this->assertDatabaseMissing('messages', ['sender_type' => 'bot']);
        Queue::assertNothingPushed();
    }

    public function test_6_second_ai_debounce_buffer_merges_three_rapid_messages_into_one_reply(): void
    {
        Queue::fake([ProcessBufferedAiReplyJob::class, SendOutboundMessageJob::class]);
        SystemSetting::set('groq_api_key', 'gsk_buffer_test_key', true);

        Http::fake([
            'https://api.groq.com/openai/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => 'أهلاً بك! سعر التيشرت 350 جنيه ومقاس L متوفر حالياً.']]],
            ], 200),
        ]);

        $owner = User::factory()->create();
        $business = Business::create(['user_id' => $owner->id, 'name' => 'متجر البفر']);
        BusinessAiSetting::create([
            'business_id' => $business->id,
            'ai_enabled' => true,
            'ai_model' => 'llama-3.3-70b-versatile',
            'auto_reply_platforms' => ['whatsapp'],
        ]);
        $contact = Contact::create([
            'business_id' => $business->id,
            'platform' => 'whatsapp',
            'platform_sender_id' => '201077778888',
        ]);
        $conversation = Conversation::create([
            'business_id' => $business->id,
            'contact_id' => $contact->id,
            'platform' => 'whatsapp',
            'status' => 'open',
            'ai_enabled' => true,
            'last_message_at' => now(),
        ]);

        $autoReply = app(AutoReplyService::class);

        $dispatchedTokens = [];
        foreach (['مرحباً', 'بكام التيشرت الأسود؟', 'وهل مقاس L متاح؟'] as $i => $text) {
            $msg = $conversation->messages()->create([
                'sender_type' => 'contact',
                'platform_message_id' => 'BUF_'.$i,
                'body' => $text,
                'type' => 'text',
            ]);
            $autoReply->handleInboundDirectMessage($conversation, $msg);
        }

        Queue::assertPushed(ProcessBufferedAiReplyJob::class, 3);
        Queue::pushed(ProcessBufferedAiReplyJob::class, function (ProcessBufferedAiReplyJob $job) use (&$dispatchedTokens): bool {
            $dispatchedTokens[] = $job->token;

            return true;
        });

        $this->assertCount(3, $dispatchedTokens);

        // Stale tokens 0 and 1 must exit immediately without hitting Groq
        (new ProcessBufferedAiReplyJob($conversation->id, $dispatchedTokens[0]))->handle(
            $autoReply,
            app(AiService::class),
            app(MessageQuotaService::class)
        );
        (new ProcessBufferedAiReplyJob($conversation->id, $dispatchedTokens[1]))->handle(
            $autoReply,
            app(AiService::class),
            app(MessageQuotaService::class)
        );
        Http::assertNothingSent();

        // Latest token drains all 3 buffered texts merged with newline and creates ONE bot reply
        (new ProcessBufferedAiReplyJob($conversation->id, $dispatchedTokens[2]))->handle(
            $autoReply,
            app(AiService::class),
            app(MessageQuotaService::class)
        );

        Http::assertSentCount(1);
        Http::assertSent(function (HttpClientRequest $req): bool {
            $allContent = json_encode($req['messages'], JSON_UNESCAPED_UNICODE);

            return str_contains($allContent, 'مرحباً')
                && str_contains($allContent, 'بكام التيشرت الأسود؟')
                && str_contains($allContent, 'وهل مقاس L متاح؟')
                && substr_count($allContent, 'وهل مقاس L متاح؟') === 1;
        });

        $this->assertEquals(1, $conversation->messages()->where('sender_type', 'bot')->count());
        Queue::assertPushed(SendOutboundMessageJob::class, 1);
        Queue::assertPushedOn('outbound-messages', SendOutboundMessageJob::class);
    }

    public function test_transcribe_voice_note_job_uses_groq_whisper_and_pushes_to_ai_buffer(): void
    {
        Storage::fake('local');
        Queue::fake([ProcessBufferedAiReplyJob::class]);
        SystemSetting::set('groq_api_key', 'gsk_whisper_test_key', true);

        Http::fake([
            'https://api.groq.com/openai/v1/audio/transcriptions' => Http::response([
                'text' => 'عاوز اعرف سعر الكوتشي الابيض مقاس 42',
            ], 200),
        ]);

        $owner = User::factory()->create();
        $business = Business::create(['user_id' => $owner->id, 'name' => 'متجر الفويس']);
        BusinessAiSetting::create([
            'business_id' => $business->id,
            'ai_enabled' => true,
            'auto_reply_platforms' => ['telegram'],
        ]);
        $contact = Contact::create([
            'business_id' => $business->id,
            'platform' => 'telegram',
            'platform_sender_id' => 'tg_voice_1',
        ]);
        $conversation = Conversation::create([
            'business_id' => $business->id,
            'contact_id' => $contact->id,
            'platform' => 'telegram',
            'status' => 'open',
            'ai_enabled' => true,
            'last_message_at' => now(),
        ]);

        Storage::disk('local')->put('chat-media/voice_note.ogg', 'OggS_fake_audio');
        $message = $conversation->messages()->create([
            'sender_type' => 'contact',
            'body' => '[تسجيل صوتي]',
            'type' => 'audio',
        ]);
        $message->attachments()->create([
            'disk' => 'local',
            'file_path' => 'chat-media/voice_note.ogg',
            'file_type' => 'audio',
            'file_name' => 'voice_note.ogg',
            'expires_at' => now()->addDays(3),
            'is_expired' => false,
        ]);

        (new TranscribeVoiceNoteJob($message->id))->handle(
            app(AiService::class),
            app(AutoReplyService::class),
            app(MessageQuotaService::class)
        );

        $this->assertEquals(
            'عاوز اعرف سعر الكوتشي الابيض مقاس 42',
            $message->fresh()->metadata['transcript'] ?? null
        );
        Queue::assertPushed(ProcessBufferedAiReplyJob::class, 1);
        Queue::assertPushedOn('ai-replies', ProcessBufferedAiReplyJob::class);
    }

    public function test_inbox_send_with_attachment_pauses_ai_for_2_hours_and_per_chat_toggle_works(): void
    {
        Storage::fake('local');
        Queue::fake([SendOutboundMessageJob::class, ProcessBufferedAiReplyJob::class]);

        $owner = User::factory()->create();
        $business = Business::create(['user_id' => $owner->id, 'name' => 'متجر التوقف البشري']);
        BusinessAiSetting::create([
            'business_id' => $business->id,
            'ai_enabled' => true,
            'auto_reply_platforms' => ['whatsapp'],
        ]);

        $contact1 = Contact::create(['business_id' => $business->id, 'platform' => 'whatsapp', 'platform_sender_id' => 'c1']);
        $contact2 = Contact::create(['business_id' => $business->id, 'platform' => 'whatsapp', 'platform_sender_id' => 'c2']);
        $conv1 = Conversation::create([
            'business_id' => $business->id,
            'contact_id' => $contact1->id,
            'platform' => 'whatsapp',
            'status' => 'open',
            'ai_enabled' => true,
            'last_message_at' => now(),
        ]);
        $conv2 = Conversation::create([
            'business_id' => $business->id,
            'contact_id' => $contact2->id,
            'platform' => 'whatsapp',
            'status' => 'open',
            'ai_enabled' => true,
            'last_message_at' => now(),
        ]);

        $photo = UploadedFile::fake()->image('invoice.png', 100, 100);
        Sanctum::actingAs($owner, ['role:owner']);

        $this->withHeaders(['X-Business-Id' => $business->id])
            ->post("/api/v1/inbox/{$conv1->id}/messages", [
                'body' => 'تفضل صورة الفاتورة',
                'attachment' => $photo,
            ])
            ->assertOk()
            ->assertJsonStructure(['data' => ['message', 'conversation']]);

        $conv1->refresh();
        $this->assertNotNull($conv1->first_response_at);
        $this->assertTrue($conv1->isAiPaused());
        $this->assertDatabaseHas('messages', [
            'conversation_id' => $conv1->id,
            'sender_type' => 'agent',
            'type' => 'image',
            'status' => 'pending',
        ]);
        Queue::assertPushed(SendOutboundMessageJob::class, 1);
        Queue::assertPushedOn('outbound-messages', SendOutboundMessageJob::class);

        // Inbound message during 2h human pause on conv1 does NOT trigger AI
        $msgDuringPause = $conv1->messages()->create(['sender_type' => 'contact', 'body' => 'شكراً لك', 'type' => 'text']);
        app(AutoReplyService::class)->handleInboundDirectMessage($conv1, $msgDuringPause);
        Queue::assertNotPushed(ProcessBufferedAiReplyJob::class);

        // Toggling AI ON clears human pause on conv1
        $this->withHeaders(['X-Business-Id' => $business->id])
            ->patchJson("/api/v1/inbox/{$conv1->id}/ai-toggle", ['ai_enabled' => true])
            ->assertOk()
            ->assertJsonPath('data.ai_enabled', true);
        $this->assertFalse($conv1->fresh()->isAiPaused());

        // Toggling AI OFF on conv1 leaves conv2 AI enabled
        $this->withHeaders(['X-Business-Id' => $business->id])
            ->patchJson("/api/v1/inbox/{$conv1->id}/ai-toggle", ['ai_enabled' => false])
            ->assertOk()
            ->assertJsonPath('data.ai_enabled', false);

        $msgConv2 = $conv2->messages()->create(['sender_type' => 'contact', 'body' => 'ممكن تفاصيل؟', 'type' => 'text']);
        app(AutoReplyService::class)->handleInboundDirectMessage($conv2, $msgConv2);
        Queue::assertPushed(ProcessBufferedAiReplyJob::class, 1);
        Queue::assertPushedOn('ai-replies', ProcessBufferedAiReplyJob::class);
    }

    public function test_inbox_summarize_enforces_daily_limit_and_suggest_reply_consumes_ai_quota(): void
    {
        SystemSetting::set('groq_api_key', 'gsk_summarize_test_key', true);
        Http::fake([
            'https://api.groq.com/openai/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => 'ملخص أو اقتراح ذكي جاهز.']]],
            ], 200),
        ]);

        $owner = User::factory()->unpaid()->create();
        $plan = Plan::create([
            'name' => 'Limited Summarize & AI',
            'type' => 'standard',
            'price_monthly' => 200,
            'price_yearly' => 2000,
            'monthly_message_quota' => 100,
            'monthly_ai_quota' => 1,
            'daily_summarize_limit' => 2,
            'included_ai_credit_egp' => 50.00,
            'is_active' => true,
        ]);
        $sub = Subscription::create([
            'user_id' => $owner->id,
            'plan_id' => $plan->id,
            'billing_cycle' => 'monthly',
            'status' => 'active',
            'messages_limit' => 100,
            'ai_messages_limit' => 1,
            'messages_used' => 0,
            'ai_messages_used' => 0,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addMonth(),
        ]);

        $business = Business::create(['user_id' => $owner->id, 'name' => 'متجر الكوتة']);
        BusinessAiSetting::create([
            'business_id' => $business->id,
            'ai_enabled' => true,
            'ai_model' => 'llama-3.3-70b-versatile',
        ]);
        $contact = Contact::create(['business_id' => $business->id, 'platform' => 'whatsapp', 'platform_sender_id' => 'qs1']);
        $conv = Conversation::create([
            'business_id' => $business->id,
            'contact_id' => $contact->id,
            'platform' => 'whatsapp',
            'status' => 'open',
            'last_message_at' => now(),
        ]);
        $conv->messages()->create(['sender_type' => 'contact', 'body' => 'كم سعر الشحن؟', 'type' => 'text']);

        // Summarize 1 & 2 succeed; 3rd hits daily limit 429
        Sanctum::actingAs($owner, ['role:owner']);

        $this->withHeaders(['X-Business-Id' => $business->id])
            ->postJson("/api/v1/inbox/{$conv->id}/summarize")
            ->assertOk()
            ->assertJsonPath('data.remaining_daily', 1)
            ->assertJsonPath('data.daily_limit', 2);

        $this->withHeaders(['X-Business-Id' => $business->id])
            ->postJson("/api/v1/inbox/{$conv->id}/summarize")
            ->assertOk()
            ->assertJsonPath('data.remaining_daily', 0)
            ->assertJsonPath('data.daily_limit', 2);

        $this->withHeaders(['X-Business-Id' => $business->id])
            ->postJson("/api/v1/inbox/{$conv->id}/summarize")
            ->assertStatus(429);

        // Suggest reply 1 succeeds and consumes 1 AI quota unit; 2nd returns 402
        $this->withHeaders(['X-Business-Id' => $business->id])
            ->postJson("/api/v1/inbox/{$conv->id}/ai-suggest")
            ->assertOk()
            ->assertJsonPath('data.suggestion', 'ملخص أو اقتراح ذكي جاهز.');

        $this->assertEquals(1, $sub->fresh()->ai_messages_used);

        $this->withHeaders(['X-Business-Id' => $business->id])
            ->postJson("/api/v1/inbox/{$conv->id}/ai-suggest")
            ->assertStatus(402);
    }

    public function test_comment_to_dm_enforces_enabled_flag_keywords_and_24h_idempotency(): void
    {
        $owner = User::factory()->create();
        $business = Business::create(['user_id' => $owner->id, 'name' => 'متجر التعليقات']);

        $fbAccount = FacebookAccount::create([
            'business_id' => $business->id,
            'page_id' => 'pg_999',
            'page_name' => 'Test Page',
            'page_access_token' => 'tok_999',
            'comment_reply_enabled' => false,
            'comment_reply_mode' => 'fixed',
            'comment_reply_text' => 'تم الرد في الخاص {name}',
            'dm_message_text' => 'تفاصيل المنتج يا {name}',
            'comment_keywords' => ['سعر', 'بكام'],
        ]);

        $autoReply = app(AutoReplyService::class);
        $publicSent = 0;
        $dmSent = 0;

        $pubCb = function () use (&$publicSent): bool {
            $publicSent++;

            return true;
        };
        $dmCb = function () use (&$dmSent): bool {
            $dmSent++;

            return true;
        };

        // 1. Disabled -> skipped
        $this->assertFalse($autoReply->handleInboundComment($business, 'facebook', 'c_1', 'بكام المنتج؟', 'u_1', 'علي', $pubCb, $dmCb));
        $this->assertEquals(0, $publicSent);

        // Enable & test non-matching keyword -> skipped
        $fbAccount->update(['comment_reply_enabled' => true]);
        $business->refresh();
        $this->assertFalse($autoReply->handleInboundComment($business, 'facebook', 'c_2', 'بالتوفيق لكم', 'u_1', 'علي', $pubCb, $dmCb));
        $this->assertEquals(0, $publicSent);

        // Matching keyword -> sends ONCE, duplicate c_3 skipped by 24h lock
        $this->assertTrue($autoReply->handleInboundComment($business, 'facebook', 'c_3', 'بكام الشحن؟', 'u_1', 'علي', $pubCb, $dmCb));
        $this->assertFalse($autoReply->handleInboundComment($business, 'facebook', 'c_3', 'بكام الشحن؟', 'u_1', 'علي', $pubCb, $dmCb));

        $this->assertEquals(1, $publicSent);
        $this->assertEquals(1, $dmSent);
    }

    public function test_send_outbound_message_job_records_failure_without_consuming_quota(): void
    {
        $owner = User::factory()->create();
        $business = Business::create(['user_id' => $owner->id, 'name' => 'متجر الفشل']);
        WhatsappAccount::create([
            'business_id' => $business->id,
            'session_id' => 'wa_disconnected_1',
            'status' => 'disconnected',
        ]);
        $contact = Contact::create(['business_id' => $business->id, 'platform' => 'whatsapp', 'platform_sender_id' => '201022223333']);
        $conv = Conversation::create([
            'business_id' => $business->id,
            'contact_id' => $contact->id,
            'platform' => 'whatsapp',
            'status' => 'open',
            'last_message_at' => now(),
        ]);
        $message = $conv->messages()->create([
            'sender_type' => 'bot',
            'body' => 'رسالة ستفشل',
            'type' => 'text',
            'status' => 'pending',
        ]);

        $subBefore = $owner->activeSubscription()->first()->messages_used;

        (new SendOutboundMessageJob($conv->id, $message->id))->handle(app(ChannelManager::class));

        $fresh = $message->fresh();
        $this->assertEquals('failed', $fresh->status);
        $this->assertNotEmpty($fresh->metadata['error'] ?? null);
        $this->assertEquals($subBefore, $owner->activeSubscription()->first()->messages_used);
    }

    public function test_channels_index_defaults_auto_reply_platforms_with_tiktok(): void
    {
        $owner = User::factory()->create();
        $business = Business::create(['user_id' => $owner->id, 'name' => 'متجر تيك توك']);
        Sanctum::actingAs($owner, ['role:owner']);

        $res = $this->withHeaders(['X-Business-Id' => $business->id])
            ->getJson("/api/v1/businesses/{$business->id}/channels");
        $res->assertOk();

        $platforms = $res->json('data.aiSetting.auto_reply_platforms') ?? [];
        $this->assertContains('tiktok', $platforms);
    }
}
