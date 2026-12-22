<?php

namespace Tests\Feature;

use App\Events\MessageSent;
use App\Jobs\SendIdleFollowUpsJob;
use App\Jobs\SendOutboundMessageJob;
use App\Models\Business;
use App\Models\BusinessAiSetting;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Plan;
use App\Models\User;
use App\Services\MessageQuotaService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AutomatedFollowUpTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{0: User, 1: Business}
     */
    private function createMerchantWithBusiness(
        string $name = 'FollowUp Store',
        bool $activeSubscription = true,
        ?int $messagesLimit = 1000,
        int $messagesUsed = 0
    ): array {
        $user = $activeSubscription
            ? User::factory()->create()
            : User::factory()->unpaid()->create();
        $plan = Plan::create([
            'name' => 'Pro Plan',
            'type' => 'premium',
            'max_businesses' => 5,
            'monthly_message_quota' => 10000,
            'monthly_ai_quota' => 5000,
            'price_monthly' => 500,
            'price_yearly' => 5000,
            'is_active' => true,
        ]);

        if ($activeSubscription) {
            $user->subscriptions()->delete();
            $user->subscriptions()->create([
                'plan_id' => $plan->id,
                'status' => 'active',
                'starts_at' => now()->subDay(),
                'ends_at' => now()->addMonth(),
                'messages_limit' => $messagesLimit,
                'messages_used' => $messagesUsed,
            ]);
        }

        $business = Business::create([
            'user_id' => $user->id,
            'name' => $name,
        ]);

        return [$user, $business];
    }

    private function createConversationWithMessages(
        Business $business,
        string $platform,
        string $senderId,
        int $contactHoursAgo,
        int $lastBotHoursAgo,
        array $conversationOverrides = []
    ): Conversation {
        $contact = Contact::create([
            'business_id' => $business->id,
            'platform' => $platform,
            'platform_sender_id' => $senderId,
            'name' => 'عميل',
            'phone' => $platform === 'whatsapp' ? $senderId : null,
        ]);

        $conversation = Conversation::create(array_merge([
            'business_id' => $business->id,
            'contact_id' => $contact->id,
            'platform' => $platform,
            'status' => 'open',
            'ai_enabled' => true,
            'needs_human_attention' => false,
            'last_message_at' => now()->subHours($lastBotHoursAgo),
        ], $conversationOverrides));

        $contactMsg = Message::create([
            'conversation_id' => $conversation->id,
            'sender_type' => 'contact',
            'body' => 'بكم السعر؟',
            'type' => 'text',
            'status' => 'delivered',
        ]);
        $contactMsg->forceFill([
            'created_at' => now()->subHours($contactHoursAgo),
            'updated_at' => now()->subHours($contactHoursAgo),
        ])->saveQuietly();

        $botMsg = Message::create([
            'conversation_id' => $conversation->id,
            'sender_type' => 'bot',
            'body' => 'السعر 500 جنيه مع شحن مجاني.',
            'type' => 'text',
            'status' => 'sent',
        ]);
        $botMsg->forceFill([
            'created_at' => now()->subHours($lastBotHoursAgo),
            'updated_at' => now()->subHours($lastBotHoursAgo),
        ])->saveQuietly();

        return $conversation->fresh();
    }

    public function test_merchant_can_save_followup_settings_and_delay_is_validated(): void
    {
        [$user, $business] = $this->createMerchantWithBusiness();
        Sanctum::actingAs($user);

        $invalid = $this->postJson("/api/v1/businesses/{$business->id}/ai-settings", [
            'followup_enabled' => true,
            'followup_delay_hours' => 21,
            'followup_message' => 'تذكير بالطلب',
        ]);
        $invalid->assertStatus(422)
            ->assertJsonValidationErrors(['followup_delay_hours']);

        $valid = $this->postJson("/api/v1/businesses/{$business->id}/ai-settings", [
            'ai_enabled' => true,
            'followup_enabled' => true,
            'followup_delay_hours' => 5,
            'followup_message' => 'أهلاً بك، هل ما زلت مهتماً بالمنتج؟',
        ]);
        $valid->assertOk()
            ->assertJsonPath('data.aiSetting.followup_enabled', true)
            ->assertJsonPath('data.aiSetting.followup_delay_hours', 5)
            ->assertJsonPath('data.aiSetting.followup_message', 'أهلاً بك، هل ما زلت مهتماً بالمنتج؟');

        $this->assertDatabaseHas('business_ai_settings', [
            'business_id' => $business->id,
            'followup_enabled' => true,
            'followup_delay_hours' => 5,
            'followup_message' => 'أهلاً بك، هل ما زلت مهتماً بالمنتج؟',
        ]);
    }

    public function test_eligible_idle_open_conversation_sends_followup_and_does_not_double_send(): void
    {
        Queue::fake([SendOutboundMessageJob::class]);
        Event::fake([MessageSent::class]);

        [, $business] = $this->createMerchantWithBusiness();
        BusinessAiSetting::create([
            'business_id' => $business->id,
            'followup_enabled' => true,
            'followup_delay_hours' => 3,
            'followup_message' => 'هل تحتاج أي مساعدة لإتمام طلبك؟',
        ]);

        $conversation = $this->createConversationWithMessages(
            $business,
            'whatsapp',
            '201000000010',
            contactHoursAgo: 5,
            lastBotHoursAgo: 4
        );

        (new SendIdleFollowUpsJob)->handle(app(MessageQuotaService::class));

        $conversation->refresh();
        $this->assertNotNull($conversation->followup_sent_at);

        $this->assertDatabaseHas('messages', [
            'conversation_id' => $conversation->id,
            'sender_type' => 'bot',
            'body' => 'هل تحتاج أي مساعدة لإتمام طلبك؟',
            'status' => 'pending',
        ]);

        Queue::assertPushed(SendOutboundMessageJob::class, 1);

        // Run again immediately: must NOT double-send
        (new SendIdleFollowUpsJob)->handle(app(MessageQuotaService::class));

        Queue::assertPushed(SendOutboundMessageJob::class, 1);
    }

    public function test_respects_followup_enabled_false(): void
    {
        Queue::fake([SendOutboundMessageJob::class]);
        Event::fake([MessageSent::class]);

        [, $business] = $this->createMerchantWithBusiness();
        BusinessAiSetting::create([
            'business_id' => $business->id,
            'followup_enabled' => false,
            'followup_delay_hours' => 3,
            'followup_message' => 'لن يتم إرسال هذه الرسالة',
        ]);

        $conversation = $this->createConversationWithMessages(
            $business,
            'whatsapp',
            '201000000011',
            contactHoursAgo: 6,
            lastBotHoursAgo: 5
        );

        (new SendIdleFollowUpsJob)->handle(app(MessageQuotaService::class));

        $this->assertNull($conversation->fresh()->followup_sent_at);
        Queue::assertNothingPushed();
    }

    public function test_meta_23_hour_window_rule_is_enforced_for_facebook_and_instagram(): void
    {
        Queue::fake([SendOutboundMessageJob::class]);
        Event::fake([MessageSent::class]);

        [, $business] = $this->createMerchantWithBusiness();
        BusinessAiSetting::create([
            'business_id' => $business->id,
            'followup_enabled' => true,
            'followup_delay_hours' => 3,
            'followup_message' => 'متابعة سريعة لطلبك!',
        ]);

        $fbExpired = $this->createConversationWithMessages(
            $business,
            'facebook',
            'fb_expired_1',
            contactHoursAgo: 24,
            lastBotHoursAgo: 5
        );
        $igExpired = $this->createConversationWithMessages(
            $business,
            'instagram',
            'ig_expired_1',
            contactHoursAgo: 24,
            lastBotHoursAgo: 5
        );

        $fbEligible = $this->createConversationWithMessages(
            $business,
            'facebook',
            'fb_eligible_1',
            contactHoursAgo: 10,
            lastBotHoursAgo: 4
        );
        $igEligible = $this->createConversationWithMessages(
            $business,
            'instagram',
            'ig_eligible_1',
            contactHoursAgo: 10,
            lastBotHoursAgo: 4
        );

        (new SendIdleFollowUpsJob)->handle(app(MessageQuotaService::class));

        $this->assertNull($fbExpired->fresh()->followup_sent_at);
        $this->assertNull($igExpired->fresh()->followup_sent_at);
        $this->assertNotNull($fbEligible->fresh()->followup_sent_at);
        $this->assertNotNull($igEligible->fresh()->followup_sent_at);

        Queue::assertPushed(SendOutboundMessageJob::class, 2);
    }

    public function test_respects_inactive_subscription_and_exhausted_quota(): void
    {
        Queue::fake([SendOutboundMessageJob::class]);
        Event::fake([MessageSent::class]);

        [, $inactiveBusiness] = $this->createMerchantWithBusiness(
            name: 'Inactive Store',
            activeSubscription: false
        );
        BusinessAiSetting::create([
            'business_id' => $inactiveBusiness->id,
            'followup_enabled' => true,
            'followup_delay_hours' => 3,
        ]);
        $inactiveConv = $this->createConversationWithMessages(
            $inactiveBusiness,
            'whatsapp',
            '201000000021',
            contactHoursAgo: 6,
            lastBotHoursAgo: 4
        );

        [, $exhaustedBusiness] = $this->createMerchantWithBusiness(
            name: 'Exhausted Quota Store',
            activeSubscription: true,
            messagesLimit: 10,
            messagesUsed: 10
        );
        BusinessAiSetting::create([
            'business_id' => $exhaustedBusiness->id,
            'followup_enabled' => true,
            'followup_delay_hours' => 3,
        ]);
        $exhaustedConv = $this->createConversationWithMessages(
            $exhaustedBusiness,
            'whatsapp',
            '201000000022',
            contactHoursAgo: 6,
            lastBotHoursAgo: 4
        );

        [, $healthyBusiness] = $this->createMerchantWithBusiness(
            name: 'Healthy Store',
            activeSubscription: true,
            messagesLimit: 100,
            messagesUsed: 5
        );
        BusinessAiSetting::create([
            'business_id' => $healthyBusiness->id,
            'followup_enabled' => true,
            'followup_delay_hours' => 3,
        ]);
        $healthyConv = $this->createConversationWithMessages(
            $healthyBusiness,
            'whatsapp',
            '201000000023',
            contactHoursAgo: 6,
            lastBotHoursAgo: 4
        );

        (new SendIdleFollowUpsJob)->handle(app(MessageQuotaService::class));

        $this->assertNull($inactiveConv->fresh()->followup_sent_at);
        $this->assertNull($exhaustedConv->fresh()->followup_sent_at);
        $this->assertNotNull($healthyConv->fresh()->followup_sent_at);

        Queue::assertPushed(SendOutboundMessageJob::class, 1);
    }

    public function test_followup_job_is_scheduled_every_thirty_minutes(): void
    {
        $schedule = app(Schedule::class);
        $event = collect($schedule->events())->first(function ($item): bool {
            return str_contains((string) $item->description, SendIdleFollowUpsJob::class);
        });

        $this->assertNotNull($event);
        $this->assertSame('*/30 * * * *', $event->expression);
    }
}
