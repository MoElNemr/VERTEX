<?php

namespace App\Jobs;

use App\Services\PushNotificationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendPushNotificationJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 45;

    /**
     * @param  array<int, array{type: class-string, id: int}>  $recipients
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public array $recipients,
        public string $type,
        public string $title,
        public string $body,
        public array $data = [],
        public ?int $businessId = null,
        public ?string $androidChannelId = null,
        public bool $persistInApp = false
    ) {
        $this->onQueue('default');
    }

    public function handle(PushNotificationService $pushService): void
    {
        if ($this->persistInApp) {
            $pushService->persistNotificationsForDescriptors(
                $this->recipients,
                $this->type,
                $this->title,
                $this->body,
                $this->data,
                $this->businessId
            );
        }

        $pushService->deliverFcmToDescriptors(
            $this->recipients,
            $this->type,
            $this->title,
            $this->body,
            $this->data,
            $this->androidChannelId
        );
    }
}
