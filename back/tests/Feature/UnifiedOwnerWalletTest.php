<?php

namespace Tests\Feature;

use App\Models\AddonPack;
use App\Models\Business;
use App\Models\PaymentTransaction;
use App\Models\Plan;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\WalletTopupRequest;
use App\Models\WalletTransaction;
use App\Services\AiBillingService;
use App\Services\FawryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UnifiedOwnerWalletTest extends TestCase
{
    use RefreshDatabase;

    public function test_fawry_wallet_topup_is_idempotent_and_credits_ledger_once(): void
    {
        Http::fake([
            'https://atfawry.fawrystag.com/*' => Http::response(['fawryRefNumber' => '777888999'], 200),
        ]);

        $owner = User::factory()->unpaid()->create();
        Business::create(['user_id' => $owner->id, 'name' => 'Fawry Wallet Store']);

        Sanctum::actingAs($owner, ['role:owner']);

        $res = $this->postJson('/api/v1/wallet/topup-fawry', ['amount' => 300]);
        $res->assertOk()
            ->assertJsonPath('data.charge.type', 'wallet_topup')
            ->assertJsonPath('data.charge.fawry_reference_number', '777888999');

        $ref = $res->json('data.charge.reference_number');
        $tx = PaymentTransaction::where('reference_number', $ref)->firstOrFail();

        $fawryService = app(FawryService::class);
        $fawryService->handleSuccessfulPayment($tx, '777888999');
        $fawryService->handleSuccessfulPayment($tx, '777888999'); // duplicate IPN

        $owner->refresh();
        $this->assertEquals(300.0, (float) $owner->wallet_balance);
        $this->assertSame(
            1,
            WalletTransaction::where('user_id', $owner->id)->where('type', 'topup')->count()
        );
    }

    public function test_manual_topup_instapay_vodafone_cash_submission_approval_and_rejection(): void
    {
        Storage::fake('local');

        $admin = User::factory()->create(['is_super_admin' => true]);
        $owner = User::factory()->unpaid()->create();
        $otherOwner = User::factory()->unpaid()->create();
        Business::create(['user_id' => $owner->id, 'name' => 'Manual Topup Store']);
        Business::create(['user_id' => $otherOwner->id, 'name' => 'Other Store']);

        // Super Admin saves gateway settings
        Sanctum::actingAs($admin, ['role:super_admin']);
        $this->postJson('/api/v1/admin/settings/payment-gateways', [
            'instapay_address' => 'vertex.pay@instapay',
            'instapay_name' => 'VERTEX LLC',
            'vodafone_cash_number' => '01011223344',
        ])->assertOk();

        // Owner submits InstaPay request
        Sanctum::actingAs($owner, ['role:owner']);
        $receipt1 = UploadedFile::fake()->image('instapay.jpg');
        $sub1 = $this->post('/api/v1/wallet/topup-manual', [
            'method' => 'instapay',
            'amount_egp' => 500,
            'sender_reference' => 'IPN-REF-001',
            'receipt' => $receipt1,
        ]);
        $sub1->assertCreated()->assertJsonPath('data.topupRequest.status', 'pending');
        $req1Id = $sub1->json('data.topupRequest.id');
        $req1Path = $sub1->json('data.topupRequest.receipt_path');
        Storage::disk('local')->assertExists($req1Path);

        // Other owner cannot view receipt
        Sanctum::actingAs($otherOwner, ['role:owner']);
        $this->get("/api/v1/wallet/topup-requests/{$req1Id}/receipt")->assertForbidden();

        // Owner submits Vodafone Cash request
        Sanctum::actingAs($owner, ['role:owner']);
        $receipt2 = UploadedFile::fake()->image('vfcash.png');
        $sub2 = $this->post('/api/v1/wallet/topup-manual', [
            'method' => 'vodafone_cash',
            'amount_egp' => 250,
            'sender_reference' => '01099887766',
            'receipt' => $receipt2,
        ]);
        $sub2->assertCreated();
        $req2Id = $sub2->json('data.topupRequest.id');

        // Admin views receipt, approves req1 (double approve blocked), rejects req2
        Sanctum::actingAs($admin, ['role:super_admin']);
        $this->getJson('/api/v1/admin/topup-requests?status=pending')
            ->assertOk()
            ->assertJsonPath('data.pendingCount', 2);

        $this->get("/api/v1/admin/topup-requests/{$req1Id}/receipt")->assertOk();

        $this->postJson("/api/v1/admin/topup-requests/{$req1Id}/approve", [
            'admin_notes' => 'تم التحقق من التحويل',
        ])->assertOk()
            ->assertJsonPath('data.topupRequest.status', 'approved');

        $this->postJson("/api/v1/admin/topup-requests/{$req1Id}/approve")->assertStatus(422);

        $this->postJson("/api/v1/admin/topup-requests/{$req2Id}/reject", [
            'admin_notes' => 'صورة الإيصال غير واضحة',
        ])->assertOk()
            ->assertJsonPath('data.topupRequest.status', 'rejected');

        $owner->refresh();
        $this->assertEquals(500.0, (float) $owner->wallet_balance);
        $this->assertSame('صورة الإيصال غير واضحة', WalletTopupRequest::find($req2Id)->admin_notes);
    }

    public function test_paying_plans_and_addons_from_wallet_handles_402_and_200(): void
    {
        $owner = User::factory()->unpaid()->create();
        $owner->update(['wallet_balance' => 100.00, 'free_ai_balance' => 0.00]);
        Business::create(['user_id' => $owner->id, 'name' => 'Wallet Buyer']);

        $plan = Plan::create([
            'name' => 'Business Pro',
            'type' => 'premium',
            'max_businesses' => 3,
            'monthly_message_quota' => 5000,
            'monthly_ai_quota' => 1000,
            'included_ai_credit_egp' => 80.00,
            'price_monthly' => 300.00,
            'price_yearly' => 3000.00,
            'is_active' => true,
        ]);

        $addon = AddonPack::factory()->messageQuota(2000, 120.00)->create();

        Sanctum::actingAs($owner, ['role:owner']);

        // Insufficient balance -> 402 with exact shortfall (300 - 100 = 200)
        $this->postJson('/api/v1/subscription/checkout', [
            'plan_id' => $plan->id,
            'billing_cycle' => 'monthly',
        ])->assertStatus(402)
            ->assertJsonPath('code', 'INSUFFICIENT_WALLET_BALANCE')
            ->assertJsonPath('shortfall_egp', 200);

        // Credit 400 -> balance becomes 500
        $owner->update(['wallet_balance' => 500.00]);

        // Purchase plan -> 200, wallet 200, free_ai_balance seeded to 80
        $this->postJson('/api/v1/subscription/checkout', [
            'plan_id' => $plan->id,
            'billing_cycle' => 'monthly',
        ])->assertOk()
            ->assertJsonPath('data.wallet.balance', 200)
            ->assertJsonPath('data.wallet.free_ai_balance', 80);

        // Purchase addon -> 200, wallet 80, messages_limit 5000 + 2000 = 7000
        $this->postJson('/api/v1/subscription/addon-checkout', [
            'addon_pack_id' => $addon->id,
        ])->assertOk()
            ->assertJsonPath('data.wallet.balance', 80)
            ->assertJsonPath('data.activeSubscription.messages_limit', 7000);

        $this->assertDatabaseHas('wallet_transactions', [
            'user_id' => $owner->id,
            'type' => 'subscription',
            'direction' => 'debit',
            'amount_egp' => 300.0000,
        ]);
        $this->assertDatabaseHas('wallet_transactions', [
            'user_id' => $owner->id,
            'type' => 'addon',
            'direction' => 'debit',
            'amount_egp' => 120.0000,
        ]);
    }

    public function test_ai_overage_deducts_from_owner_wallet_and_bootstrap_exposes_wallet(): void
    {
        SystemSetting::set('groq_enabled', true, 'groq');
        SystemSetting::set('groq_api_key', 'gsk_test', 'groq');

        $billing = app(AiBillingService::class);
        $billing->updatePricingSettings(50.00, 0.00, [
            'llama-3.1-8b-instant' => [
                'input_price_per_1m_usd' => 1.00,
                'output_price_per_1m_usd' => 1.00,
            ],
        ]);
        // (100k, 0) = $0.10 * 50 = 5.0000 EGP

        $owner = User::factory()->create();
        $owner->update(['free_ai_balance' => 2.0000, 'wallet_balance' => 10.0000]);
        $business = Business::create(['user_id' => $owner->id, 'name' => 'AI Overage Store']);

        $log = $billing->deductAndLog($business->id, 'llama-3.1-8b-instant', 100_000, 0);

        $this->assertSame('split', $log->deducted_from);
        $owner->refresh();
        $this->assertEquals(0.0, (float) $owner->free_ai_balance);
        $this->assertEquals(7.0, (float) $owner->wallet_balance);

        $this->assertDatabaseHas('wallet_transactions', [
            'user_id' => $owner->id,
            'type' => 'ai_usage',
            'direction' => 'debit',
            'amount_egp' => 3.0000,
        ]);

        Sanctum::actingAs($owner, ['role:owner']);
        $this->getJson('/api/v1/bootstrap')
            ->assertOk()
            ->assertJsonPath('data.wallet.balance', 7)
            ->assertJsonPath('data.wallet.free_ai_balance', 0)
            ->assertJsonPath('data.wallet.total_ai_available', 7);
    }
}
