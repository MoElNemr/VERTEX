<?php

namespace Tests\Feature;

use App\Jobs\ProcessBufferedAiReplyJob;
use App\Models\Business;
use App\Models\BusinessAiSetting;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Plan;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\AiBillingService;
use App\Services\AiService;
use App\Services\AutoReplyService;
use App\Services\DashboardService;
use App\Services\MessageQuotaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AiBillingWalletTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        SystemSetting::set('groq_api_key', 'gsk_test_billing_key', 'groq');
        SystemSetting::set('groq_enabled', true, 'groq');
    }

    public function test_calculates_exact_cost_with_exchange_rate_and_markup_and_logs_usage(): void
    {
        $billing = app(AiBillingService::class);
        $billing->updatePricingSettings(54.00, 15.00, [
            'llama-3.1-8b-instant' => [
                'input_price_per_1m_usd' => 0.05,
                'output_price_per_1m_usd' => 0.08,
            ],
            'llama-3.3-70b-versatile' => [
                'input_price_per_1m_usd' => 0.59,
                'output_price_per_1m_usd' => 0.79,
            ],
        ]);

        // llama-3.3-70b-versatile: 100k prompt ($0.059) + 50k completion ($0.0395) = $0.0985
        // EGP = 0.0985 * 54 * 1.15 = 6.11685 (IEEE-754: 6.1168499999...) -> rounded 6.1168
        $calc70b = $billing->calculateCost('llama-3.3-70b-versatile', 100_000, 50_000);
        $this->assertEquals(0.0985, $calc70b['raw_cost_usd']);
        $this->assertEquals(54.0, $calc70b['exchange_rate']);
        $this->assertEquals(15.0, $calc70b['markup_percentage']);
        $this->assertEquals(6.1168, $calc70b['charged_cost_egp']);

        // llama-3.1-8b-instant: 200k prompt ($0.01) + 100k completion ($0.008) = $0.018
        // EGP = 0.018 * 54 * 1.15 = 1.1178
        $calc8b = $billing->calculateCost('llama-3.1-8b-instant', 200_000, 100_000);
        $this->assertEquals(0.018, $calc8b['raw_cost_usd']);
        $this->assertEquals(1.1178, $calc8b['charged_cost_egp']);

        $owner = User::factory()->create();
        $business = Business::create([
            'user_id' => $owner->id,
            'name' => 'Wallet Store',
            'free_ai_balance' => 20.0000,
            'paid_ai_balance' => 0.0000,
        ]);

        $log = $billing->deductAndLog($business->id, 'llama-3.3-70b-versatile', 100_000, 50_000);

        $this->assertSame('free', $log->deducted_from);
        $this->assertDatabaseHas('ai_usage_logs', [
            'id' => $log->id,
            'tenant_id' => $business->id,
            'model' => 'llama-3.3-70b-versatile',
            'prompt_tokens' => 100_000,
            'completion_tokens' => 50_000,
            'charged_cost_egp' => 6.1168,
            'deducted_from' => 'free',
        ]);
        $this->assertEquals(13.8832, (float) $business->fresh()->free_ai_balance);
    }

    public function test_deduction_order_free_then_split_then_paid_and_floors_at_zero(): void
    {
        $billing = app(AiBillingService::class);
        $billing->updatePricingSettings(50.00, 0.00, [
            'llama-3.3-70b-versatile' => [
                'input_price_per_1m_usd' => 1.00,
                'output_price_per_1m_usd' => 1.00,
            ],
        ]);
        // Cost for (100k, 0) = $0.10 * 50 = 5.0000 EGP exact per call

        $owner = User::factory()->create();
        $business = Business::create([
            'user_id' => $owner->id,
            'name' => 'Order Store',
            'free_ai_balance' => 7.0000,
            'paid_ai_balance' => 6.0000,
        ]);

        // 1. Free only: 7 -> 2 free, 6 paid
        $log1 = $billing->deductAndLog($business->id, 'llama-3.3-70b-versatile', 100_000, 0);
        $this->assertSame('free', $log1->deducted_from);
        $this->assertEquals(2.0, (float) $business->fresh()->free_ai_balance);
        $this->assertEquals(6.0, (float) $business->fresh()->paid_ai_balance);

        // 2. Split: deduct 5 from 2 free + 3 paid -> 0 free, 3 paid
        $log2 = $billing->deductAndLog($business->id, 'llama-3.3-70b-versatile', 100_000, 0);
        $this->assertSame('split', $log2->deducted_from);
        $this->assertEquals(0.0, (float) $business->fresh()->free_ai_balance);
        $this->assertEquals(3.0, (float) $business->fresh()->paid_ai_balance);

        // 3. Paid only (and floored at 0): deduct 5 from 3 paid -> 0 free, 0 paid (never negative!) + paused
        $log3 = $billing->deductAndLog($business->id, 'llama-3.3-70b-versatile', 100_000, 0);
        $this->assertSame('paid', $log3->deducted_from);
        $this->assertEquals(0.0, (float) $business->fresh()->free_ai_balance);
        $this->assertEquals(0.0, (float) $business->fresh()->paid_ai_balance);

        $setting = BusinessAiSetting::withoutGlobalScopes()->where('business_id', $business->id)->first();
        $this->assertNotNull($setting);
        $this->assertTrue((bool) $setting->ai_paused_for_billing);
        $this->assertSame('insufficient_balance', $setting->ai_pause_reason);
    }

    public function test_zero_balance_aborts_ai_call_and_queue_job_gracefully(): void
    {
        Http::fake();

        $owner = User::factory()->create();
        $business = Business::create([
            'user_id' => $owner->id,
            'name' => 'Empty Wallet Store',
            'free_ai_balance' => 0,
            'paid_ai_balance' => 0,
        ]);
        $aiSetting = BusinessAiSetting::create([
            'business_id' => $business->id,
            'ai_enabled' => true,
            'ai_model' => 'llama-3.3-70b-versatile',
            'auto_reply_platforms' => ['whatsapp'],
        ]);
        $contact = Contact::create([
            'business_id' => $business->id,
            'platform' => 'whatsapp',
            'platform_sender_id' => '201099990001',
        ]);
        $conversation = Conversation::create([
            'business_id' => $business->id,
            'contact_id' => $contact->id,
            'platform' => 'whatsapp',
            'status' => 'open',
            'ai_enabled' => true,
            'last_message_at' => now(),
        ]);

        // Direct AiService call aborts cleanly
        $result = app(AiService::class)->autoReply($conversation, $aiSetting, 'السلام عليكم');
        $this->assertNull($result);
        Http::assertNothingSent();

        // Queue job aborts cleanly without throwing
        $autoReply = app(AutoReplyService::class);
        $token = $autoReply->enqueueAiBuffer($conversation, 'محتاج تفاصيل');
        (new ProcessBufferedAiReplyJob($conversation->id, $token))->handle(
            $autoReply,
            app(AiService::class),
            app(MessageQuotaService::class)
        );
        Http::assertNothingSent();

        $setting = BusinessAiSetting::withoutGlobalScopes()->where('business_id', $business->id)->first();
        $this->assertTrue((bool) $setting->ai_paused_for_billing);
        $this->assertSame('insufficient_balance', $setting->ai_pause_reason);
    }

    public function test_package_credit_superadmin_pricing_and_manual_wallet_adjustment(): void
    {
        $admin = User::factory()->create(['is_super_admin' => true]);
        $owner = User::factory()->unpaid()->create();
        $plan = Plan::create([
            'name' => 'Growth AI Plan',
            'type' => 'premium',
            'monthly_message_quota' => 5000,
            'monthly_ai_quota' => 1000,
            'included_ai_credit_egp' => 125.5000,
            'price_monthly' => 500,
            'price_yearly' => 5000,
            'is_active' => true,
        ]);

        $business = Business::create([
            'user_id' => $owner->id,
            'name' => 'Subscribed Store',
            'free_ai_balance' => 0,
            'paid_ai_balance' => 0,
        ]);

        // Subscribing automatically credits free_ai_balance from plan.included_ai_credit_egp
        $owner->subscriptions()->create([
            'plan_id' => $plan->id,
            'status' => 'active',
            'starts_at' => now()->subMinute(),
            'ends_at' => now()->addMonth(),
        ]);

        $this->assertEquals(125.5, (float) $business->fresh()->free_ai_balance);

        Sanctum::actingAs($admin, ['role:super_admin']);

        // Super Admin updates dynamic pricing settings
        $this->postJson('/api/v1/admin/settings/ai-pricing', [
            'usd_to_egp_rate' => 56.5,
            'ai_markup_percentage' => 20,
            'models' => [
                'llama-3.1-8b-instant' => [
                    'input_price_per_1m_usd' => 0.06,
                    'output_price_per_1m_usd' => 0.10,
                ],
                'llama-3.3-70b-versatile' => [
                    'input_price_per_1m_usd' => 0.65,
                    'output_price_per_1m_usd' => 0.85,
                ],
            ],
        ])->assertOk()
            ->assertJsonPath('data.aiPricing.usd_to_egp_rate', 56.5)
            ->assertJsonPath('data.aiPricing.ai_markup_percentage', 20);

        // Manually drain to zero (triggers billing pause), then top up paid balance to unpause
        BusinessAiSetting::withoutGlobalScopes()->updateOrCreate(
            ['business_id' => $business->id],
            ['ai_paused_for_billing' => true, 'ai_pause_reason' => 'insufficient_balance']
        );

        $this->postJson("/api/v1/admin/businesses/{$business->id}/ai-wallet", [
            'balance_type' => 'paid',
            'operation' => 'add',
            'amount' => 75.25,
        ])->assertOk()
            ->assertJsonPath('data.business.paid_ai_balance', '75.2500');

        $this->assertFalse((bool) BusinessAiSetting::withoutGlobalScopes()->where('business_id', $business->id)->value('ai_paused_for_billing'));

        // Non-admin blocked
        Sanctum::actingAs($owner, ['role:owner']);
        $this->postJson('/api/v1/admin/settings/ai-pricing', [
            'usd_to_egp_rate' => 10,
            'ai_markup_percentage' => 0,
            'models' => [
                'llama-3.1-8b-instant' => ['input_price_per_1m_usd' => 0.05, 'output_price_per_1m_usd' => 0.08],
            ],
        ])->assertForbidden();
    }

    public function test_atomic_deductions_conserve_exact_balance_and_dashboard_isolates_tenant_wallet(): void
    {
        $billing = app(AiBillingService::class);
        $billing->updatePricingSettings(50.00, 10.00, [
            'llama-3.1-8b-instant' => [
                'input_price_per_1m_usd' => 0.20,
                'output_price_per_1m_usd' => 0.20,
            ],
        ]);
        // Per call (10k, 10k): raw = 0.004 USD -> EGP = 0.004 * 50 * 1.1 = 0.2200

        $ownerA = User::factory()->create();
        $ownerB = User::factory()->create();

        $businessA = Business::create([
            'user_id' => $ownerA->id,
            'name' => 'Store A',
            'free_ai_balance' => 1.0000,
            'paid_ai_balance' => 1.0000,
        ]);
        $businessB = Business::create([
            'user_id' => $ownerB->id,
            'name' => 'Store B',
            'free_ai_balance' => 99.0000,
            'paid_ai_balance' => 0.0000,
        ]);

        // 6 sequential atomic deductions: 6 * 0.22 = 1.3200 total -> free 0.0000, paid 0.6800
        for ($i = 0; $i < 6; $i++) {
            $billing->deductAndLog($businessA->id, 'llama-3.1-8b-instant', 10_000, 10_000);
        }

        $businessA->refresh();
        $this->assertEquals(0.0, (float) $businessA->free_ai_balance);
        $this->assertEquals(0.68, (float) $businessA->paid_ai_balance);
        $this->assertCount(6, $businessA->aiUsageLogs);
        $this->assertCount(0, $businessB->aiUsageLogs);

        $dashboardA = app(DashboardService::class)->getDashboardPayload($businessA)['ai_wallet'];
        $this->assertEquals(0.0, $dashboardA['free_ai_balance']);
        $this->assertEquals(0.68, $dashboardA['paid_ai_balance']);
        $this->assertEquals(0.68, $dashboardA['total_ai_balance']);
        $this->assertFalse($dashboardA['is_empty']);
        $this->assertCount(6, $dashboardA['usage_logs']);

        $dashboardB = app(DashboardService::class)->getDashboardPayload($businessB)['ai_wallet'];
        $this->assertEquals(99.0, $dashboardB['free_ai_balance']);
        $this->assertCount(0, $dashboardB['usage_logs']);
    }
}
