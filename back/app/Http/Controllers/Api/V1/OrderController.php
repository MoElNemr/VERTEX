<?php

namespace App\Http\Controllers\Api\V1;

use App\Events\ConversationUpdated;
use App\Http\Controllers\Controller;
use App\Jobs\SendOrderWebhookJob;
use App\Models\Business;
use App\Models\Conversation;
use App\Models\Order;
use App\Services\PushNotificationService;
use App\Services\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrderController extends Controller
{
    /**
     * List paginated orders for the active business with status, platform, date, and search filters.
     */
    public function index(Request $request): JsonResponse
    {
        $business = $this->resolveActiveBusiness();
        $this->authorizeActor('viewAny', [Order::class, $business], $request);

        $query = $this->buildFilteredQuery($request, $business);
        $orders = $query
            ->with(['contact:id,name,phone,platform', 'conversation:id,platform,status', 'assignedAgent:id,name'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $baseQuery = Order::where('business_id', $business->id);
        $stats = [
            'total' => (clone $baseQuery)->count(),
            'pending' => (clone $baseQuery)->where('status', 'pending')->count(),
            'confirmed' => (clone $baseQuery)->where('status', 'confirmed')->count(),
            'shipped' => (clone $baseQuery)->where('status', 'shipped')->count(),
            'delivered' => (clone $baseQuery)->where('status', 'delivered')->count(),
            'cancelled' => (clone $baseQuery)->where('status', 'cancelled')->count(),
        ];

        $actor = $this->resolveActor($request);

        return JsonResource::collection($orders)
            ->additional([
                'business' => [
                    'id' => $business->id,
                    'name' => $business->name,
                    'order_webhook_url' => $business->order_webhook_url,
                ],
                'stats' => $stats,
                'can_manage_settings' => Gate::forUser($actor)->allows('manageSettings', [Order::class, $business]),
                'filters' => [
                    'search' => trim((string) $request->query('search', '')) ?: null,
                    'status' => $request->query('status'),
                    'platform' => $request->query('platform'),
                    'date_from' => $request->query('date_from'),
                    'date_to' => $request->query('date_to'),
                ],
            ])
            ->response();
    }

    /**
     * Store a new order in the active business.
     */
    public function store(Request $request): JsonResponse
    {
        $business = $this->resolveActiveBusiness();
        $this->authorizeActor('create', [Order::class, $business], $request);

        $validated = $request->validate([
            'conversation_id' => ['nullable', 'integer', 'exists:conversations,id'],
            'contact_id' => ['nullable', 'integer', 'exists:contacts,id'],
            'customer_name' => ['required', 'string', 'max:255'],
            'customer_phone' => ['nullable', 'string', 'max:50'],
            'governorate' => ['nullable', 'string', 'max:120'],
            'address' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.name' => ['required', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.price' => ['nullable', 'numeric', 'min:0'],
            'total_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999.99'],
            'currency' => ['nullable', 'string', 'max:10'],
            'status' => ['nullable', Rule::in(Order::STATUSES)],
            'notes' => ['nullable', 'string', 'max:3000'],
            'source_platform' => ['nullable', 'string', 'max:50'],
            'assigned_to' => [
                'nullable',
                'integer',
                Rule::exists('business_team_member', 'team_member_id')->where('business_id', $business->id),
            ],
        ], [
            'customer_name.required' => 'اسم العميل مطلوب.',
            'items.required' => 'يجب إضافة منتج واحد على الأقل.',
        ]);

        if (! empty($validated['conversation_id'])) {
            $conv = Conversation::where('business_id', $business->id)->findOrFail($validated['conversation_id']);
            $validated['source_platform'] = $validated['source_platform'] ?? $conv->platform;
            $validated['contact_id'] = $validated['contact_id'] ?? $conv->contact_id;
            $validated['assigned_to'] = $validated['assigned_to'] ?? $conv->assigned_to;
        }

        $items = $this->normalizeItems($validated['items']);
        $totalAmount = isset($validated['total_amount'])
            ? round((float) $validated['total_amount'], 2)
            : $this->calculateItemsTotal($items);

        $order = Order::withoutGlobalScopes()->create([
            'business_id' => $business->id,
            'conversation_id' => $validated['conversation_id'] ?? null,
            'contact_id' => $validated['contact_id'] ?? null,
            'customer_name' => $validated['customer_name'],
            'customer_phone' => $validated['customer_phone'] ?? null,
            'governorate' => $validated['governorate'] ?? null,
            'address' => $validated['address'] ?? null,
            'items' => $items,
            'total_amount' => $totalAmount,
            'currency' => $validated['currency'] ?? 'EGP',
            'status' => $validated['status'] ?? 'pending',
            'notes' => $validated['notes'] ?? null,
            'source_platform' => $validated['source_platform'] ?? null,
            'assigned_to' => $validated['assigned_to'] ?? null,
        ]);

        if ($order->status === 'confirmed' && ! empty($business->order_webhook_url)) {
            SendOrderWebhookJob::dispatch($order->id);
        }

        $this->broadcastConversationIfLinked($order);
        app(PushNotificationService::class)->notifyNewOrder($order);

        return response()->json([
            'data' => ['order' => $order->load(['contact:id,name,phone,platform', 'conversation:id,platform,status', 'assignedAgent:id,name'])],
            'message' => 'تم إنشاء الطلب بنجاح.',
        ], 201);
    }

    /**
     * Show a single order belonging to the active business.
     */
    public function show(Request $request, Order $order): JsonResponse
    {
        $this->authorizeActor('view', $order, $request);

        return response()->json([
            'data' => [
                'order' => $order->load(['contact:id,name,phone,platform', 'conversation:id,platform,status', 'assignedAgent:id,name']),
            ],
        ]);
    }

    /**
     * Update an order status (and optionally customer details/notes) and trigger webhook on confirmation.
     */
    public function updateStatus(Request $request, Order $order): JsonResponse
    {
        $this->authorizeActor('update', $order, $request);

        $validated = $request->validate([
            'status' => ['required', Rule::in(Order::STATUSES)],
            'customer_name' => ['sometimes', 'string', 'max:255'],
            'customer_phone' => ['sometimes', 'nullable', 'string', 'max:50'],
            'governorate' => ['sometimes', 'nullable', 'string', 'max:120'],
            'address' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:3000'],
        ], [
            'status.required' => 'حالة الطلب مطلوبة.',
            'status.in' => 'حالة الطلب غير صالحة.',
        ]);

        $previousStatus = $order->status;
        $order->update($validated);
        $order->refresh();

        $business = Business::find($order->business_id);
        if (
            $previousStatus !== 'confirmed'
            && $order->status === 'confirmed'
            && ! empty($business?->order_webhook_url)
        ) {
            SendOrderWebhookJob::dispatch($order->id);
        }

        $this->broadcastConversationIfLinked($order);

        return response()->json([
            'data' => [
                'order' => $order->load(['contact:id,name,phone,platform', 'conversation:id,platform,status', 'assignedAgent:id,name']),
            ],
            'message' => 'تم تحديث حالة الطلب بنجاح.',
        ]);
    }

    /**
     * Update per-business order webhook URL setting.
     */
    public function updateWebhookSettings(Request $request): JsonResponse
    {
        $business = $this->resolveActiveBusiness();
        $this->authorizeActor('manageSettings', [Order::class, $business], $request);

        $validated = $request->validate([
            'order_webhook_url' => ['nullable', 'url:http,https', 'max:1000'],
        ], [
            'order_webhook_url.url' => 'رابط Webhook يجب أن يبدأ بـ http:// أو https:// وأن يكون صالحاً.',
        ]);

        $business->update([
            'order_webhook_url' => ! empty($validated['order_webhook_url']) ? trim((string) $validated['order_webhook_url']) : null,
        ]);

        return response()->json([
            'data' => [
                'order_webhook_url' => $business->order_webhook_url,
            ],
            'message' => 'تم حفظ إعدادات Webhook بنجاح.',
        ]);
    }

    /**
     * Stream formula-safe UTF-8 BOM CSV export of orders.
     */
    public function export(Request $request): StreamedResponse|JsonResponse
    {
        $business = $this->resolveActiveBusiness();
        $this->authorizeActor('viewAny', [Order::class, $business], $request);

        $query = $this->buildFilteredQuery($request, $business);
        $filename = 'orders-'.$business->id.'-'.date('Y-m-d').'.csv';

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        $callback = function () use ($query): void {
            $file = fopen('php://output', 'w');
            fwrite($file, "\xEF\xBB\xBF");

            fputcsv($file, [
                'رقم الطلب',
                'اسم العميل',
                'رقم الهاتف',
                'المحافظة',
                'العنوان',
                'المنتجات',
                'الإجمالي',
                'العملة',
                'الحالة',
                'المنصة',
                'ملاحظات',
                'تاريخ الإنشاء',
            ]);

            $query->orderBy('id')->chunk(200, function ($orders) use ($file): void {
                foreach ($orders as $order) {
                    $itemsText = $this->formatItemsForCsv($order->items);
                    fputcsv($file, [
                        $order->id,
                        $this->sanitizeCsvCell($order->customer_name),
                        $this->sanitizeCsvCell($order->customer_phone),
                        $this->sanitizeCsvCell($order->governorate),
                        $this->sanitizeCsvCell($order->address),
                        $this->sanitizeCsvCell($itemsText),
                        $this->sanitizeCsvCell($order->total_amount),
                        $this->sanitizeCsvCell($order->currency),
                        $this->sanitizeCsvCell($order->status),
                        $this->sanitizeCsvCell($order->source_platform),
                        $this->sanitizeCsvCell($order->notes),
                        $this->sanitizeCsvCell($order->created_at?->format('Y-m-d H:i') ?? ''),
                    ]);
                }
            });

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    protected function resolveActiveBusiness(): Business
    {
        $currentBusinessId = app(TenantContext::class)->id();
        if (! $currentBusinessId) {
            abort(404, 'لا يوجد متجر نشط حالياً.');
        }

        return Business::findOrFail($currentBusinessId);
    }

    protected function buildFilteredQuery(Request $request, Business $business)
    {
        $query = Order::where('business_id', $business->id);

        $search = trim((string) $request->query('search', ''));
        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('customer_name', 'like', "%{$search}%")
                    ->orWhere('customer_phone', 'like', "%{$search}%");
            });
        }

        $status = (string) $request->query('status', '');
        if ($status !== '' && $status !== 'all' && in_array($status, Order::STATUSES, true)) {
            $query->where('status', $status);
        }

        $platform = (string) $request->query('platform', '');
        $validPlatforms = ['whatsapp', 'facebook', 'instagram', 'telegram', 'tiktok'];
        if ($platform !== '' && $platform !== 'all' && in_array($platform, $validPlatforms, true)) {
            $query->where('source_platform', $platform);
        }

        $dateFrom = $request->query('date_from');
        if (! empty($dateFrom)) {
            $query->whereDate('created_at', '>=', (string) $dateFrom);
        }

        $dateTo = $request->query('date_to');
        if (! empty($dateTo)) {
            $query->whereDate('created_at', '<=', (string) $dateTo);
        }

        return $query;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    protected function normalizeItems(array $items): array
    {
        return array_values(array_map(function (array $item): array {
            return [
                'name' => trim((string) $item['name']),
                'quantity' => max(1, (int) ($item['quantity'] ?? 1)),
                'price' => round(max(0.0, (float) ($item['price'] ?? 0)), 2),
            ];
        }, $items));
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    protected function calculateItemsTotal(array $items): float
    {
        $total = 0.0;
        foreach ($items as $item) {
            $total += ((int) ($item['quantity'] ?? 1)) * ((float) ($item['price'] ?? 0));
        }

        return round($total, 2);
    }

    protected function formatItemsForCsv(mixed $items): string
    {
        if (! is_array($items)) {
            return '';
        }

        $parts = [];
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $name = (string) ($item['name'] ?? '');
            $qty = (int) ($item['quantity'] ?? 1);
            $price = (float) ($item['price'] ?? 0);
            $parts[] = "{$name} × {$qty} ({$price})";
        }

        return implode(' | ', $parts);
    }

    protected function sanitizeCsvCell(mixed $value): string
    {
        $text = (string) ($value ?? '');
        if ($text !== '' && in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$text;
        }

        return $text;
    }

    protected function broadcastConversationIfLinked(Order $order): void
    {
        if (! $order->conversation_id) {
            return;
        }

        $conversation = Conversation::withoutGlobalScopes()->find($order->conversation_id);
        if (! $conversation) {
            return;
        }

        try {
            broadcast(new ConversationUpdated($conversation));
        } catch (\Throwable $e) {
            Log::warning("Broadcast failed after order update: {$e->getMessage()}");
        }
    }
}
