<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\Product;
use App\Services\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

class ProductController extends Controller
{
    /**
     * List paginated products for the active business with search and active filtering.
     */
    public function index(Request $request): JsonResponse
    {
        $business = $this->resolveActiveBusiness();
        $this->authorizeActor('viewAny', [Product::class, $business], $request);

        $search = trim((string) $request->query('search', ''));
        $activeFilter = $request->query('is_active', $request->query('status'));

        $query = Product::where('business_id', $business->id);

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%");
            });
        }

        if ($activeFilter !== null && $activeFilter !== '' && $activeFilter !== 'all') {
            if (in_array((string) $activeFilter, ['1', 'true', 'active'], true)) {
                $query->where('is_active', true);
            } elseif (in_array((string) $activeFilter, ['0', 'false', 'inactive'], true)) {
                $query->where('is_active', false);
            }
        }

        $products = $query->orderByDesc('updated_at')->orderByDesc('id')->paginate(20)->withQueryString();

        $baseQuery = Product::where('business_id', $business->id);
        $stats = [
            'total' => (clone $baseQuery)->count(),
            'active' => (clone $baseQuery)->where('is_active', true)->count(),
            'inactive' => (clone $baseQuery)->where('is_active', false)->count(),
            'out_of_stock' => (clone $baseQuery)->where('stock_quantity', '<=', 0)->count(),
        ];

        $canManage = Gate::forUser($this->resolveActor($request))->allows('create', [Product::class, $business]);

        return JsonResource::collection($products)
            ->additional([
                'business' => $business->only(['id', 'name']),
                'stats' => $stats,
                'can_manage' => $canManage,
                'filters' => [
                    'search' => $search !== '' ? $search : null,
                    'is_active' => $activeFilter,
                ],
            ])
            ->response();
    }

    /**
     * Show a single product belonging to the active business.
     */
    public function show(Request $request, Product $product): JsonResponse
    {
        $this->authorizeActor('view', $product, $request);

        return response()->json([
            'data' => [
                'product' => $product,
            ],
        ]);
    }

    /**
     * Store a new product in the active business catalog.
     */
    public function store(Request $request): JsonResponse
    {
        $business = $this->resolveActiveBusiness();
        $this->authorizeActor('create', [Product::class, $business], $request);

        $validated = $this->validateProduct($request);
        $variants = $this->normalizeVariants($validated['variants'] ?? null);

        $product = Product::withoutGlobalScopes()->create([
            'business_id' => $business->id,
            'name' => $validated['name'],
            'sku' => $validated['sku'] ?? null,
            'price' => $validated['price'],
            'currency' => $validated['currency'] ?? 'EGP',
            'stock_quantity' => $validated['stock_quantity'] ?? 0,
            'variants' => $variants,
            'description' => $validated['description'] ?? null,
            'image_url' => $validated['image_url'] ?? null,
            'is_active' => $validated['is_active'] ?? true,
        ]);

        return response()->json([
            'data' => ['product' => $product],
            'message' => "تمت إضافة المنتج {$product->name} بنجاح.",
        ], 201);
    }

    /**
     * Update an existing product in the catalog.
     */
    public function update(Request $request, Product $product): JsonResponse
    {
        $this->authorizeActor('update', $product, $request);

        $validated = $this->validateProduct($request, true);
        $updateData = [];

        foreach (['name', 'sku', 'price', 'currency', 'stock_quantity', 'description', 'image_url', 'is_active'] as $field) {
            if (array_key_exists($field, $validated)) {
                $updateData[$field] = $validated[$field];
            }
        }

        if (array_key_exists('variants', $validated)) {
            $updateData['variants'] = $this->normalizeVariants($validated['variants']);
        }

        $product->update($updateData);

        return response()->json([
            'data' => ['product' => $product->fresh()],
            'message' => 'تم تحديث بيانات المنتج بنجاح.',
        ]);
    }

    /**
     * Toggle active status of a product.
     */
    public function toggleActive(Request $request, Product $product): JsonResponse
    {
        $this->authorizeActor('update', $product, $request);

        $product->update([
            'is_active' => ! $product->is_active,
        ]);

        $statusLabel = $product->is_active ? 'تفعيل' : 'إيقاف';

        return response()->json([
            'data' => ['product' => $product->fresh()],
            'message' => "تم {$statusLabel} المنتج بنجاح.",
        ]);
    }

    /**
     * Soft-delete a product from the catalog.
     */
    public function destroy(Request $request, Product $product): JsonResponse
    {
        $this->authorizeActor('delete', $product, $request);

        $product->delete();

        return response()->json([
            'data' => null,
            'message' => 'تم حذف المنتج بنجاح.',
        ]);
    }

    protected function resolveActiveBusiness(): Business
    {
        $currentBusinessId = app(TenantContext::class)->id();
        if (! $currentBusinessId) {
            abort(404, 'لا يوجد متجر نشط حالياً.');
        }

        return Business::findOrFail($currentBusinessId);
    }

    /**
     * @return array<string, mixed>
     */
    protected function validateProduct(Request $request, bool $isUpdate = false): array
    {
        $requiredRule = $isUpdate ? 'sometimes' : 'required';

        return $request->validate([
            'name' => [$requiredRule, 'string', 'max:255'],
            'sku' => ['nullable', 'string', 'max:100'],
            'price' => [$requiredRule, 'numeric', 'min:0', 'max:999999999.99'],
            'currency' => ['nullable', 'string', 'max:10'],
            'stock_quantity' => ['nullable', 'integer', 'min:0'],
            'variants' => ['nullable', 'array'],
            'description' => ['nullable', 'string', 'max:5000'],
            'image_url' => ['nullable', 'url', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'name.required' => 'اسم المنتج مطلوب.',
            'price.required' => 'سعر المنتج مطلوب.',
            'price.numeric' => 'السعر يجب أن يكون رقماً صحيحاً أو عشرياً.',
            'price.min' => 'السعر لا يمكن أن يكون سالباً.',
            'stock_quantity.integer' => 'الكمية يجب أن تكون رقماً صحيحاً.',
            'stock_quantity.min' => 'الكمية لا يمكن أن تكون سالبة.',
            'image_url.url' => 'رابط الصورة غير صالح.',
        ]);
    }

    /**
     * Normalize variants payload into clean arrays while preserving valid keys.
     *
     * @param  array<string, mixed>|null  $variants
     * @return array<string, mixed>|null
     */
    protected function normalizeVariants(?array $variants): ?array
    {
        if ($variants === null || $variants === []) {
            return null;
        }

        $normalized = [];
        foreach ($variants as $key => $value) {
            $cleanKey = trim((string) $key);
            if ($cleanKey === '') {
                continue;
            }

            if (is_string($value)) {
                $items = array_values(array_filter(array_map('trim', explode(',', $value)), fn (string $v): bool => $v !== ''));
                if ($items !== []) {
                    $normalized[$cleanKey] = $items;
                }
            } elseif (is_array($value)) {
                $items = array_values(array_filter(array_map(fn ($v): string => trim((string) $v), $value), fn (string $v): bool => $v !== ''));
                if ($items !== []) {
                    $normalized[$cleanKey] = $items;
                }
            }
        }

        return $normalized !== [] ? $normalized : null;
    }
}
