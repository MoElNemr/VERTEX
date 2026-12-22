<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\BusinessAiSetting;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Product;
use App\Models\SystemSetting;
use App\Models\TeamMember;
use App\Models\User;
use App\Services\AiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProductCatalogTest extends TestCase
{
    use RefreshDatabase;

    protected User $owner;

    protected Business $business;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create();
        $this->business = Business::create([
            'user_id' => $this->owner->id,
            'name' => 'Catalog Test Store',
        ]);
    }

    public function test_owner_can_perform_full_crud_on_products(): void
    {
        Sanctum::actingAs($this->owner, ['role:owner']);

        $createResponse = $this->withHeaders(['X-Business-Id' => $this->business->id])
            ->postJson('/api/v1/products', [
                'name' => 'تيشيرت قطني فاخر',
                'sku' => 'TSH-001',
                'price' => 350.50,
                'currency' => 'EGP',
                'stock_quantity' => 25,
                'variants' => [
                    'sizes' => ['M', 'L', 'XL'],
                    'colors' => ['أسود', 'أبيض'],
                ],
                'description' => 'تيشيرت قطن 100% عالي الجودة',
                'image_url' => 'https://example.com/tshirt.jpg',
                'is_active' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('data.product.name', 'تيشيرت قطني فاخر')
            ->assertJsonPath('data.product.sku', 'TSH-001')
            ->assertJsonPath('data.product.stock_quantity', 25)
            ->assertJsonPath('data.product.is_active', true);

        $productId = $createResponse->json('data.product.id');

        $this->withHeaders(['X-Business-Id' => $this->business->id])
            ->getJson('/api/v1/products')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('stats.total', 1)
            ->assertJsonPath('stats.active', 1)
            ->assertJsonPath('can_manage', true);

        $this->withHeaders(['X-Business-Id' => $this->business->id])
            ->getJson("/api/v1/products/{$productId}")
            ->assertOk()
            ->assertJsonPath('data.product.id', $productId);

        $this->withHeaders(['X-Business-Id' => $this->business->id])
            ->putJson("/api/v1/products/{$productId}", [
                'name' => 'تيشيرت قطني محدث',
                'price' => 399.00,
                'stock_quantity' => 10,
            ])
            ->assertOk()
            ->assertJsonPath('data.product.name', 'تيشيرت قطني محدث')
            ->assertJsonPath('data.product.price', '399.00')
            ->assertJsonPath('data.product.stock_quantity', 10);

        $this->withHeaders(['X-Business-Id' => $this->business->id])
            ->deleteJson("/api/v1/products/{$productId}")
            ->assertOk();

        $this->assertSoftDeleted('products', ['id' => $productId]);
    }

    public function test_search_active_filter_and_toggle_work(): void
    {
        Sanctum::actingAs($this->owner, ['role:owner']);

        $activeShirt = Product::factory()->create([
            'business_id' => $this->business->id,
            'name' => 'قميص كلاسيك',
            'sku' => 'SHIRT-100',
            'is_active' => true,
            'stock_quantity' => 15,
        ]);

        Product::factory()->inactive()->create([
            'business_id' => $this->business->id,
            'name' => 'بنطال جينز',
            'sku' => 'JEANS-200',
            'stock_quantity' => 5,
        ]);

        $this->withHeaders(['X-Business-Id' => $this->business->id])
            ->getJson('/api/v1/products?search=SHIRT-100')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $activeShirt->id);

        $this->withHeaders(['X-Business-Id' => $this->business->id])
            ->getJson('/api/v1/products?search=جينز')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->withHeaders(['X-Business-Id' => $this->business->id])
            ->getJson('/api/v1/products?is_active=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $activeShirt->id);

        $this->withHeaders(['X-Business-Id' => $this->business->id])
            ->getJson('/api/v1/products?is_active=0')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->withHeaders(['X-Business-Id' => $this->business->id])
            ->patchJson("/api/v1/products/{$activeShirt->id}/toggle-active")
            ->assertOk()
            ->assertJsonPath('data.product.is_active', false);

        $this->assertDatabaseHas('products', [
            'id' => $activeShirt->id,
            'is_active' => false,
        ]);
    }

    public function test_store_admin_can_manage_products_while_agent_is_read_only(): void
    {
        $admin = TeamMember::create([
            'user_id' => $this->owner->id,
            'name' => 'Store Admin',
            'email' => 'admin-catalog@example.com',
            'password' => 'password123',
            'role' => 'admin',
            'is_active' => true,
        ]);
        $admin->businesses()->attach($this->business->id, ['role' => 'admin']);

        $agent = TeamMember::create([
            'user_id' => $this->owner->id,
            'name' => 'Support Agent',
            'email' => 'agent-catalog@example.com',
            'password' => 'password123',
            'role' => 'agent',
            'is_active' => true,
        ]);
        $agent->businesses()->attach($this->business->id, ['role' => 'agent']);

        Sanctum::actingAs($admin, ['role:team']);

        $created = $this->withHeaders(['X-Business-Id' => $this->business->id])
            ->postJson('/api/v1/products', [
                'name' => 'حقيبة جلدية',
                'price' => 850,
                'stock_quantity' => 8,
            ])
            ->assertCreated();

        $productId = $created->json('data.product.id');

        Sanctum::actingAs($agent, ['role:team']);

        $this->withHeaders(['X-Business-Id' => $this->business->id])
            ->getJson('/api/v1/products')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('can_manage', false);

        $this->withHeaders(['X-Business-Id' => $this->business->id])
            ->getJson("/api/v1/products/{$productId}")
            ->assertOk();

        $this->withHeaders(['X-Business-Id' => $this->business->id])
            ->postJson('/api/v1/products', [
                'name' => 'محاولة إضافة',
                'price' => 100,
            ])
            ->assertForbidden();

        $this->withHeaders(['X-Business-Id' => $this->business->id])
            ->putJson("/api/v1/products/{$productId}", [
                'name' => 'محاولة تعديل',
            ])
            ->assertForbidden();

        $this->withHeaders(['X-Business-Id' => $this->business->id])
            ->patchJson("/api/v1/products/{$productId}/toggle-active")
            ->assertForbidden();

        $this->withHeaders(['X-Business-Id' => $this->business->id])
            ->deleteJson("/api/v1/products/{$productId}")
            ->assertForbidden();
    }

    public function test_cross_tenant_isolation_blocks_access_to_other_business_products(): void
    {
        $otherOwner = User::factory()->create();
        $otherBusiness = Business::create([
            'user_id' => $otherOwner->id,
            'name' => 'Other Store',
        ]);

        $otherProduct = Product::factory()->create([
            'business_id' => $otherBusiness->id,
            'name' => 'منتج متجر آخر',
        ]);

        Product::factory()->create([
            'business_id' => $this->business->id,
            'name' => 'منتج متجرنا',
        ]);

        Sanctum::actingAs($this->owner, ['role:owner']);

        $this->withHeaders(['X-Business-Id' => $this->business->id])
            ->getJson('/api/v1/products')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'منتج متجرنا');

        $this->withHeaders(['X-Business-Id' => $this->business->id])
            ->getJson("/api/v1/products/{$otherProduct->id}")
            ->assertForbidden();

        $this->withHeaders(['X-Business-Id' => $this->business->id])
            ->putJson("/api/v1/products/{$otherProduct->id}", [
                'name' => 'اختراق',
            ])
            ->assertForbidden();

        $this->withHeaders(['X-Business-Id' => $this->business->id])
            ->patchJson("/api/v1/products/{$otherProduct->id}/toggle-active")
            ->assertForbidden();

        $this->withHeaders(['X-Business-Id' => $this->business->id])
            ->deleteJson("/api/v1/products/{$otherProduct->id}")
            ->assertForbidden();
    }

    public function test_unpaid_subscription_blocks_product_write_operations(): void
    {
        $unpaidOwner = User::factory()->unpaid()->create();
        $unpaidBusiness = Business::create([
            'user_id' => $unpaidOwner->id,
            'name' => 'Read Only Store',
        ]);
        $product = Product::factory()->create([
            'business_id' => $unpaidBusiness->id,
            'name' => 'منتج موجود',
        ]);

        Sanctum::actingAs($unpaidOwner, ['role:owner']);

        $this->withHeaders(['X-Business-Id' => $unpaidBusiness->id])
            ->getJson('/api/v1/products')
            ->assertOk();

        $this->withHeaders(['X-Business-Id' => $unpaidBusiness->id])
            ->postJson('/api/v1/products', [
                'name' => 'منتج جديد',
                'price' => 150,
            ])
            ->assertStatus(402)
            ->assertJsonPath('code', 'SUBSCRIPTION_READ_ONLY');

        $this->withHeaders(['X-Business-Id' => $unpaidBusiness->id])
            ->putJson("/api/v1/products/{$product->id}", [
                'name' => 'تحديث مرفوض',
            ])
            ->assertStatus(402)
            ->assertJsonPath('code', 'SUBSCRIPTION_READ_ONLY');

        $this->withHeaders(['X-Business-Id' => $unpaidBusiness->id])
            ->patchJson("/api/v1/products/{$product->id}/toggle-active")
            ->assertStatus(402)
            ->assertJsonPath('code', 'SUBSCRIPTION_READ_ONLY');

        $this->withHeaders(['X-Business-Id' => $unpaidBusiness->id])
            ->deleteJson("/api/v1/products/{$product->id}")
            ->assertStatus(402)
            ->assertJsonPath('code', 'SUBSCRIPTION_READ_ONLY');
    }

    public function test_ai_service_injects_only_active_in_stock_products_into_auto_reply_and_suggest_reply(): void
    {
        SystemSetting::set('groq_enabled', '1');
        SystemSetting::set('groq_api_key', 'test-groq-key');

        $activeProduct = Product::factory()->create([
            'business_id' => $this->business->id,
            'name' => 'جاكيت شتوي متاح',
            'price' => 1200,
            'currency' => 'EGP',
            'stock_quantity' => 7,
            'variants' => ['sizes' => ['L', 'XL']],
            'is_active' => true,
        ]);

        $inactiveProduct = Product::factory()->inactive()->create([
            'business_id' => $this->business->id,
            'name' => 'منتج غير مفعل',
            'stock_quantity' => 20,
        ]);

        $outOfStockProduct = Product::factory()->outOfStock()->create([
            'business_id' => $this->business->id,
            'name' => 'منتج نفد مخزونه',
            'is_active' => true,
        ]);

        $otherBusiness = Business::create([
            'user_id' => User::factory()->create()->id,
            'name' => 'Another Business',
        ]);
        $otherProduct = Product::factory()->create([
            'business_id' => $otherBusiness->id,
            'name' => 'منتج متجر منافس',
            'is_active' => true,
            'stock_quantity' => 10,
        ]);

        $contact = Contact::create([
            'business_id' => $this->business->id,
            'name' => 'Ahmed',
            'platform' => 'whatsapp',
            'platform_sender_id' => '201000000001',
        ]);

        $conversation = Conversation::create([
            'business_id' => $this->business->id,
            'contact_id' => $contact->id,
            'platform' => 'whatsapp',
            'status' => 'open',
            'unread_count' => 0,
            'last_message_at' => now(),
        ]);

        $setting = BusinessAiSetting::create([
            'business_id' => $this->business->id,
            'ai_enabled' => true,
            'ai_personality' => 'مساعد متجر ودود',
        ]);

        $capturedSystemPrompts = [];
        Http::fake(function (Request $request) use (&$capturedSystemPrompts) {
            $messages = $request->data()['messages'] ?? [];
            $capturedSystemPrompts[] = (string) ($messages[0]['content'] ?? '');

            return Http::response([
                'choices' => [
                    ['message' => ['content' => 'الجاكيت الشتوي متاح بسعر 1200 EGP']],
                ],
            ], 200);
        });

        $aiService = app(AiService::class);
        $aiService->autoReply($conversation, $setting, 'بكام الجاكيت؟');
        $aiService->suggestReply($conversation, $setting);

        $this->assertCount(2, $capturedSystemPrompts);

        foreach ($capturedSystemPrompts as $systemPrompt) {
            $this->assertStringContainsString($activeProduct->name, $systemPrompt);
            $this->assertStringContainsString('1200', $systemPrompt);
            $this->assertStringContainsString('EGP', $systemPrompt);
            $this->assertStringContainsString('"stock":7', $systemPrompt);
            $this->assertStringNotContainsString($inactiveProduct->name, $systemPrompt);
            $this->assertStringNotContainsString($outOfStockProduct->name, $systemPrompt);
            $this->assertStringNotContainsString($otherProduct->name, $systemPrompt);
        }
    }
}
