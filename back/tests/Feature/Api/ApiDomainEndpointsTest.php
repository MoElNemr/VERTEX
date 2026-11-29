<?php

namespace Tests\Feature\Api;

use App\Events\MessageSent;
use App\Jobs\SendOutboundMessageJob;
use App\Models\Business;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\MessageAttachment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ApiDomainEndpointsTest extends TestCase
{
    use RefreshDatabase;

    protected User $owner;

    protected Business $business;

    protected string $ownerToken;

    protected function setUp(): void
    {
        parent::setUp();

        $plan = Plan::create([
            'name' => 'Business Pro',
            'type' => 'premium',
            'max_businesses' => 5,
            'monthly_message_quota' => 1000,
            'monthly_ai_quota' => 200,
            'daily_summarize_limit' => 20,
            'price_monthly' => 300,
            'price_yearly' => 3000,
            'is_active' => true,
        ]);

        $this->owner = User::factory()->create();
        Subscription::create([
            'user_id' => $this->owner->id,
            'plan_id' => $plan->id,
            'status' => 'active',
            'messages_limit' => 1000,
            'ai_messages_limit' => 200,
            'starts_at' => now(),
            'ends_at' => now()->addMonth(),
        ]);

        $this->business = Business::create([
            'user_id' => $this->owner->id,
            'name' => 'Vertex API Store',
        ]);

        $this->ownerToken = $this->owner->createToken('test', ['role:owner'])->plainTextToken;
    }

    public function test_dashboard_businesses_profile_subscription_and_guide_endpoints(): void
    {
        $this->withToken($this->ownerToken)
            ->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.business.id', $this->business->id);

        $this->withToken($this->ownerToken)
            ->getJson('/api/v1/businesses')
            ->assertOk()
            ->assertJsonCount(1, 'data.businesses');

        $newBizRes = $this->withToken($this->ownerToken)
            ->postJson('/api/v1/businesses', ['name' => 'Second API Store'])
            ->assertCreated()
            ->assertJsonPath('data.business.name', 'Second API Store');

        $newBizId = $newBizRes->json('data.business.id');

        $this->withToken($this->ownerToken)
            ->postJson("/api/v1/businesses/{$newBizId}/switch")
            ->assertOk()
            ->assertJsonPath('data.bootstrap.currentBusiness.id', $newBizId);

        $this->withToken($this->ownerToken)
            ->patchJson('/api/v1/profile', [
                'name' => 'Updated Merchant',
                'email' => $this->owner->email,
            ])
            ->assertOk()
            ->assertJsonPath('data.user.name', 'Updated Merchant');

        $this->withToken($this->ownerToken)
            ->getJson('/api/v1/subscription')
            ->assertOk()
            ->assertJsonPath('data.activeSubscription.plan.name', 'Business Pro');

        $this->withToken($this->ownerToken)
            ->getJson('/api/v1/guide')
            ->assertOk()
            ->assertJsonPath('data.business.id', $this->business->id);
    }

    public function test_inbox_media_signed_preview_url_and_contacts_and_team_crud(): void
    {
        Storage::fake('local');
        Bus::fake([SendOutboundMessageJob::class]);
        Event::fake([MessageSent::class]);

        $contact = Contact::create([
            'business_id' => $this->business->id,
            'name' => '=SUM(1,2)',
            'phone' => '+201099887766',
            'platform' => 'whatsapp',
            'platform_sender_id' => '201099887766@s.whatsapp.net',
        ]);

        $conv = Conversation::create([
            'business_id' => $this->business->id,
            'contact_id' => $contact->id,
            'platform' => 'whatsapp',
            'status' => 'open',
            'last_message_at' => now(),
        ]);

        // Send message with image attachment
        $file = UploadedFile::fake()->image('product.jpg', 300, 300);
        $sendRes = $this->withToken($this->ownerToken)
            ->post("/api/v1/inbox/{$conv->id}/messages", [
                'body' => 'شوف الصورة',
                'attachment' => $file,
            ], ['Accept' => 'application/json']);

        $sendRes->assertOk()
            ->assertJsonPath('data.message.type', 'image');

        $attachmentJson = $sendRes->json('data.message.attachments.0');
        $this->assertNotEmpty($attachmentJson['signed_preview_url'] ?? null);
        $this->assertArrayNotHasKey('file_path', $attachmentJson);
        $this->assertArrayNotHasKey('disk', $attachmentJson);

        $attachmentModel = MessageAttachment::firstOrFail();
        $this->withToken($this->ownerToken)
            ->get("/api/v1/media/attachments/{$attachmentModel->id}")
            ->assertOk();

        // Toggle AI
        $this->withToken($this->ownerToken)
            ->patchJson("/api/v1/inbox/{$conv->id}/ai-toggle", ['ai_enabled' => false])
            ->assertOk()
            ->assertJsonPath('data.ai_enabled', false);

        // Contacts export neutralizes CSV injection
        $csvRes = $this->withToken($this->ownerToken)
            ->get('/api/v1/contacts/export')
            ->assertOk();
        $this->assertStringContainsString("'=SUM(1,2)", $csvRes->streamedContent());

        // Team member creation with per-store assignments
        $teamRes = $this->withToken($this->ownerToken)
            ->postJson('/api/v1/team', [
                'name' => 'Sarah Supervisor',
                'email' => 'sarah.sup@example.com',
                'password' => 'Password123!',
                'assignments' => [
                    ['business_id' => $this->business->id, 'role' => 'supervisor'],
                ],
            ]);

        $teamRes->assertCreated()
            ->assertJsonPath('data.member.role', 'supervisor');

        $memberId = $teamRes->json('data.member.id');
        $this->withToken($this->ownerToken)
            ->patchJson("/api/v1/team/{$memberId}/toggle-status")
            ->assertOk()
            ->assertJsonPath('data.member.is_active', false);
    }

    public function test_channels_auto_reply_and_super_admin_api_endpoints(): void
    {
        Http::fake([
            'https://api.telegram.org/bot12345:secret_tok/getMe' => Http::response(['ok' => true, 'result' => ['username' => 'vertex_bot']], 200),
            'https://api.telegram.org/bot12345:secret_tok/setWebhook' => Http::response(['ok' => true], 200),
        ]);

        // Connect telegram & confirm bot_token never leaks
        $tgRes = $this->withToken($this->ownerToken)
            ->postJson("/api/v1/businesses/{$this->business->id}/channels/telegram", [
                'bot_token' => '12345:secret_tok',
            ]);
        $tgRes->assertOk()->assertJsonPath('data.telegram.bot_username', 'vertex_bot');
        $this->assertStringNotContainsString('12345:secret_tok', $tgRes->getContent());

        // Auto-reply rules CRUD
        $ruleRes = $this->withToken($this->ownerToken)
            ->postJson("/api/v1/businesses/{$this->business->id}/auto-reply-rules", [
                'name' => 'Greeting',
                'platform' => 'all',
                'trigger_type' => 'keyword',
                'match_type' => 'contains',
                'keywords' => 'مرحبا,اهلا',
                'reply_text' => 'أهلاً بك!',
                'priority' => 5,
            ])
            ->assertCreated();

        $ruleId = $ruleRes->json('data.rule.id');
        $this->withToken($this->ownerToken)
            ->patchJson("/api/v1/businesses/{$this->business->id}/auto-reply-rules/{$ruleId}/toggle")
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        // AI settings save without per-store api key
        $this->withToken($this->ownerToken)
            ->postJson("/api/v1/businesses/{$this->business->id}/ai-settings", [
                'ai_enabled' => true,
                'ai_model' => 'llama-3.3-70b-versatile',
                'ai_personality' => 'ودود',
            ])
            ->assertOk()
            ->assertJsonPath('data.aiSetting.ai_enabled', true);

        // SuperAdmin API overview + TikTok scopes + Plan 0 quota preservation
        $admin = User::factory()->create(['is_super_admin' => true]);
        SystemSetting::set('groq_api_key', 'gsk_super_secret_1234', 'groq');
        $adminToken = $admin->createToken('admin', ['role:super_admin'])->plainTextToken;
        $this->app['auth']->forgetGuards();

        $this->withToken($adminToken)
            ->postJson('/api/v1/admin/settings/tiktok', [
                'client_key' => 'tt_key',
                'client_secret' => '',
                'scopes' => 'user.info.basic,im.chat',
            ])
            ->assertOk();

        $this->withToken($adminToken)
            ->postJson('/api/v1/admin/plans', [
                'name' => 'Zero Quota Test',
                'type' => 'standard',
                'monthly_message_quota' => 0,
                'monthly_ai_quota' => 0,
                'daily_summarize_limit' => 0,
                'price_monthly' => 50,
                'price_yearly' => 500,
            ])
            ->assertCreated()
            ->assertJsonPath('data.plan.monthly_message_quota', 0)
            ->assertJsonPath('data.plan.daily_summarize_limit', 0);

        $overviewRes = $this->withToken($adminToken)
            ->getJson('/api/v1/admin/overview?businesses_search=Vertex')
            ->assertOk()
            ->assertJsonPath('data.appSettings.tiktok.scopes', 'user.info.basic,im.chat')
            ->assertJsonPath('data.appSettings.groq.has_api_key', true);

        $this->assertStringNotContainsString('gsk_super_secret_1234', $overviewRes->getContent());
    }
}
