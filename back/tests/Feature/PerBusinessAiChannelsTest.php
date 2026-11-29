<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\BusinessAiSetting;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\AiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PerBusinessAiChannelsTest extends TestCase
{
    use RefreshDatabase;

    protected User $merchant;

    protected Business $shoesStore;

    protected Business $clothesStore;

    protected function setUp(): void
    {
        parent::setUp();

        $this->merchant = User::factory()->create();

        // متجر أحذية
        $this->shoesStore = Business::create([
            'user_id' => $this->merchant->id,
            'name' => 'متجر الأحذية الذهبية',
        ]);

        // متجر ملابس
        $this->clothesStore = Business::create([
            'user_id' => $this->merchant->id,
            'name' => 'متجر ملابس الأناقة',
        ]);
    }

    public function test_channels_endpoint_loads_with_ai_settings_for_each_business(): void
    {
        Sanctum::actingAs($this->merchant, ['role:owner']);

        // Channels payload for Shoes Store
        $res = $this->withHeaders(['X-Business-Id' => $this->shoesStore->id])
            ->getJson("/api/v1/businesses/{$this->shoesStore->id}/channels");

        $res->assertOk()
            ->assertJsonPath('data.aiSetting.business_id', $this->shoesStore->id);

        // Channels payload for Clothes Store
        $resClothes = $this->withHeaders(['X-Business-Id' => $this->clothesStore->id])
            ->getJson("/api/v1/businesses/{$this->clothesStore->id}/channels");

        $resClothes->assertOk()
            ->assertJsonPath('data.business.id', $this->clothesStore->id)
            ->assertJsonPath('data.aiSetting.business_id', $this->clothesStore->id);
    }

    public function test_each_store_maintains_independent_ai_prompts_and_settings(): void
    {
        Sanctum::actingAs($this->merchant, ['role:owner']);

        // 1. Configure Shoes Store AI
        $shoesPrompt = 'قواعد متجر الأحذية: المقاسات أوروبية من 37 إلى 46، شحن 48 ساعة مع إمكانية المعاينة قبل الاستلام.';
        $this->withHeaders(['X-Business-Id' => $this->shoesStore->id])
            ->postJson("/api/v1/businesses/{$this->shoesStore->id}/ai-settings", [
                'ai_enabled' => true,
                'ai_model' => 'gpt-4o-mini',
                'ai_personality' => 'مستشار مبيعات خبير في الأحذية والمقاسات',
                'ai_instructions' => $shoesPrompt,
                'working_hours_only' => false,
            ])
            ->assertOk();

        // 2. Configure Clothes Store AI
        $clothesPrompt = 'قواعد متجر الملابس: كولكشن الصيف مقاسات S إلى 3XL، قطن 100%، الاسترجاع مع وجود التيكت كارت.';
        $this->withHeaders(['X-Business-Id' => $this->clothesStore->id])
            ->postJson("/api/v1/businesses/{$this->clothesStore->id}/ai-settings", [
                'ai_enabled' => false,
                'ai_model' => 'gpt-4o',
                'ai_personality' => 'منسق أزياء راقي يساعد في تنسيق الأطقم',
                'ai_instructions' => $clothesPrompt,
                'working_hours_only' => true,
                'work_start_hour' => 10,
                'work_end_hour' => 19,
            ])
            ->assertOk();

        // 3. Assert Shoes Store in DB has exact shoes prompt and is enabled
        $shoesSetting = BusinessAiSetting::withoutGlobalScopes()->where('business_id', $this->shoesStore->id)->first();
        $this->assertNotNull($shoesSetting);
        $this->assertTrue((bool) $shoesSetting->ai_enabled);
        $this->assertEquals('gpt-4o-mini', $shoesSetting->ai_model);
        $this->assertEquals($shoesPrompt, $shoesSetting->ai_instructions);
        $this->assertFalse((bool) $shoesSetting->working_hours_only);

        // 4. Assert Clothes Store in DB has exact clothes prompt and is disabled
        $clothesSetting = BusinessAiSetting::withoutGlobalScopes()->where('business_id', $this->clothesStore->id)->first();
        $this->assertNotNull($clothesSetting);
        $this->assertFalse((bool) $clothesSetting->ai_enabled);
        $this->assertEquals('gpt-4o', $clothesSetting->ai_model);
        $this->assertEquals($clothesPrompt, $clothesSetting->ai_instructions);
        $this->assertTrue((bool) $clothesSetting->working_hours_only);
        $this->assertEquals(10, $clothesSetting->work_start_hour);
        $this->assertEquals(19, $clothesSetting->work_end_hour);

        // 5. Updating Clothes Store again does NOT affect Shoes Store
        $this->withHeaders(['X-Business-Id' => $this->clothesStore->id])
            ->postJson("/api/v1/businesses/{$this->clothesStore->id}/ai-settings", [
                'ai_enabled' => true,
                'ai_instructions' => 'تحديث جديد لمتجر الملابس فقط',
            ])
            ->assertOk();

        $this->assertEquals($shoesPrompt, $shoesSetting->fresh()->ai_instructions);
        $this->assertEquals('تحديث جديد لمتجر الملابس فقط', $clothesSetting->fresh()->ai_instructions);
    }

    public function test_ai_settings_show_endpoint_returns_business_ai_setting(): void
    {
        Sanctum::actingAs($this->merchant, ['role:owner']);

        $res = $this->withHeaders(['X-Business-Id' => $this->shoesStore->id])
            ->getJson("/api/v1/businesses/{$this->shoesStore->id}/ai-settings");

        $res->assertOk()
            ->assertJsonPath('data.aiSetting.business_id', $this->shoesStore->id);
    }

    public function test_ai_setting_update_includes_tiktok_default_and_ignores_per_store_api_key(): void
    {
        Sanctum::actingAs($this->merchant, ['role:owner']);

        $res = $this->withHeaders(['X-Business-Id' => $this->shoesStore->id])
            ->postJson("/api/v1/businesses/{$this->shoesStore->id}/ai-settings", [
                'ai_enabled' => true,
                'ai_model' => 'llama-3.3-70b-versatile',
                'api_key' => 'gsk_should_be_ignored_per_store',
            ]);

        $res->assertOk();

        $shoesSetting = BusinessAiSetting::withoutGlobalScopes()->where('business_id', $this->shoesStore->id)->first();

        $this->assertNotNull($shoesSetting);
        $this->assertEquals('groq', $shoesSetting->provider);
        $this->assertNull($shoesSetting->api_key);
        $this->assertContains('tiktok', $shoesSetting->auto_reply_platforms ?? []);
    }

    public function test_multiple_stores_share_centralized_groq_api_key_from_system_settings(): void
    {
        SystemSetting::set('groq_api_key', 'gsk_centralized_master_key_999', true);
        Sanctum::actingAs($this->merchant, ['role:owner']);

        $this->withHeaders(['X-Business-Id' => $this->shoesStore->id])
            ->postJson("/api/v1/businesses/{$this->shoesStore->id}/ai-settings", [
                'ai_enabled' => true,
                'ai_model' => 'llama-3.3-70b-versatile',
                'ai_instructions' => 'تعليمات متجر الأحذية فقط',
            ])
            ->assertOk();

        $this->withHeaders(['X-Business-Id' => $this->clothesStore->id])
            ->postJson("/api/v1/businesses/{$this->clothesStore->id}/ai-settings", [
                'ai_enabled' => true,
                'ai_model' => 'llama-3.1-8b-instant',
                'ai_instructions' => 'تعليمات متجر الملابس فقط',
            ])
            ->assertOk();

        $shoesSetting = BusinessAiSetting::withoutGlobalScopes()->where('business_id', $this->shoesStore->id)->first();
        $clothesSetting = BusinessAiSetting::withoutGlobalScopes()->where('business_id', $this->clothesStore->id)->first();

        $this->assertEquals('تعليمات متجر الأحذية فقط', $shoesSetting->ai_instructions);
        $this->assertEquals('تعليمات متجر الملابس فقط', $clothesSetting->ai_instructions);
        $this->assertEquals('gsk_centralized_master_key_999', SystemSetting::get('groq_api_key'));
    }

    public function test_ai_service_makes_direct_call_to_groq_api_using_centralized_system_key(): void
    {
        SystemSetting::set('groq_api_key', 'gsk_test_centralized_groq_endpoint_key', true);

        Http::fake([
            'https://api.groq.com/openai/v1/chat/completions' => Http::response([
                'choices' => [
                    [
                        'message' => [
                            'content' => 'مرحباً بك في متجر الأحذية! هذا رد تم توليده مباشرة عبر Groq.',
                        ],
                    ],
                ],
            ], 200),
        ]);

        $setting = BusinessAiSetting::create([
            'business_id' => $this->shoesStore->id,
            'ai_enabled' => true,
            'provider' => 'groq',
            'ai_model' => 'llama-3.3-70b-versatile',
            'ai_personality' => 'مساعد متجر أحذية محترف',
        ]);

        $contact = Contact::create([
            'business_id' => $this->shoesStore->id,
            'name' => 'Ahmed Test',
            'platform' => 'whatsapp',
            'platform_sender_id' => '201012345678',
        ]);

        $conversation = Conversation::create([
            'business_id' => $this->shoesStore->id,
            'contact_id' => $contact->id,
            'platform' => 'whatsapp',
            'status' => 'open',
            'unread_count' => 0,
            'last_message_at' => now(),
        ]);

        $reply = app(AiService::class)->autoReply($conversation, $setting, 'هل المقاس 42 متوفر؟');

        $this->assertEquals('مرحباً بك في متجر الأحذية! هذا رد تم توليده مباشرة عبر Groq.', $reply);

        Http::assertSent(function (Request $request) {
            return $request->url() === 'https://api.groq.com/openai/v1/chat/completions'
                && $request->hasHeader('Authorization', 'Bearer gsk_test_centralized_groq_endpoint_key')
                && $request['model'] === 'llama-3.3-70b-versatile';
        });
    }
}
