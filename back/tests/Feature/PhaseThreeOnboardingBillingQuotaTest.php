<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\PaymentTransaction;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\FawryService;
use App\Services\GoogleAuthService;
use App\Services\MessageQuotaService;
use App\Services\MetaOAuthService;
use App\Services\OAuthHandoffService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;
use Laravel\Horizon\Contracts\JobRepository;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use Laravel\Horizon\Contracts\WorkloadRepository;
use Laravel\Sanctum\Sanctum;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class PhaseThreeOnboardingBillingQuotaTest extends TestCase
{
    use RefreshDatabase;

    public function test_email_registration_provisions_store_and_14_day_trial_on_default_trial_plan(): void
    {
        Plan::create([
            'name' => 'Basic Paid',
            'type' => 'standard',
            'monthly_message_quota' => 500,
            'monthly_ai_quota' => 50,
            'daily_summarize_limit' => 10,
            'price_monthly' => 50,
            'price_yearly' => 500,
            'is_active' => true,
            'is_trial_default' => false,
        ]);

        $trialDefaultPlan = Plan::create([
            'name' => 'Trial Starter',
            'type' => 'standard',
            'monthly_message_quota' => 1500,
            'monthly_ai_quota' => 300,
            'daily_summarize_limit' => 25,
            'price_monthly' => 200,
            'price_yearly' => 2000,
            'is_active' => true,
            'is_trial_default' => true,
        ]);

        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'سلمى علي',
            'email' => 'salma@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertCreated()
            ->assertJsonStructure(['data' => ['token', 'bootstrap']]);

        $user = User::where('email', 'salma@example.com')->firstOrFail();
        $this->assertCount(1, $user->businesses);
        $this->assertEquals('متجر سلمى علي', $user->businesses->first()->name);

        $sub = $user->activeSubscription;
        $this->assertNotNull($sub);
        $this->assertEquals($trialDefaultPlan->id, $sub->plan_id);
        $this->assertEquals('trial', $sub->status);
        $this->assertEquals(1500, $sub->messages_limit);
        $this->assertEquals(300, $sub->ai_messages_limit);
        $this->assertEquals(0, $sub->messages_used);
        $this->assertEquals(0, $sub->ai_messages_used);
        $this->assertTrue($sub->ends_at->between(now()->addDays(13), now()->addDays(15)));
    }

    public function test_google_oauth_registration_uses_onboarding_service_with_trial_default_plan(): void
    {
        $trialPlan = Plan::create([
            'name' => 'Google Trial Plan',
            'type' => 'standard',
            'monthly_message_quota' => 2000,
            'monthly_ai_quota' => 400,
            'daily_summarize_limit' => 20,
            'price_monthly' => 150,
            'price_yearly' => 1500,
            'is_active' => true,
            'is_trial_default' => true,
        ]);

        $googleMock = Mockery::mock(GoogleAuthService::class);
        $googleMock->shouldReceive('isEnabled')->andReturn(true);
        $googleMock->shouldReceive('getClientId')->andReturn('google_client_id');
        $googleMock->shouldReceive('handleCallback')
            ->once()
            ->with('google_code_123')
            ->andReturn([
                'id' => 'g_999',
                'email' => 'nadia.google@example.com',
                'name' => 'Nadia Google',
                'avatar' => 'https://example.com/avatar.jpg',
                'email_verified' => true,
            ]);
        $this->app->instance(GoogleAuthService::class, $googleMock);

        $state = app(OAuthHandoffService::class)->storeState([
            'flow' => 'google_login',
            'client' => 'web',
        ]);

        $response = $this->get(route('auth.google.callback', [
            'state' => $state,
            'code' => 'google_code_123',
        ]));

        $response->assertRedirect();
        $location = (string) $response->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        $this->postJson('/api/v1/oauth/exchange', ['code' => $query['code'] ?? ''])
            ->assertOk()
            ->assertJsonStructure(['data' => ['token', 'bootstrap']]);

        $user = User::where('email', 'nadia.google@example.com')->firstOrFail();
        $this->assertEquals('متجر Nadia Google', $user->businesses->first()->name);
        $this->assertEquals($trialPlan->id, $user->activeSubscription->plan_id);
        $this->assertEquals(400, $user->activeSubscription->ai_messages_limit);
    }

    public function test_facebook_oauth_rejects_missing_email_and_does_not_auto_link_existing_email(): void
    {
        Plan::create([
            'name' => 'Starter',
            'type' => 'standard',
            'price_monthly' => 100,
            'price_yearly' => 1000,
            'is_active' => true,
            'is_trial_default' => true,
        ]);

        $existingUser = User::factory()->create([
            'email' => 'victim@example.com',
            'facebook_id' => null,
        ]);

        $metaMock = Mockery::mock(MetaOAuthService::class);
        $metaMock->shouldReceive('exchangeCodeForToken')
            ->twice()
            ->andReturn(['access_token' => 'fb_tok']);

        $metaMock->shouldReceive('getUserProfile')
            ->once()
            ->andReturn([
                'id' => 'fb_no_email_1',
                'name' => 'No Email FB',
            ]);

        $metaMock->shouldReceive('getUserProfile')
            ->once()
            ->andReturn([
                'id' => 'fb_attacker_9',
                'name' => 'Attacker FB',
                'email' => 'victim@example.com',
            ]);

        $this->app->instance(MetaOAuthService::class, $metaMock);

        // 1. Missing email must not fabricate @facebook.vertex.local
        $s1 = app(OAuthHandoffService::class)->storeState(['flow' => 'facebook_login', 'client' => 'web']);
        $res1 = $this->get(route('auth.facebook.callback', ['state' => $s1, 'code' => 'c1']));
        $res1->assertRedirect();
        parse_str((string) parse_url((string) $res1->headers->get('Location'), PHP_URL_QUERY), $q1);
        $this->postJson('/api/v1/oauth/exchange', ['code' => $q1['code'] ?? ''])
            ->assertStatus(422)
            ->assertJsonPath('data.status', 'error');
        $this->assertDatabaseMissing('users', ['facebook_id' => 'fb_no_email_1']);

        // 2. Existing user email must not auto-link facebook_id
        $s2 = app(OAuthHandoffService::class)->storeState(['flow' => 'facebook_login', 'client' => 'web']);
        $res2 = $this->get(route('auth.facebook.callback', ['state' => $s2, 'code' => 'c2']));
        $res2->assertRedirect();
        parse_str((string) parse_url((string) $res2->headers->get('Location'), PHP_URL_QUERY), $q2);
        $this->postJson('/api/v1/oauth/exchange', ['code' => $q2['code'] ?? ''])
            ->assertStatus(422)
            ->assertJsonPath('data.status', 'error');
        $this->assertNull($existingUser->fresh()->facebook_id);
    }

    public function test_fawry_webhook_verifies_signature_before_querying_db_and_rejects_amount_mismatch(): void
    {
        config([
            'services.fawry.security_key' => 'secret_fawry_key_123',
            'services.fawry.merchant_code' => '1014316',
        ]);

        $user = User::factory()->create();
        $oldSub = $user->activeSubscription;
        $plan = Plan::create([
            'name' => 'Growth Plan',
            'type' => 'premium',
            'monthly_message_quota' => 5000,
            'monthly_ai_quota' => 1000,
            'price_monthly' => 500.00,
            'price_yearly' => 5000.00,
            'is_active' => true,
        ]);

        $transaction = PaymentTransaction::create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'reference_number' => 'SUB_VERIFY_1',
            'fawry_reference_number' => 'FWR_999',
            'billing_cycle' => 'monthly',
            'amount' => 500.00,
            'currency' => 'EGP',
            'status' => 'pending',
            'payment_method' => 'fawry',
        ]);

        // 1. Invalid signature must fail BEFORE querying payment_transactions (returns 403, not 404, even for nonexistent ref)
        DB::flushQueryLog();
        DB::enableQueryLog();

        $badSigResponse = $this->postJson('/webhooks/fawry', [
            'merchantCode' => '1014316',
            'merchantRefNum' => 'SUB_VERIFY_1',
            'fawryRefNumber' => 'FWR_999',
            'orderStatus' => 'PAID',
            'paymentAmount' => 500.00,
            'messageSignature' => 'forged_sig',
        ]);

        $nonExistentSigResponse = $this->postJson('/webhooks/fawry', [
            'merchantCode' => '1014316',
            'merchantRefNum' => 'NON_EXISTENT_REF_999',
            'fawryRefNumber' => 'FWR_000',
            'orderStatus' => 'PAID',
            'paymentAmount' => 500.00,
            'messageSignature' => 'forged_sig',
        ]);

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $badSigResponse->assertStatus(403);
        $nonExistentSigResponse->assertStatus(403);

        $transactionOrUserQueries = collect($queries)->filter(
            fn (array $q): bool => str_contains(strtolower($q['query']), 'payment_transactions')
                || str_contains(strtolower($q['query']), 'subscriptions')
        );
        $this->assertCount(0, $transactionOrUserQueries);

        // 2. Valid signature with tampered lower amount must return 400
        $tamperedAmount = 10.00;
        $tamperedSig = hash('sha256', '1014316SUB_VERIFY_1FWR_99910.00PAIDsecret_fawry_key_123');
        $tamperedResponse = $this->postJson('/webhooks/fawry', [
            'merchantCode' => '1014316',
            'merchantRefNum' => 'SUB_VERIFY_1',
            'fawryRefNumber' => 'FWR_999',
            'orderStatus' => 'PAID',
            'paymentAmount' => $tamperedAmount,
            'messageSignature' => $tamperedSig,
        ]);

        $tamperedResponse->assertStatus(400);
        $this->assertEquals('pending', $transaction->fresh()->status);

        // 3. Valid signature and matching amount activates subscription, cancels old one, and is idempotent
        $validSig = hash('sha256', '1014316SUB_VERIFY_1FWR_999500.00PAIDsecret_fawry_key_123');
        $validPayload = [
            'merchantCode' => '1014316',
            'merchantRefNum' => 'SUB_VERIFY_1',
            'fawryRefNumber' => 'FWR_999',
            'orderStatus' => 'PAID',
            'paymentAmount' => 500.00,
            'messageSignature' => $validSig,
        ];

        $this->postJson('/webhooks/fawry', $validPayload)->assertOk();
        $this->postJson('/webhooks/fawry', $validPayload)->assertOk();

        $this->assertEquals('paid', $transaction->fresh()->status);
        $this->assertEquals('cancelled', $oldSub->fresh()->status);

        $newSub = $user->fresh()->activeSubscription;
        $this->assertNotNull($newSub);
        $this->assertEquals($plan->id, $newSub->plan_id);
        $this->assertEquals(5000, $newSub->messages_limit);
        $this->assertEquals(1000, $newSub->ai_messages_limit);
        $this->assertEquals(0, $newSub->messages_used);
        $this->assertEquals(0, $newSub->ai_messages_used);
        $this->assertEquals(1, $user->subscriptions()->where('status', 'active')->count());
    }

    public function test_fawry_live_mode_never_generates_fake_reference_number_on_failure(): void
    {
        config([
            'services.fawry.mode' => 'live',
            'services.fawry.merchant_code' => '1014316',
            'services.fawry.security_key' => 'live_secret',
        ]);

        Http::fake([
            'https://www.atfawry.com/*' => Http::response(['error' => 'Gateway error'], 500),
        ]);

        $user = User::factory()->create();
        $plan = Plan::create([
            'name' => 'Live Plan',
            'type' => 'premium',
            'price_monthly' => 299.00,
            'price_yearly' => 2990.00,
            'is_active' => true,
        ]);

        $fawryService = app(FawryService::class);

        $thrown = false;
        try {
            $fawryService->createSubscriptionCharge($user, $plan, 'monthly');
        } catch (RuntimeException $e) {
            $thrown = true;
        }

        $this->assertTrue($thrown);
        $tx = PaymentTransaction::where('user_id', $user->id)->latest('id')->first();
        $this->assertNotNull($tx);
        $this->assertEquals('failed', $tx->status);
        $this->assertNull($tx->fawry_reference_number);
    }

    public function test_message_quota_service_enforces_daily_summarize_limit_via_redis_and_independent_regular_vs_ai(): void
    {
        $plan = Plan::create([
            'name' => 'Summarize Test Plan',
            'type' => 'standard',
            'monthly_message_quota' => 10,
            'monthly_ai_quota' => 5,
            'daily_summarize_limit' => 2,
            'price_monthly' => 100,
            'price_yearly' => 1000,
            'is_active' => true,
        ]);

        $user = User::factory()->unpaid()->create();
        $business = Business::create(['user_id' => $user->id, 'name' => 'Quota Store']);

        Subscription::create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'status' => 'active',
            'messages_limit' => 10,
            'messages_used' => 10,
            'ai_messages_limit' => 5,
            'ai_messages_used' => 0,
            'quota_resets_at' => now()->addMonth(),
            'starts_at' => now(),
            'ends_at' => now()->addMonth(),
        ]);

        $quotaService = app(MessageQuotaService::class);

        // Regular exhausted, AI still independent & allowed
        $this->assertFalse($quotaService->canSendRegular($user, 1));
        $this->assertTrue($quotaService->canSendAi($user, 1));

        // Verify exact Redis key & 172800 TTL on daily summarize counter
        $expectedKey = 'ai_summarize_daily:'.$business->id.':'.now()->toDateString();

        Redis::shouldReceive('get')->once()->with($expectedKey)->andReturn(null);
        Redis::shouldReceive('incr')->once()->with($expectedKey)->andReturn(1);
        Redis::shouldReceive('expire')->once()->with($expectedKey, 172800)->andReturn(true);
        Redis::shouldReceive('incr')->once()->with($expectedKey)->andReturn(2);
        Redis::shouldReceive('expire')->once()->with($expectedKey, 172800)->andReturn(true);
        Redis::shouldReceive('incr')->once()->with($expectedKey)->andReturn(3);
        Redis::shouldReceive('expire')->once()->with($expectedKey, 172800)->andReturn(true);
        Redis::shouldReceive('decr')->once()->with($expectedKey)->andReturn(2);
        Redis::shouldReceive('get')->once()->with($expectedKey)->andReturn('2');

        $initialCheck = $quotaService->canSummarize($user, $business->id);
        $this->assertTrue($initialCheck['allowed']);
        $this->assertEquals(0, $initialCheck['used']);
        $this->assertEquals(2, $initialCheck['limit']);

        $this->assertTrue($quotaService->consumeSummarize($user, $business->id));
        $this->assertTrue($quotaService->consumeSummarize($user, $business->id));
        $this->assertFalse($quotaService->consumeSummarize($user, $business->id));

        $exhaustedCheck = $quotaService->canSummarize($user, $business->id);
        $this->assertFalse($exhaustedCheck['allowed']);
        $this->assertEquals(2, $exhaustedCheck['used']);
        $this->assertEquals(2, $exhaustedCheck['limit']);
    }

    public function test_superadmin_masks_secrets_preserves_empty_secret_edits_and_uses_restart_endpoint(): void
    {
        $admin = User::factory()->create(['is_super_admin' => true]);

        SystemSetting::set('meta_app_secret', 'super_secret_meta_9876', 'meta');
        SystemSetting::set('tiktok_client_secret', 'super_secret_tt_5432', 'tiktok');
        SystemSetting::set('google_client_secret', 'super_secret_gg_1111', 'google');
        SystemSetting::set('groq_api_key', 'gsk_super_secret_key_abcd', 'groq');
        SystemSetting::set('fawry_security_key', 'fawry_sec_key_wxyz', 'fawry');

        config(['queue.default' => 'redis']);

        $mastersMock = Mockery::mock(MasterSupervisorRepository::class);
        $mastersMock->shouldReceive('all')->once()->andReturn([(object) ['status' => 'running']]);
        $this->app->instance(MasterSupervisorRepository::class, $mastersMock);

        $workloadMock = Mockery::mock(WorkloadRepository::class);
        $workloadMock->shouldReceive('get')->once()->andReturn([
            ['name' => 'webhooks-inbound', 'length' => 4, 'wait' => 0, 'processes' => 2, 'split_queues' => null],
            ['name' => 'ai-replies', 'length' => 3, 'wait' => 0, 'processes' => 2, 'split_queues' => null],
        ]);
        $this->app->instance(WorkloadRepository::class, $workloadMock);

        $jobRepoMock = Mockery::mock(JobRepository::class);
        $jobRepoMock->shouldReceive('totalFailed')->once()->andReturn(2);
        $this->app->instance(JobRepository::class, $jobRepoMock);

        Http::fake([
            '*/api/sessions' => Http::response(['sessions' => []], 200),
            '*/api/sessions/session_12/restart' => Http::response(['status' => 'restarted'], 200),
        ]);

        Sanctum::actingAs($admin, ['role:super_admin']);

        $response = $this->getJson('/api/v1/admin/overview');
        $response->assertOk();

        $content = $response->getContent();
        $this->assertStringNotContainsString('super_secret_meta_9876', $content);
        $this->assertStringNotContainsString('super_secret_tt_5432', $content);
        $this->assertStringNotContainsString('super_secret_gg_1111', $content);
        $this->assertStringNotContainsString('gsk_super_secret_key_abcd', $content);
        $this->assertStringNotContainsString('fawry_sec_key_wxyz', $content);

        $response->assertJsonPath('data.appSettings.meta.app_secret', '')
            ->assertJsonPath('data.appSettings.meta.has_app_secret', true)
            ->assertJsonPath('data.appSettings.tiktok.has_client_secret', true)
            ->assertJsonPath('data.appSettings.google.has_client_secret', true)
            ->assertJsonPath('data.appSettings.groq.has_api_key', true)
            ->assertJsonPath('data.appSettings.fawry.has_security_key', true)
            ->assertJsonPath('data.health.queue_worker', true)
            ->assertJsonPath('data.health.pending_jobs', 7)
            ->assertJsonPath('data.health.failed_jobs', 2);

        // Submitting empty secrets must NOT overwrite stored secrets
        $this->postJson('/api/v1/admin/settings/meta', [
            'app_id' => '12345',
            'app_secret' => '',
            'verify_token' => 'verify_123',
        ])->assertOk();

        $this->postJson('/api/v1/admin/fawry/settings', [
            'merchant_code' => '1014316',
            'security_key' => '',
            'mode' => 'sandbox',
        ])->assertOk();

        $this->assertEquals('super_secret_meta_9876', SystemSetting::get('meta_app_secret'));
        $this->assertEquals('fawry_sec_key_wxyz', SystemSetting::get('fawry_security_key'));

        // Restart endpoint uses /api/sessions/{sessionId}/restart
        $this->postJson('/api/v1/admin/whatsapp/session_12/restart')
            ->assertOk();

        Http::assertSent(fn ($req) => str_ends_with($req->url(), '/api/sessions/session_12/restart'));

        // Invalid sessionId rejected
        $this->postJson('/api/v1/admin/whatsapp/invalid$session/restart')
            ->assertStatus(422);
    }

    public function test_superadmin_plan_zero_vs_null_and_user_plan_assignment_cancels_old_subscriptions(): void
    {
        $admin = User::factory()->create(['is_super_admin' => true]);
        Sanctum::actingAs($admin, ['role:super_admin']);

        // Create plan with 0 monthly_message_quota (not converted to null!) and is_trial_default
        $this->postJson('/api/v1/admin/plans', [
            'name' => 'Zero Quota Plan',
            'type' => 'standard',
            'monthly_message_quota' => 0,
            'monthly_ai_quota' => 0,
            'daily_summarize_limit' => 0,
            'price_monthly' => 0,
            'price_yearly' => 0,
            'is_active' => true,
            'is_trial_default' => true,
        ])->assertCreated();

        $zeroPlan = Plan::where('name', 'Zero Quota Plan')->firstOrFail();
        $this->assertSame(0, $zeroPlan->monthly_message_quota);
        $this->assertSame(0, $zeroPlan->monthly_ai_quota);
        $this->assertSame(0, $zeroPlan->daily_summarize_limit);
        $this->assertTrue($zeroPlan->is_trial_default);

        // Create second plan marked as is_trial_default -> clears previous is_trial_default
        $this->postJson('/api/v1/admin/plans', [
            'name' => 'Unlimited Enterprise',
            'type' => 'premium',
            'monthly_message_quota' => null,
            'monthly_ai_quota' => 500,
            'daily_summarize_limit' => null,
            'price_monthly' => 499,
            'price_yearly' => 4990,
            'is_active' => true,
            'is_trial_default' => true,
        ])->assertCreated();

        $entPlan = Plan::where('name', 'Unlimited Enterprise')->firstOrFail();
        $this->assertNull($entPlan->monthly_message_quota);
        $this->assertSame(500, $entPlan->monthly_ai_quota);
        $this->assertNull($entPlan->daily_summarize_limit);
        $this->assertTrue($entPlan->is_trial_default);
        $this->assertFalse($zeroPlan->fresh()->is_trial_default);

        // Assign plan to user who already had an active subscription with used messages
        $merchant = User::factory()->unpaid()->create();
        $oldSub = Subscription::create([
            'user_id' => $merchant->id,
            'plan_id' => $zeroPlan->id,
            'status' => 'active',
            'messages_limit' => 100,
            'messages_used' => 75,
            'ai_messages_limit' => 50,
            'ai_messages_used' => 25,
            'starts_at' => now()->subDays(10),
            'ends_at' => now()->addDays(20),
        ]);

        $this->postJson("/api/v1/admin/users/{$merchant->id}/assign-plan", [
            'plan_id' => $entPlan->id,
            'duration_months' => 6,
        ])->assertOk();

        $this->assertEquals('cancelled', $oldSub->fresh()->status);

        $activeSub = $merchant->fresh()->activeSubscription;
        $this->assertNotNull($activeSub);
        $this->assertNotEquals($oldSub->id, $activeSub->id);
        $this->assertEquals($entPlan->id, $activeSub->plan_id);
        $this->assertEquals('active', $activeSub->status);
        $this->assertNull($activeSub->messages_limit);
        $this->assertEquals(500, $activeSub->ai_messages_limit);
        $this->assertEquals(0, $activeSub->messages_used);
        $this->assertEquals(0, $activeSub->ai_messages_used);
    }

    public function test_superadmin_cannot_create_or_promote_users_to_super_admin_via_api_endpoints(): void
    {
        $admin = User::factory()->create(['is_super_admin' => true]);
        $merchant = User::factory()->create(['is_super_admin' => false]);
        Sanctum::actingAs($admin, ['role:super_admin']);

        // 1. Toggle super admin endpoint removed
        $this->postJson("/api/v1/admin/users/{$merchant->id}/toggle-super-admin")
            ->assertNotFound();

        $this->assertFalse($merchant->fresh()->is_super_admin);

        // 2. storeUser ignores is_super_admin payload and forces false
        $this->postJson('/api/v1/admin/users', [
            'name' => 'Attempted Admin',
            'email' => 'attempt_admin@example.com',
            'password' => 'password123',
            'is_super_admin' => true,
        ])->assertCreated();

        $created = User::where('email', 'attempt_admin@example.com')->firstOrFail();
        $this->assertFalse($created->is_super_admin);

        // 3. updateUser ignores is_super_admin payload on normal users and existing admins
        $this->putJson("/api/v1/admin/users/{$merchant->id}", [
            'name' => $merchant->name,
            'email' => $merchant->email,
            'is_super_admin' => true,
        ])->assertOk();
        $this->assertFalse($merchant->fresh()->is_super_admin);

        $this->putJson("/api/v1/admin/users/{$admin->id}", [
            'name' => $admin->name,
            'email' => $admin->email,
            'is_super_admin' => false,
        ])->assertOk();
        $this->assertTrue($admin->fresh()->is_super_admin);
    }

    public function test_superadmin_overview_supports_server_side_search_for_businesses_and_users(): void
    {
        $admin = User::factory()->create(['is_super_admin' => true, 'name' => 'Root Admin']);
        $alphaOwner = User::factory()->create(['name' => 'Alpha Merchant', 'email' => 'alpha@example.com']);
        $betaOwner = User::factory()->create(['name' => 'Beta Merchant', 'email' => 'beta@example.com']);

        Business::create(['user_id' => $alphaOwner->id, 'name' => 'Alpha Electronics']);
        Business::create(['user_id' => $betaOwner->id, 'name' => 'Beta Fashion']);

        Http::fake(['*/api/sessions' => Http::response(['sessions' => []], 200)]);
        Sanctum::actingAs($admin, ['role:super_admin']);

        $res = $this->getJson('/api/v1/admin/overview?businesses_search=Alpha&users_search='.urlencode('beta@example.com'));

        $res->assertOk()
            ->assertJsonCount(1, 'data.businesses.data')
            ->assertJsonPath('data.businesses.data.0.name', 'Alpha Electronics')
            ->assertJsonCount(1, 'data.users.data')
            ->assertJsonPath('data.users.data.0.email', 'beta@example.com')
            ->assertJsonPath('data.filters.businesses_search', 'Alpha')
            ->assertJsonPath('data.filters.users_search', 'beta@example.com');
    }
}
