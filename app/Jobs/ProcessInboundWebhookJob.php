<?php

namespace App\Jobs;

use App\Models\Business;
use App\Services\Channels\ChannelManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Request;

class ProcessInboundWebhookJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 25;

    /**
     * Create a new job instance.
     *
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public string $platform,
        public ?int $businessId,
        public array $payload
    ) {
        $this->onQueue('webhooks-inbound');
    }

    /**
     * Execute the job.
     */
    public function handle(ChannelManager $channelManager): void
    {
        $business = $this->businessId ? Business::find($this->businessId) : null;
        $request = new Request($this->payload);

        match ($this->platform) {
            'telegram' => $business ? $channelManager->telegram()->handleWebhook($business, $request) : null,
            'whatsapp' => $business ? $channelManager->whatsapp()->handleWebhook($business, $request) : null,
            'meta' => $channelManager->meta()->handleWebhook($business, $request),
            'tiktok' => $channelManager->tiktok()->processWebhookPayload($business, $this->payload),
            default => null,
        };
    }
}
