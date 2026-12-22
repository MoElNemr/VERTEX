<?php

namespace App\Jobs;

use App\Models\Business;
use App\Models\Order;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SendOrderWebhookJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 15;

    /**
     * Create a new job instance.
     */
    public function __construct(
        public int $orderId,
    ) {}

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $order = Order::withoutGlobalScopes()->find($this->orderId);
        if (! $order) {
            return;
        }

        $business = Business::find($order->business_id);
        $webhookUrl = trim((string) ($business?->order_webhook_url ?? ''));

        if ($webhookUrl === '' || ! $this->isValidWebhookUrl($webhookUrl)) {
            return;
        }

        $payload = [
            'event' => 'order.confirmed',
            'order' => [
                'id' => $order->id,
                'business_id' => $order->business_id,
                'conversation_id' => $order->conversation_id,
                'contact_id' => $order->contact_id,
                'customer_name' => $order->customer_name,
                'customer_phone' => $order->customer_phone,
                'governorate' => $order->governorate,
                'address' => $order->address,
                'items' => $order->items,
                'total_amount' => (float) $order->total_amount,
                'currency' => $order->currency,
                'status' => $order->status,
                'notes' => $order->notes,
                'source_platform' => $order->source_platform,
                'created_at' => $order->created_at?->toIso8601String(),
                'updated_at' => $order->updated_at?->toIso8601String(),
            ],
        ];

        try {
            $response = Http::timeout(10)
                ->withOptions(['allow_redirects' => false])
                ->asJson()
                ->post($webhookUrl, $payload);

            if (! $response->successful()) {
                Log::warning('Order webhook returned non-success status.', [
                    'order_id' => $order->id,
                    'status' => $response->status(),
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('Order webhook delivery failed.', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    protected function isValidWebhookUrl(string $url): bool
    {
        if (! filter_var($url, FILTER_VALIDATE_URL)) {
            return false;
        }

        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));

        return in_array($scheme, ['http', 'https'], true) && ! empty($parts['host']);
    }
}
