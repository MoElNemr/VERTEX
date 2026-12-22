<?php

namespace Tests\Feature;

use App\Events\ConversationUpdated;
use App\Jobs\ProcessBufferedAiReplyJob;
use App\Jobs\SendOutboundMessageJob;
use App\Models\Business;
use App\Models\BusinessAiSetting;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Plan;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\AiService;
use App\Services\AutoReplyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class HumanEscalationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{0: User, 1: Business}
     */
    private function createMerchantWithBusiness(string $name = 'Test Store'): array
    {
        $user = User::factory()->create();
        $plan = Plan::create([
            'name' => 'Pro Plan',
            'type' => 'premium',
            'max_businesses' => 5,
            'monthly_message_quota' => 10000,
            'monthly_ai_quota' => 5000,
            'included_ai_credit_egp' => 50.00,
            'price_monthly' => 500,
            'price_yearly' => 5000,
            'is_active' => true,
        ]);
        $user->subscriptions()->create([
            'plan_id' => $plan->id,
            'status' => 'active',
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addMonth(),
        ]);

        $business = Business::create([
            'user_id' => $user->id,
            'name' => $name,
        ]);

        return [$user, $business];
    }

    private function createConversation(Business $business, string $senderId, string $name = 'عميل', array $overrides = []): Conversation
    {
        $contact = Contact::create([
            'business_id' => $business->id,
            'platform' => 'whatsapp',
            'platform_sender_id' => $senderId,
            'name' => $name,
            'phone' => $senderId,
        ]);

        return Conversation::create(array_merge([
            'business_id' => $business->id,
            'contact_id' => $contact->id,
            'platform' => 'whatsapp',
            'status' => 'open',
            'ai_enabled' => true,
            'last_message_at' => now(),
        ], $overrides));
    }

    public function test_escalation_tag_is_stripped_pauses_ai_flags_conversation_and_broadcasts_event(): void
    {
        Queue::fake([SendOutboundMessageJob::class]);
        Event::fake([ConversationUpdated::class]);

        [, $business] = $this->createMerchantWithBusiness('Escalation Store');
        $conversation = $this->createConversation($business, '201000000001', 'محمد');

        $rawAiReply = 'نعتذر لحضرتك بشدة، سيتواصل معك أحد ممثلي خدمة العملاء حالاً. <escalate reason="angry" />';

        $message = app(AutoReplyService::class)->dispatchBotReply(
            $conversation,
            $rawAiReply,
            'AI Assistant auto-reply',
            true
        );

        $this->assertStringNotContainsString('<escalate', $message->body);
        $this->assertStringContainsString('نعتذر لحضرتك بشدة', $message->body);

        $conversation->refresh();
        $this->assertTrue((bool) $conversation->needs_human_attention);
        $this->assertSame('angry', $conversation->escalation_reason);
        $this->assertNotNull($conversation->ai_paused_until);
        $this->assertTrue($conversation->ai_paused_until->greaterThan(now()->addHours(3)->addMinutes(50)));
        $this->assertTrue($conversation->ai_paused_until->lessThanOrEqualTo(now()->addHours(4)->addMinutes(1)));

        Event::assertDispatched(ConversationUpdated::class, function (ConversationUpdated $event) use ($conversation): bool {
            $payload = $event->broadcastWith()['conversation'] ?? [];

            return $event->conversation->id === $conversation->id
                && ($payload['needs_human_attention'] ?? false) === true
                && ($payload['escalation_reason'] ?? null) === 'angry'
                && ! empty($payload['ai_paused_until']);
        });
    }

    public function test_subsequent_inbound_message_while_ai_paused_does_not_trigger_ai_reply(): void
    {
        Queue::fake([ProcessBufferedAiReplyJob::class]);

        [, $business] = $this->createMerchantWithBusiness('Paused AI Store');
        BusinessAiSetting::create([
            'business_id' => $business->id,
            'ai_enabled' => true,
            'auto_reply_platforms' => ['whatsapp'],
            'working_hours_only' => false,
        ]);

        $conversation = $this->createConversation($business, '201000000002', 'علي', [
            'needs_human_attention' => true,
            'escalation_reason' => 'complaint',
            'ai_paused_until' => now()->addHours(4),
        ]);

        $inbound = $conversation->messages()->create([
            'sender_type' => 'contact',
            'body' => 'فيه حد هيرد عليا؟',
            'type' => 'text',
            'status' => 'delivered',
        ]);

        $result = app(AutoReplyService::class)->handleInboundDirectMessage($conversation, $inbound);

        $this->assertNull($result);
        Queue::assertNotPushed(ProcessBufferedAiReplyJob::class);
    }

    public function test_resolve_escalation_endpoint_clears_flags_and_enforces_tenant_isolation(): void
    {
        Event::fake([ConversationUpdated::class]);

        [$userA, $businessA] = $this->createMerchantWithBusiness('Store A');
        [$userB, $businessB] = $this->createMerchantWithBusiness('Store B');

        $conversationA = $this->createConversation($businessA, '201000000003', 'سارة', [
            'needs_human_attention' => true,
            'escalation_reason' => 'payment_receipt',
            'ai_paused_until' => now()->addHours(4),
        ]);

        $conversationB = $this->createConversation($businessB, '201000000004', 'خالد', [
            'needs_human_attention' => true,
            'escalation_reason' => 'angry',
            'ai_paused_until' => now()->addHours(4),
        ]);

        Sanctum::actingAs($userA);

        // Tenant isolation: Merchant A cannot resolve Merchant B's conversation
        $this->withHeader('X-Business-Id', $businessA->id)
            ->patchJson("/api/v1/inbox/{$conversationB->id}/resolve-escalation")
            ->assertForbidden();

        $conversationB->refresh();
        $this->assertTrue((bool) $conversationB->needs_human_attention);
        $this->assertSame('angry', $conversationB->escalation_reason);

        // Merchant A resolves own conversation
        $response = $this->withHeader('X-Business-Id', $businessA->id)
            ->patchJson("/api/v1/inbox/{$conversationA->id}/resolve-escalation");

        $response->assertOk()
            ->assertJsonPath('data.conversation.needs_human_attention', false)
            ->assertJsonPath('data.conversation.escalation_reason', null)
            ->assertJsonPath('data.conversation.ai_paused_until', null);

        $conversationA->refresh();
        $this->assertFalse((bool) $conversationA->needs_human_attention);
        $this->assertNull($conversationA->escalation_reason);
        $this->assertNull($conversationA->ai_paused_until);

        Event::assertDispatched(ConversationUpdated::class, function (ConversationUpdated $event) use ($conversationA): bool {
            return $event->conversation->id === $conversationA->id
                && $event->conversation->needs_human_attention === false;
        });
    }

    public function test_malformed_escalate_tag_is_stripped_without_throwing(): void
    {
        Queue::fake([SendOutboundMessageJob::class]);
        Event::fake([ConversationUpdated::class]);

        SystemSetting::set('groq_enabled', '1');
        SystemSetting::set('groq_api_key', 'test-groq-key');
        Http::fake([
            '*' => Http::response([
                'choices' => [
                    ['message' => ['content' => 'سنراجع طلبك فوراً <escalate reason="unknown_val" />']],
                ],
            ], 200),
        ]);

        [, $business] = $this->createMerchantWithBusiness('Malformed Tag Store');
        $setting = BusinessAiSetting::create([
            'business_id' => $business->id,
            'ai_enabled' => true,
            'auto_reply_platforms' => ['whatsapp'],
        ]);
        $conversation = $this->createConversation($business, '201000000005', 'منى');

        $extracted = AiService::extractEscalationFromReply('أهلاً بك <escalate reason="angry');
        $this->assertSame('أهلاً بك', $extracted['clean_reply']);
        $this->assertTrue($extracted['escalate']);
        $this->assertSame('complaint', $extracted['reason']);

        $suggested = app(AiService::class)->suggestReply($conversation, $setting);
        $this->assertSame('سنراجع طلبك فوراً', $suggested);

        $message = app(AutoReplyService::class)->dispatchBotReply(
            $conversation,
            'تم تحويل رسالتك <escalate reason="broken_unclosed',
            'AI Assistant auto-reply',
            true
        );

        $this->assertStringNotContainsString('<escalate', $message->body);
        $this->assertStringContainsString('تم تحويل رسالتك', $message->body);

        $conversation->refresh();
        $this->assertTrue((bool) $conversation->needs_human_attention);
        $this->assertSame('complaint', $conversation->escalation_reason);
    }

    public function test_escalated_conversations_are_sorted_first_in_inbox_index(): void
    {
        [$user, $business] = $this->createMerchantWithBusiness('Sorting Store');

        $normalNewest = $this->createConversation($business, '201000000010', 'عادي أحدث', [
            'needs_human_attention' => false,
            'last_message_at' => now()->subMinute(),
        ]);
        $normalOlder = $this->createConversation($business, '201000000011', 'عادي أقدم', [
            'needs_human_attention' => false,
            'last_message_at' => now()->subHours(2),
        ]);
        $escalatedOlder = $this->createConversation($business, '201000000012', 'تصعيد أقدم', [
            'needs_human_attention' => true,
            'escalation_reason' => 'complaint',
            'last_message_at' => now()->subHours(5),
        ]);
        $escalatedNewer = $this->createConversation($business, '201000000013', 'تصعيد أحدث', [
            'needs_human_attention' => true,
            'escalation_reason' => 'angry',
            'last_message_at' => now()->subHours(3),
        ]);

        Sanctum::actingAs($user);

        $response = $this->withHeader('X-Business-Id', $business->id)
            ->getJson('/api/v1/inbox');

        $response->assertOk();
        $ids = collect($response->json('data'))->pluck('id')->all();

        $this->assertSame([
            $escalatedNewer->id,
            $escalatedOlder->id,
            $normalNewest->id,
            $normalOlder->id,
        ], $ids);
    }
}
