<?php

namespace Tests\Feature;

use App\Models\AddonPack;
use App\Models\Business;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\TeamMember;
use App\Models\User;
use App\Services\DashboardService;
use App\Services\FawryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RevenueAndHybridBillingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_dashboard_service_calculates_revenue_metrics_and_isolates_tenants(): void
    {
        $owner = User::factory()->create();
        $otherOwner = User::factory()->create();
        $business = Business::create(['user_id' => $owner->id, 'name' => 'متجر النخبة']);
        $otherBusiness = Business::create(['user_id' => $otherOwner->id, 'name' => 'متجر آخر']);

        // Create two filler team members so $agent->id does not exist in users table
        TeamMember::create([
            'user_id' => $owner->id,
            'name' => 'موظف 1',
            'email' => 'filler1@example.com',
            'password' => 'password123',
            'role' => 'agent',
            'is_active' => true,
        ]);
        TeamMember::create([
            'user_id' => $owner->id,
            'name' => 'موظف 2',
            'email' => 'filler2@example.com',
            'password' => 'password123',
            'role' => 'agent',
            'is_active' => true,
        ]);
        $agent = TeamMember::create([
            'user_id' => $owner->id,
            'name' => 'أحمد مبيعات',
            'email' => 'ahmed.sales@example.com',
            'password' => 'password123',
            'role' => 'agent',
            'is_active' => true,
        ]);
        $agent->businesses()->attach($business->id, ['role' => 'agent']);

        $contactWa = Contact::create([
            'business_id' => $business->id,
            'platform' => 'whatsapp',
            'platform_sender_id' => 'wa_1',
            'name' => 'عميل واتساب',
        ]);
        $contactFb = Contact::create([
            'business_id' => $business->id,
            'platform' => 'facebook',
            'platform_sender_id' => 'fb_1',
            'name' => 'عميل فيسبوك',
        ]);

        // 4 conversations in business
        Conversation::create(['business_id' => $business->id, 'contact_id' => $contactWa->id, 'platform' => 'whatsapp', 'status' => 'open']);
        Conversation::create(['business_id' => $business->id, 'contact_id' => $contactFb->id, 'platform' => 'facebook', 'status' => 'open']);
        $contactTg = Contact::create(['business_id' => $business->id, 'platform' => 'telegram', 'platform_sender_id' => 'tg_1', 'name' => 'عميل تليجرام']);
        Conversation::create(['business_id' => $business->id, 'contact_id' => $contactTg->id, 'platform' => 'telegram', 'status' => 'open']);
        $contactIg = Contact::create(['business_id' => $business->id, 'platform' => 'instagram', 'platform_sender_id' => 'ig_1', 'name' => 'عميل إنستا']);
        Conversation::create(['business_id' => $business->id, 'contact_id' => $contactIg->id, 'platform' => 'instagram', 'status' => 'open']);

        // Confirmed, shipped, delivered count; pending & cancelled do NOT count
        Order::create([
            'business_id' => $business->id,
            'customer_name' => 'ع1',
            'items' => [['name' => 'منتج', 'qty' => 1, 'price' => 300]],
            'total_amount' => 300,
            'status' => 'confirmed',
            'source_platform' => 'whatsapp',
            'assigned_to' => $agent->id,
        ]);
        Order::create([
            'business_id' => $business->id,
            'customer_name' => 'ع2',
            'items' => [['name' => 'منتج', 'qty' => 1, 'price' => 200]],
            'total_amount' => 200,
            'status' => 'delivered',
            'source_platform' => 'facebook',
            'assigned_to' => $agent->id,
        ]);
        Order::create([
            'business_id' => $business->id,
            'customer_name' => 'ع3',
            'items' => [['name' => 'منتج', 'qty' => 1, 'price' => 999]],
            'total_amount' => 999,
            'status' => 'pending',
            'source_platform' => 'whatsapp',
        ]);
        Order::create([
            'business_id' => $business->id,
            'customer_name' => 'ع4',
            'items' => [['name' => 'منتج', 'qty' => 1, 'price' => 888]],
            'total_amount' => 888,
            'status' => 'cancelled',
            'source_platform' => 'whatsapp',
        ]);

        // Cross-tenant order MUST be excluded
        Order::create([
            'business_id' => $otherBusiness->id,
            'customer_name' => 'آخر',
            'items' => [['name' => 'منتج', 'qty' => 1, 'price' => 5000]],
            'total_amount' => 5000,
            'status' => 'delivered',
            'source_platform' => 'whatsapp',
            'assigned_to' => $agent->id,
        ]);

        $payload = app(DashboardService::class)->getDashboardPayload($business);
        $revenue = $payload['revenue'];

        $this->assertEquals(500.0, $revenue['total_revenue']);
        $this->assertSame(2, $revenue['confirmed_orders_count']);
        $this->assertEquals(50.0, $revenue['conversion_rate']); // 2 / 4 * 100
        $this->assertEquals(300.0, $revenue['by_platform']['whatsapp']['revenue']);
        $this->assertEquals(200.0, $revenue['by_platform']['facebook']['revenue']);
        $this->assertEquals(0.0, $revenue['by_platform']['instagram']['revenue']);
        $this->assertCount(1, $revenue['by_team_member']);
        $this->assertSame($agent->id, $revenue['by_team_member'][0]['team_member_id']);
        $this->assertSame('أحمد مبيعات', $revenue['by_team_member'][0]['name']);
        $this->assertEquals(500.0, $revenue['by_team_member'][0]['revenue']);
        $this->assertSame(2, $revenue['by_team_member'][0]['orders_count']);
    }

    public function test_can_create_business_respects_plan_max_plus_extra_businesses_limit(): void
    {
        $user = User::factory()->unpaid()->create();
        $plan = Plan::create([
            'name' => 'Starter',
            'type' => 'standard',
            'max_businesses' => 1,
            'monthly_message_quota' => 1000,
            'monthly_ai_quota' => 500,
            'price_monthly' => 100,
            'price_yearly' => 1000,
            'is_active' => true,
        ]);

        $subscription = Subscription::create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'status' => 'active',
            'messages_limit' => 1000,
            'messages_used' => 0,
            'ai_messages_limit' => 500,
            'ai_messages_used' => 0,
            'extra_businesses_limit' => 0,
            'starts_at' => now(),
            'ends_at' => now()->addMonth(),
        ]);

        Business::create(['user_id' => $user->id, 'name' => 'Store 1']);
        $this->assertFalse($user->fresh()->canCreateBusiness());

        $subscription->update(['extra_businesses_limit' => 1]);
        $this->assertTrue($user->fresh()->canCreateBusiness());

        Business::create(['user_id' => $user->id, 'name' => 'Store 2']);
        $this->assertFalse($user->fresh()->canCreateBusiness());
    }

    public function test_addon_checkout_requires_active_subscription_and_creates_addon_transaction(): void
    {
        Http::fake([
            'https://atfawry.fawrystag.com/*' => Http::response(['fawryRefNumber' => '99887766'], 200),
        ]);

        $user = User::factory()->unpaid()->create();
        Business::create(['user_id' => $user->id, 'name' => 'Store']);
        $pack = AddonPack::factory()->aiQuota(500, 150.00)->create();

        Sanctum::actingAs($user, ['role:owner']);

        // No active subscription -> 422
        $this->postJson('/api/v1/subscription/addon-checkout', [
            'addon_pack_id' => $pack->id,
        ])->assertStatus(422);

        // Create active subscription
        $plan = Plan::create([
            'name' => 'Pro',
            'type' => 'standard',
            'max_businesses' => 1,
            'monthly_message_quota' => 1000,
            'monthly_ai_quota' => 500,
            'price_monthly' => 200,
            'price_yearly' => 2000,
            'is_active' => true,
        ]);

        Subscription::create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'status' => 'active',
            'messages_limit' => 1000,
            'messages_used' => 0,
            'ai_messages_limit' => 500,
            'ai_messages_used' => 0,
            'starts_at' => now(),
            'ends_at' => now()->addMonth(),
        ]);

        $response = $this->postJson('/api/v1/subscription/addon-checkout', [
            'addon_pack_id' => $pack->id,
        ]);

        $response->assertOk()
            ->assertJsonPath('data.charge.type', 'addon')
            ->assertJsonPath('data.charge.fawry_reference_number', '99887766');

        $this->assertDatabaseHas('payment_transactions', [
            'user_id' => $user->id,
            'type' => 'addon',
            'status' => 'pending',
            'amount' => 150.00,
        ]);
    }

    public function test_handle_successful_payment_applies_addons_atomically_and_is_idempotent(): void
    {
        $user = User::factory()->unpaid()->create();
        $plan = Plan::create([
            'name' => 'Growth',
            'type' => 'standard',
            'max_businesses' => 1,
            'monthly_message_quota' => 1000,
            'monthly_ai_quota' => 500,
            'price_monthly' => 200,
            'price_yearly' => 2000,
            'is_active' => true,
        ]);

        $originalEndsAt = now()->addDays(20)->startOfSecond();
        $originalResetsAt = now()->addDays(20)->startOfSecond();

        $subscription = Subscription::create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'status' => 'active',
            'messages_limit' => 1000,
            'messages_used' => 250,
            'ai_messages_limit' => 500,
            'ai_messages_used' => 120,
            'extra_businesses_limit' => 0,
            'quota_resets_at' => $originalResetsAt,
            'starts_at' => now()->subDays(10),
            'ends_at' => $originalEndsAt,
        ]);

        $aiPack = AddonPack::factory()->aiQuota(500, 150)->create();
        $msgPack = AddonPack::factory()->messageQuota(2000, 200)->create();
        $storePack = AddonPack::factory()->extraBusiness(1, 250)->create();

        $service = app(FawryService::class);

        $txAi = PaymentTransaction::create([
            'user_id' => $user->id,
            'reference_number' => 'ADDON_AI_1',
            'type' => 'addon',
            'amount' => 150,
            'currency' => 'EGP',
            'status' => 'pending',
            'payment_method' => 'fawry',
            'payment_data' => ['addon_pack_id' => $aiPack->id],
        ]);

        $txMsg = PaymentTransaction::create([
            'user_id' => $user->id,
            'reference_number' => 'ADDON_MSG_1',
            'type' => 'addon',
            'amount' => 200,
            'currency' => 'EGP',
            'status' => 'pending',
            'payment_method' => 'fawry',
            'payment_data' => ['addon_pack_id' => $msgPack->id],
        ]);

        $txStore = PaymentTransaction::create([
            'user_id' => $user->id,
            'reference_number' => 'ADDON_STORE_1',
            'type' => 'addon',
            'amount' => 250,
            'currency' => 'EGP',
            'status' => 'pending',
            'payment_method' => 'fawry',
            'payment_data' => ['addon_pack_id' => $storePack->id],
        ]);

        // Apply twice to verify strict idempotency
        $service->handleSuccessfulPayment($txAi, 'FAW_1');
        $service->handleSuccessfulPayment($txAi, 'FAW_1');

        $service->handleSuccessfulPayment($txMsg, 'FAW_2');
        $service->handleSuccessfulPayment($txMsg, 'FAW_2');

        $service->handleSuccessfulPayment($txStore, 'FAW_3');
        $service->handleSuccessfulPayment($txStore, 'FAW_3');

        $subscription->refresh();

        $this->assertSame(1000, $subscription->ai_messages_limit); // 500 + 500 (NOT 1500)
        $this->assertSame(120, $subscription->ai_messages_used); // preserved
        $this->assertSame(3000, $subscription->messages_limit); // 1000 + 2000 (NOT 5000)
        $this->assertSame(250, $subscription->messages_used); // preserved
        $this->assertSame(1, $subscription->extra_businesses_limit); // 0 + 1 (NOT 2)
        $this->assertTrue($subscription->ends_at->equalTo($originalEndsAt));
        $this->assertTrue($subscription->quota_resets_at->equalTo($originalResetsAt));
    }

    public function test_transaction_status_endpoint_is_scoped_to_authenticated_user(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        Business::create(['user_id' => $owner->id, 'name' => 'Owner Store']);
        Business::create(['user_id' => $other->id, 'name' => 'Other Store']);

        $tx = PaymentTransaction::create([
            'user_id' => $owner->id,
            'reference_number' => 'SUB_OWNER_123',
            'fawry_reference_number' => '987654321',
            'type' => 'subscription',
            'amount' => 300,
            'currency' => 'EGP',
            'status' => 'pending',
            'payment_method' => 'fawry',
        ]);

        // Owner can read own transaction
        Sanctum::actingAs($owner);
        $this->getJson("/api/v1/subscription/transactions/{$tx->reference_number}/status")
            ->assertOk()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.reference_number', 'SUB_OWNER_123');

        // Another user cannot access owner's transaction
        Sanctum::actingAs($other);
        $this->getJson("/api/v1/subscription/transactions/{$tx->reference_number}/status")
            ->assertNotFound();
    }

    public function test_super_admin_crud_for_addon_packs_and_forbids_non_admin(): void
    {
        $admin = User::factory()->create(['is_super_admin' => true]);
        $merchant = User::factory()->create(['is_super_admin' => false]);
        Business::create(['user_id' => $admin->id, 'name' => 'Admin Store']);
        Business::create(['user_id' => $merchant->id, 'name' => 'Merchant Store']);

        // Non-admin is forbidden
        Sanctum::actingAs($merchant);
        $this->getJson('/api/v1/admin/addon-packs')->assertForbidden();
        $this->postJson('/api/v1/admin/addon-packs', [
            'name' => 'Hack Pack',
            'slug' => 'hack-pack',
            'type' => 'ai_quota',
            'quantity' => 100,
            'price' => 10,
        ])->assertForbidden();

        // Admin full CRUD
        Sanctum::actingAs($admin, ['role:super_admin']);

        $createRes = $this->postJson('/api/v1/admin/addon-packs', [
            'name' => '+1,000 AI Replies',
            'slug' => 'ai-replies-1000',
            'type' => 'ai_quota',
            'quantity' => 1000,
            'price' => 250.00,
            'is_active' => true,
        ]);
        $createRes->assertCreated()->assertJsonPath('data.addonPack.slug', 'ai-replies-1000');
        $packId = $createRes->json('data.addonPack.id');

        $this->getJson('/api/v1/admin/addon-packs')
            ->assertOk()
            ->assertJsonCount(1, 'data.addonPacks');

        $this->putJson("/api/v1/admin/addon-packs/{$packId}", [
            'name' => '+1,500 AI Replies',
            'slug' => 'ai-replies-1000',
            'type' => 'ai_quota',
            'quantity' => 1500,
            'price' => 300.00,
            'is_active' => false,
        ])->assertOk()
            ->assertJsonPath('data.addonPack.quantity', 1500)
            ->assertJsonPath('data.addonPack.is_active', false);

        $this->deleteJson("/api/v1/admin/addon-packs/{$packId}")->assertOk();
        $this->assertDatabaseMissing('addon_packs', ['id' => $packId]);
    }
}
