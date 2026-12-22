<?php

namespace Tests\Feature;

use App\Models\PaymentTransaction;
use App\Models\Plan;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FawryPaymentAndRegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Plan::create([
            'name' => 'Standard Unlimited',
            'type' => 'standard',
            'price_monthly' => 0.00,
            'price_yearly' => 0.00,
            'is_active' => true,
        ]);

        Plan::create([
            'name' => 'Premium Unlimited',
            'type' => 'premium',
            'price_monthly' => 99.00,
            'price_yearly' => 990.00,
            'is_active' => true,
        ]);

        config(['services.fawry.security_key' => 'fawry_test_security_key']);
    }

    public function test_fawry_ipn_webhook_rejects_all_payments_when_no_security_key_is_configured(): void
    {
        config(['services.fawry.security_key' => null]);

        $user = User::factory()->create();
        $premiumPlan = Plan::where('type', 'premium')->first();

        PaymentTransaction::create([
            'user_id' => $user->id,
            'plan_id' => $premiumPlan->id,
            'reference_number' => 'SUB_FORGED',
            'amount' => 99.00,
            'currency' => 'EGP',
            'status' => 'pending',
            'payment_method' => 'fawry',
        ]);

        $merchantCode = config('services.fawry.merchant_code');
        foreach (['', 'default_test_key'] as $guessableKey) {
            $forgedSignature = hash('sha256', $merchantCode.'SUB_FORGED'.'111'.'99.00'.'PAID'.$guessableKey);

            $this->postJson('/webhooks/fawry', [
                'merchantCode' => $merchantCode,
                'merchantRefNum' => 'SUB_FORGED',
                'fawryRefNumber' => '111',
                'orderStatus' => 'PAID',
                'paymentAmount' => 99.00,
                'messageSignature' => $forgedSignature,
            ])->assertStatus(403);
        }

        $this->assertDatabaseHas('payment_transactions', [
            'reference_number' => 'SUB_FORGED',
            'status' => 'pending',
        ]);
    }

    public function test_public_plans_endpoint_returns_active_plans(): void
    {
        $response = $this->getJson('/api/v1/public/plans');

        $response->assertStatus(200)
            ->assertJsonCount(2, 'data.plans');
    }

    public function test_user_can_register_with_free_trial_plan(): void
    {
        $standardPlan = Plan::where('type', 'standard')->first();

        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Tarek Ahmed',
            'email' => 'tarek@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'plan_id' => $standardPlan->id,
            'billing_cycle' => 'monthly',
        ]);

        $response->assertCreated()
            ->assertJsonStructure(['data' => ['token', 'bootstrap']]);

        $user = User::where('email', 'tarek@example.com')->first();
        $this->assertNotNull($user);

        // Check active 14-day trial subscription and default store created
        $this->assertDatabaseHas('subscriptions', [
            'user_id' => $user->id,
            'plan_id' => $standardPlan->id,
            'status' => 'trial',
        ]);
        $this->assertDatabaseHas('businesses', [
            'user_id' => $user->id,
            'name' => 'متجر Tarek Ahmed',
        ]);
    }

    public function test_user_registering_with_email_receives_unified_free_trial_without_upfront_fawry_charge(): void
    {
        $premiumPlan = Plan::where('type', 'premium')->first();

        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Khaled Omar',
            'email' => 'khaled@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'plan_id' => $premiumPlan->id,
            'billing_cycle' => 'monthly',
        ]);

        $response->assertCreated()
            ->assertJsonStructure(['data' => ['token', 'bootstrap']]);

        $user = User::where('email', 'khaled@example.com')->first();
        $this->assertNotNull($user);

        $this->assertDatabaseCount('payment_transactions', 0);
        $this->assertDatabaseHas('subscriptions', [
            'user_id' => $user->id,
            'plan_id' => $premiumPlan->id,
            'status' => 'trial',
        ]);
        $this->assertDatabaseHas('businesses', [
            'user_id' => $user->id,
            'name' => 'متجر Khaled Omar',
        ]);
    }

    public function test_fawry_ipn_webhook_activates_subscription_on_payment(): void
    {
        $user = User::factory()->create();
        $premiumPlan = Plan::where('type', 'premium')->first();

        $transaction = PaymentTransaction::create([
            'user_id' => $user->id,
            'plan_id' => $premiumPlan->id,
            'reference_number' => 'SUB_TEST_123',
            'fawry_reference_number' => '987654321',
            'amount' => 99.00,
            'currency' => 'EGP',
            'status' => 'pending',
            'billing_cycle' => 'monthly',
            'payment_method' => 'fawry',
        ]);

        $merchantCode = config('services.fawry.merchant_code', '1014316');
        $securityKey = config('services.fawry.security_key');
        $sigString = $merchantCode.'SUB_TEST_123'.'987654321'.'99.00'.'PAID'.$securityKey;
        $messageSignature = hash('sha256', $sigString);

        $payload = [
            'merchantCode' => $merchantCode,
            'merchantRefNum' => 'SUB_TEST_123',
            'fawryRefNumber' => '987654321',
            'orderStatus' => 'PAID',
            'paymentAmount' => 99.00,
            'messageSignature' => $messageSignature,
        ];

        $response = $this->postJson('/webhooks/fawry', $payload);

        $response->assertStatus(200);
        $response->assertJson(['status' => 'success']);

        // Assert transaction marked paid
        $this->assertDatabaseHas('payment_transactions', [
            'id' => $transaction->id,
            'status' => 'paid',
        ]);

        // Assert user subscription activated
        $this->assertDatabaseHas('subscriptions', [
            'user_id' => $user->id,
            'plan_id' => $premiumPlan->id,
            'status' => 'active',
        ]);
    }

    public function test_fawry_ipn_webhook_rejects_missing_or_invalid_signature(): void
    {
        $user = User::factory()->create();
        $premiumPlan = Plan::where('type', 'premium')->first();

        PaymentTransaction::create([
            'user_id' => $user->id,
            'plan_id' => $premiumPlan->id,
            'reference_number' => 'SUB_SEC_TEST',
            'amount' => 99.00,
            'currency' => 'EGP',
            'status' => 'pending',
            'payment_method' => 'fawry',
        ]);

        // 1. Missing signature -> 403
        $this->postJson('/webhooks/fawry', [
            'merchantRefNum' => 'SUB_SEC_TEST',
            'orderStatus' => 'PAID',
            'paymentAmount' => 99.00,
        ])->assertStatus(403);

        // 2. Invalid signature -> 403
        $this->postJson('/webhooks/fawry', [
            'merchantRefNum' => 'SUB_SEC_TEST',
            'orderStatus' => 'PAID',
            'paymentAmount' => 99.00,
            'messageSignature' => 'invalid_fake_signature_123',
        ])->assertStatus(403);
    }

    public function test_superadmin_can_update_fawry_settings(): void
    {
        $admin = User::factory()->create(['is_super_admin' => true]);
        Sanctum::actingAs($admin, ['role:super_admin']);

        $response = $this->postJson('/api/v1/admin/fawry/settings', [
            'merchant_code' => 'TEST_CODE_999',
            'security_key' => 'SECRET_KEY_123',
            'merchant_wallet' => '01009998887',
            'mode' => 'sandbox',
        ]);

        $response->assertOk();

        $this->assertEquals('TEST_CODE_999', SystemSetting::get('fawry_merchant_code'));
        $this->assertEquals('SECRET_KEY_123', SystemSetting::get('fawry_security_key'));
        $this->assertEquals('01009998887', SystemSetting::get('fawry_merchant_wallet'));
        $this->assertEquals('sandbox', SystemSetting::get('fawry_mode'));
    }

    public function test_user_can_access_subscription_endpoint_and_checkout(): void
    {
        $user = User::factory()->create();
        $premiumPlan = Plan::where('type', 'premium')->first();
        $user->update(['wallet_balance' => (float) $premiumPlan->price_yearly]);
        Sanctum::actingAs($user, ['role:owner']);

        $indexResponse = $this->getJson('/api/v1/subscription');
        $indexResponse->assertStatus(200)
            ->assertJsonStructure(['data' => ['activeSubscription', 'plans', 'wallet', 'manualGateways', 'fawryConfig']]);

        $checkoutResponse = $this->postJson('/api/v1/subscription/checkout', [
            'plan_id' => $premiumPlan->id,
            'billing_cycle' => 'yearly',
        ]);

        $checkoutResponse->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    'activeSubscription',
                    'transaction',
                    'wallet' => ['balance', 'free_ai_balance', 'total_ai_available'],
                ],
                'message',
            ]);
    }

    public function test_registration_succeeds_without_plan_id_and_uses_default_trial_plan(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Adel Mahmoud',
            'email' => 'adel@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertCreated();
        $user = User::where('email', 'adel@example.com')->first();
        $this->assertNotNull($user);
        $this->assertNotNull($user->activeSubscription);
        $this->assertEquals('trial', $user->activeSubscription->status);
    }

    public function test_unpaid_user_enters_read_only_mode_and_cannot_create_business(): void
    {
        $user = User::factory()->unpaid()->create();
        Sanctum::actingAs($user, ['role:owner']);

        $readResponse = $this->getJson('/api/v1/bootstrap');
        $readResponse->assertOk()
            ->assertJsonPath('data.subscription_state.is_active', false)
            ->assertJsonPath('data.subscription_state.is_read_only', true);

        $writeResponse = $this->postJson('/api/v1/businesses', [
            'name' => 'Blocked Store',
        ]);
        $writeResponse->assertStatus(402)
            ->assertJsonPath('code', 'SUBSCRIPTION_READ_ONLY')
            ->assertJsonPath('message', 'انتهى اشتراكك. حسابك في وضع القراءة فقط، يرجى تجديد الباقة للمتابعة.');
    }

    public function test_simulation_is_forbidden_in_live_mode(): void
    {
        $user = User::factory()->create();
        SystemSetting::set('fawry_mode', 'live');
        config(['services.fawry.mode' => 'live']);

        PaymentTransaction::create([
            'user_id' => $user->id,
            'reference_number' => 'SIM_TEST_REF',
            'amount' => 100.00,
            'currency' => 'EGP',
            'status' => 'pending',
            'payment_method' => 'fawry',
        ]);

        Sanctum::actingAs($user, ['role:owner']);

        $response = $this->postJson('/api/v1/subscription/simulate', [
            'reference_number' => 'SIM_TEST_REF',
        ]);

        $response->assertStatus(403)
            ->assertJsonStructure(['message']);
    }

    public function test_simulation_rejects_non_owner(): void
    {
        $owner = User::factory()->create();
        $attacker = User::factory()->create();

        PaymentTransaction::create([
            'user_id' => $owner->id,
            'reference_number' => 'SIM_ATTACK_REF',
            'amount' => 100.00,
            'currency' => 'EGP',
            'status' => 'pending',
            'payment_method' => 'fawry',
        ]);

        Sanctum::actingAs($attacker, ['role:owner']);

        $response = $this->postJson('/api/v1/subscription/simulate', [
            'reference_number' => 'SIM_ATTACK_REF',
        ]);

        $response->assertStatus(404);
        $this->assertDatabaseHas('payment_transactions', [
            'reference_number' => 'SIM_ATTACK_REF',
            'status' => 'pending',
        ]);
    }
}
