<?php

namespace Tests\Feature;

use App\Events\ConversationUpdated;
use App\Jobs\SendOrderWebhookJob;
use App\Jobs\SendOutboundMessageJob;
use App\Models\Business;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Order;
use App\Models\Plan;
use App\Models\TeamMember;
use App\Models\User;
use App\Services\AiService;
use App\Services\AutoReplyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OrderCaptureTest extends TestCase
{
    use RefreshDatabase;

    private function createMerchantWithBusiness(string $name = 'Test Store', ?string $webhookUrl = null): array
    {
        $user = User::factory()->create();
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
        $user->subscriptions()->create([
            'plan_id' => $plan->id,
            'status' => 'active',
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addMonth(),
        ]);

        $business = Business::create([
            'user_id' => $user->id,
            'name' => $name,
            'order_webhook_url' => $webhookUrl,
        ]);

        return [$user, $business];
    }

    public function test_can_create_list_filter_and_view_orders_with_tenant_isolation(): void
    {
        [$userA, $businessA] = $this->createMerchantWithBusiness('Store A');
        [$userB, $businessB] = $this->createMerchantWithBusiness('Store B');

        $pendingOrder = Order::factory()->pending()->create([
            'business_id' => $businessA->id,
            'customer_name' => 'أحمد علي',
            'customer_phone' => '01011112222',
            'source_platform' => 'whatsapp',
            'created_at' => now()->subDays(1),
        ]);

        $confirmedOrder = Order::factory()->confirmed()->create([
            'business_id' => $businessA->id,
            'customer_name' => 'منى حسن',
            'customer_phone' => '01033334444',
            'source_platform' => 'instagram',
            'created_at' => now()->subDays(10),
        ]);

        $otherTenantOrder = Order::factory()->pending()->create([
            'business_id' => $businessB->id,
            'customer_name' => 'عميل متجر آخر',
            'source_platform' => 'whatsapp',
        ]);

        Sanctum::actingAs($userA);

        // Create via API
        $createResponse = $this->withHeader('X-Business-Id', $businessA->id)
            ->postJson('/api/v1/orders', [
                'customer_name' => 'خالد محمود',
                'customer_phone' => '01122334455',
                'governorate' => 'القاهرة',
                'address' => 'مدينة نصر',
                'items' => [
                    ['name' => 'تيشيرت قطن', 'quantity' => 2, 'price' => 250],
                ],
                'source_platform' => 'facebook',
            ]);

        $createResponse->assertStatus(201)
            ->assertJsonPath('data.order.customer_name', 'خالد محمود')
            ->assertJsonPath('data.order.total_amount', '500.00')
            ->assertJsonPath('data.order.status', 'pending');

        // Filter by status
        $this->withHeader('X-Business-Id', $businessA->id)
            ->getJson('/api/v1/orders?status=confirmed')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $confirmedOrder->id);

        // Filter by platform
        $this->withHeader('X-Business-Id', $businessA->id)
            ->getJson('/api/v1/orders?platform=whatsapp')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $pendingOrder->id);

        // Filter by date range
        $this->withHeader('X-Business-Id', $businessA->id)
            ->getJson('/api/v1/orders?date_from='.now()->subDays(2)->toDateString())
            ->assertOk()
            ->assertJsonCount(2, 'data');

        // Cross-tenant isolation
        $this->withHeader('X-Business-Id', $businessA->id)
            ->getJson("/api/v1/orders/{$otherTenantOrder->id}")
            ->assertForbidden();

        $this->withHeader('X-Business-Id', $businessA->id)
            ->patchJson("/api/v1/orders/{$otherTenantOrder->id}/status", ['status' => 'confirmed'])
            ->assertForbidden();

        $this->assertDatabaseHas('orders', [
            'id' => $otherTenantOrder->id,
            'status' => 'pending',
        ]);
    }

    public function test_csv_export_escapes_formulas_and_includes_utf8_bom(): void
    {
        [$user, $business] = $this->createMerchantWithBusiness('Export Store');

        Order::factory()->create([
            'business_id' => $business->id,
            'customer_name' => '=SUM(A1)',
            'customer_phone' => '+201012345678',
            'notes' => '@cmd|calc',
            'source_platform' => 'whatsapp',
        ]);

        Sanctum::actingAs($user);

        $response = $this->withHeader('X-Business-Id', $business->id)
            ->get('/api/v1/orders/export');

        $response->assertOk();
        $content = $response->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        $this->assertStringContainsString("'=SUM(A1)", $content);
        $this->assertStringContainsString("'+201012345678", $content);
        $this->assertStringContainsString("'@cmd|calc", $content);
    }

    public function test_auto_reply_extracts_order_json_and_strips_tag_from_customer_message(): void
    {
        Queue::fake([SendOutboundMessageJob::class]);
        Event::fake([ConversationUpdated::class]);

        [$user, $business] = $this->createMerchantWithBusiness('AI Store');
        // Ensure team member ID does not collide with users.id (only 1 user exists)
        TeamMember::create([
            'user_id' => $user->id,
            'name' => 'Filler Agent',
            'email' => 'filler.order@example.com',
            'password' => 'password123',
            'role' => 'agent',
            'is_active' => true,
        ]);
        $agent = TeamMember::create([
            'user_id' => $user->id,
            'name' => 'سارة مبيعات',
            'email' => 'sara.order@example.com',
            'password' => 'password123',
            'role' => 'agent',
            'is_active' => true,
        ]);
        $agent->businesses()->attach($business->id, ['role' => 'agent']);
        $this->assertFalse(User::where('id', $agent->id)->exists());

        $contact = Contact::create([
            'business_id' => $business->id,
            'platform' => 'whatsapp',
            'platform_sender_id' => '201012345678',
            'name' => 'أحمد',
            'phone' => '201012345678',
        ]);
        $conversation = Conversation::create([
            'business_id' => $business->id,
            'contact_id' => $contact->id,
            'platform' => 'whatsapp',
            'status' => 'open',
            'ai_enabled' => true,
            'assigned_to' => $agent->id,
        ]);

        $rawAiReply = 'تمام يا فندم، تم تسجيل طلبك وهنتواصل معاك للتأكيد! <order_json>{"customer_name":"أحمد محمد","customer_phone":"01099998888","governorate":"الجيزة","address":"الدقي","items":[{"name":"هودي أسود","quantity":2,"price":450}],"total_amount":900,"currency":"EGP","notes":"مقاس L"}</order_json>';

        $message = app(AutoReplyService::class)->dispatchBotReply(
            $conversation,
            $rawAiReply,
            'AI Assistant auto-reply',
            true
        );

        $this->assertStringNotContainsString('<order_json>', $message->body);
        $this->assertStringNotContainsString('</order_json>', $message->body);
        $this->assertStringContainsString('تم تسجيل طلبك', $message->body);

        $this->assertDatabaseHas('orders', [
            'business_id' => $business->id,
            'conversation_id' => $conversation->id,
            'contact_id' => $contact->id,
            'customer_name' => 'أحمد محمد',
            'customer_phone' => '01099998888',
            'governorate' => 'الجيزة',
            'total_amount' => 900.00,
            'status' => 'pending',
            'source_platform' => 'whatsapp',
            'assigned_to' => $agent->id,
        ]);

        Event::assertDispatched(ConversationUpdated::class, function (ConversationUpdated $event) use ($conversation): bool {
            return $event->conversation->id === $conversation->id;
        });

        // Manual order creation via API with conversation_id should inherit assigned_to
        Sanctum::actingAs($user);
        $this->withHeader('X-Business-Id', $business->id)
            ->postJson('/api/v1/orders', [
                'conversation_id' => $conversation->id,
                'customer_name' => 'محمود سعيد',
                'customer_phone' => '01055556666',
                'items' => [
                    ['name' => 'قميص أبيض', 'quantity' => 1, 'price' => 300],
                ],
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.order.assigned_to', $agent->id)
            ->assertJsonPath('data.order.assigned_agent.id', $agent->id)
            ->assertJsonPath('data.order.assigned_agent.name', 'سارة مبيعات');
    }

    public function test_malformed_order_json_does_not_throw_and_is_stripped(): void
    {
        Queue::fake([SendOutboundMessageJob::class]);

        [, $business] = $this->createMerchantWithBusiness('Malformed Store');
        $contact = Contact::create([
            'business_id' => $business->id,
            'platform' => 'telegram',
            'platform_sender_id' => 'tg_123',
            'name' => 'سارة',
        ]);
        $conversation = Conversation::create([
            'business_id' => $business->id,
            'contact_id' => $contact->id,
            'platform' => 'telegram',
            'status' => 'open',
            'ai_enabled' => true,
        ]);

        $extracted = AiService::extractOrderFromReply('أهلاً بك <order_json>{broken');
        $this->assertSame('أهلاً بك', $extracted['clean_reply']);
        $this->assertNull($extracted['order']);

        $message = app(AutoReplyService::class)->dispatchBotReply(
            $conversation,
            'تم استلام رسالتك <order_json>{broken json without closing',
            'AI Assistant auto-reply',
            true
        );

        $this->assertStringNotContainsString('<order_json>', $message->body);
        $this->assertStringContainsString('تم استلام رسالتك', $message->body);
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_webhook_job_dispatched_only_when_transitioning_to_confirmed_with_url(): void
    {
        Queue::fake([SendOrderWebhookJob::class]);
        Http::fake();

        [$userWithHook, $businessWithHook] = $this->createMerchantWithBusiness('Hook Store', 'https://example.com/webhooks/orders');
        $order = Order::factory()->pending()->create(['business_id' => $businessWithHook->id]);

        Sanctum::actingAs($userWithHook);

        // Moving to shipped should NOT dispatch webhook
        $this->withHeader('X-Business-Id', $businessWithHook->id)
            ->patchJson("/api/v1/orders/{$order->id}/status", ['status' => 'shipped'])
            ->assertOk();
        Queue::assertNotPushed(SendOrderWebhookJob::class);

        // Transitioning to confirmed MUST dispatch webhook
        $this->withHeader('X-Business-Id', $businessWithHook->id)
            ->patchJson("/api/v1/orders/{$order->id}/status", ['status' => 'confirmed'])
            ->assertOk();
        Queue::assertPushed(SendOrderWebhookJob::class, 1);

        // Updating while already confirmed should NOT re-dispatch
        $this->withHeader('X-Business-Id', $businessWithHook->id)
            ->patchJson("/api/v1/orders/{$order->id}/status", ['status' => 'confirmed'])
            ->assertOk();
        Queue::assertPushed(SendOrderWebhookJob::class, 1);

        // Business without webhook URL should NOT dispatch
        [$userNoHook, $businessNoHook] = $this->createMerchantWithBusiness('No Hook Store', null);
        $orderNoHook = Order::factory()->pending()->create(['business_id' => $businessNoHook->id]);

        Sanctum::actingAs($userNoHook);
        $this->withHeader('X-Business-Id', $businessNoHook->id)
            ->patchJson("/api/v1/orders/{$orderNoHook->id}/status", ['status' => 'confirmed'])
            ->assertOk();
        Queue::assertPushed(SendOrderWebhookJob::class, 1);

        // Webhook settings endpoint updates URL
        $this->withHeader('X-Business-Id', $businessNoHook->id)
            ->patchJson('/api/v1/orders/webhook-settings', ['order_webhook_url' => 'https://hooks.merchant.test/order'])
            ->assertOk()
            ->assertJsonPath('data.order_webhook_url', 'https://hooks.merchant.test/order');

        // Execute job directly against fake HTTP
        (new SendOrderWebhookJob($order->id))->handle();
        Http::assertSent(function ($request): bool {
            return $request->url() === 'https://example.com/webhooks/orders'
                && ($request['event'] ?? null) === 'order.confirmed';
        });
    }
}
