<?php

namespace App\Services\Channels;

use App\Events\MessageSent;
use App\Models\Business;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\WhatsappAccount;
use App\Services\Channels\Concerns\HandlesAiAutoReply;
use App\Services\ConversationRoutingService;
use App\Services\MediaStorageService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;

class WhatsAppChannelService implements ChannelServiceInterface
{
    use HandlesAiAutoReply;

    protected string $serviceUrl;

    public function __construct()
    {
        $this->serviceUrl = rtrim((string) config('services.whatsapp.service_url', 'http://127.0.0.1:3000'), '/');
    }

    /**
     * Helper to build HTTP client with API key credentials for wa-server.
     */
    protected function httpWithAuth(int $timeout = 8): PendingRequest
    {
        $request = Http::timeout($timeout);
        $apiKey = config('services.whatsapp.api_key');

        if (! empty($apiKey)) {
            $request = $request->withHeaders([
                'x-api-key' => $apiKey,
                'Authorization' => 'Bearer '.$apiKey,
            ]);
        }

        return $request;
    }

    /**
     * Send an outbound message (text and/or media) to WhatsApp via Baileys microservice.
     */
    public function sendMessage(Conversation $conversation, Message $message): array
    {
        $account = WhatsappAccount::withoutGlobalScopes()
            ->where('business_id', $conversation->business_id)
            ->first();

        if (! $account || $account->status !== 'connected') {
            Log::warning("WhatsApp account not connected for business {$conversation->business_id}");

            return $this->markMessageFailed($message, 'حساب واتساب غير متصل لهذا المتجر.');
        }

        $recipient = $conversation->contact?->platform_sender_id ?: $conversation->contact?->phone;

        if (! $recipient) {
            return $this->markMessageFailed($message, 'رقم أو معرف العميل غير متوفر على واتساب.');
        }

        $targetTo = str_contains($recipient, '@') ? trim($recipient) : preg_replace('/[^0-9]/', '', $recipient);
        $isMockMode = config('services.channel_mock_mode') === true && app()->environment('local', 'testing');

        $message->loadMissing('attachments');
        $attachment = $message->attachments->first();

        $payload = [
            'to' => $targetTo,
            'text' => (string) $message->body,
        ];

        if ($attachment && ! $attachment->is_expired && ! empty($attachment->file_path)) {
            $mediaUrl = null;
            if (str_starts_with($attachment->file_path, 'http://') || str_starts_with($attachment->file_path, 'https://')) {
                $mediaUrl = $attachment->file_path;
            } elseif (Route::has('media.signed')) {
                $mediaUrl = URL::temporarySignedRoute('media.signed', now()->addMinutes(15), [
                    'attachment' => $attachment->id,
                ]);
            }

            if ($mediaUrl !== null) {
                $payload['media_url'] = $mediaUrl;
                $payload['media_type'] = $attachment->file_type ?: $message->type;
                $payload['caption'] = (string) $message->body;
                $payload['filename'] = $attachment->file_name;
            }
        }

        try {
            $response = $this->httpWithAuth(10)->post("{$this->serviceUrl}/api/sessions/{$account->session_id}/messages", $payload);

            if ($response->successful()) {
                $data = $response->json();
                $waMsgId = $data['message_id'] ?? 'WA_'.uniqid();

                $message->update([
                    'platform_message_id' => (string) $waMsgId,
                    'status' => 'delivered',
                    'metadata' => array_merge($message->metadata ?? [], ['whatsapp_response' => $data]),
                ]);

                return [
                    'status' => 'delivered',
                    'platform_message_id' => $waMsgId,
                ];
            }

            $errorDetail = (string) ($response->json('error') ?: 'WhatsApp microservice rejected outbound message.');
            Log::error('WhatsApp microservice dispatch error', [
                'status' => $response->status(),
                'response' => $response->json(),
            ]);

            if ($isMockMode) {
                return $this->markMessageSimulated($message);
            }

            return $this->markMessageFailed($message, $errorDetail);
        } catch (\Throwable $e) {
            Log::warning("Baileys microservice unreachable ({$e->getMessage()})");

            if ($isMockMode) {
                return $this->markMessageSimulated($message);
            }

            return $this->markMessageFailed($message, 'تعذر الاتصال بخادم واتساب أو الجلسة مفصولة.');
        }
    }

    /**
     * Handle incoming webhook requests from Baileys microservice.
     */
    public function handleWebhook(Business $business, Request $request): array
    {
        $event = $request->input('event');
        $data = $request->input('data', []);

        if ($event === 'connection.update') {
            return $this->handleConnectionUpdate($business, $data);
        }

        if ($event === 'messages.upsert') {
            return $this->handleIncomingMessage($business, $data);
        }

        return [
            'status' => 'ignored',
            'message' => 'Unhandled WhatsApp event: '.$event,
        ];
    }

    /**
     * Handle Baileys connection status updates and QR code generation.
     */
    protected function handleConnectionUpdate(Business $business, array $data): array
    {
        $status = $data['status'] ?? 'disconnected';
        if ($status === 'qr') {
            $status = 'connecting';
        }
        $qrCode = $data['qr_code'] ?? null;
        $phoneNumber = $data['phone_number'] ?? null;

        $account = WhatsappAccount::withoutGlobalScopes()->updateOrCreate([
            'business_id' => $business->id,
        ], [
            'session_id' => $data['session_id'] ?? ('session_'.$business->id),
            'status' => $status,
            'qr_code' => $qrCode,
            'phone_number' => $phoneNumber,
            'last_connected_at' => ($status === 'connected') ? now() : null,
        ]);

        return [
            'status' => 'success',
            'account_status' => $account->status,
        ];
    }

    /**
     * Handle incoming/outgoing WhatsApp messages received via Baileys.
     * Supports multi-store synchronization for merchants sharing the same phone number.
     */
    protected function handleIncomingMessage(Business $business, array $data): array
    {
        $fromJid = $data['from'] ?? null;
        $rawText = $data['text'] ?? '';
        $messageId = (string) ($data['message_id'] ?? ('WA_'.uniqid()));
        $pushName = $data['push_name'] ?? null;
        $isFromMe = ! empty($data['is_from_me']);
        $accountPhoneNumber = $data['account_phone_number'] ?? $business->whatsappAccount?->phone_number;

        if (! $fromJid) {
            return ['status' => 'ignored', 'error' => 'No sender JID.'];
        }

        $mediaPayload = is_array($data['media'] ?? null) ? $data['media'] : null;
        $rawType = strtolower((string) ($mediaPayload['type'] ?? $data['type'] ?? $data['message_type'] ?? $data['messageType'] ?? ''));
        $mediaUrl = $data['media_url'] ?? $data['mediaUrl'] ?? $data['url'] ?? null;
        $mediaRef = $mediaPayload['media_ref'] ?? $data['media_ref'] ?? null;
        $hasMedia = $mediaPayload !== null || ! empty($mediaRef) || ! empty($mediaUrl) || in_array($rawType, ['image', 'audio', 'voice', 'ptt', 'video', 'document'], true);
        $msgType = 'text';

        if ($hasMedia) {
            if (str_contains($rawType, 'image')) {
                $msgType = 'image';
            } elseif (str_contains($rawType, 'audio') || str_contains($rawType, 'voice') || str_contains($rawType, 'ptt')) {
                $msgType = 'audio';
            } elseif (str_contains($rawType, 'video')) {
                $msgType = 'video';
            } else {
                $msgType = 'document';
            }
        }

        $text = ! empty($rawText) ? $rawText : match ($msgType) {
            'image' => '[صورة]',
            'audio' => '[تسجيل صوتي]',
            'video' => '[مقطع فيديو]',
            'document' => '[مستند]',
            default => '[رسالة وسائط]',
        };

        $phone = explode('@', $fromJid)[0];
        $name = $pushName ?: ('عميل واتساب +'.$phone);

        // Find businesses owned by the same user sharing this WhatsApp phone number (prevent tenant cross-leak)
        $businessIds = [$business->id];
        if (! empty($accountPhoneNumber)) {
            $cleanAccountPhone = preg_replace('/[^0-9]/', '', (string) $accountPhoneNumber);
            $sharedBusinessIds = WhatsappAccount::withoutGlobalScopes()
                ->where('status', 'connected')
                ->whereHas('business', function ($bQ) use ($business): void {
                    $bQ->where('user_id', $business->user_id);
                })
                ->where(function ($q) use ($accountPhoneNumber, $cleanAccountPhone): void {
                    $q->where('phone_number', $accountPhoneNumber)
                        ->orWhereRaw("REPLACE(REPLACE(phone_number, '+', ''), ' ', '') = ?", [$cleanAccountPhone]);
                })
                ->pluck('business_id')
                ->toArray();

            $businessIds = array_values(array_unique(array_merge($businessIds, $sharedBusinessIds)));
        }

        $primaryConversationId = null;
        $primaryMessageId = null;
        $mediaStorage = app(MediaStorageService::class);
        $routingService = app(ConversationRoutingService::class);

        foreach ($businessIds as $bizId) {
            $biz = ($bizId === $business->id) ? $business : Business::find($bizId);
            if (! $biz) {
                continue;
            }

            $contact = Contact::withoutGlobalScopes()->where('business_id', $biz->id)
                ->where('platform', 'whatsapp')
                ->where(function ($q) use ($fromJid, $phone): void {
                    $q->where('platform_sender_id', $fromJid)
                        ->orWhere('platform_sender_id', $phone)
                        ->orWhere('phone', $phone);
                })
                ->first();

            if ($contact) {
                if ($contact->trashed()) {
                    $contact->restore();
                }

                $contact->update([
                    'platform_sender_id' => $fromJid,
                    'name' => $name,
                    'phone' => $phone,
                ]);
            } else {
                $contact = Contact::withoutGlobalScopes()->create([
                    'business_id' => $biz->id,
                    'platform' => 'whatsapp',
                    'platform_sender_id' => $fromJid,
                    'name' => $name,
                    'phone' => $phone,
                ]);
            }

            $conversation = Conversation::withoutGlobalScopes()->firstOrCreate([
                'business_id' => $biz->id,
                'contact_id' => $contact->id,
                'platform' => 'whatsapp',
            ], [
                'status' => 'open',
                'unread_count' => 0,
                'last_message_at' => now(),
            ]);

            if ($conversation->trashed()) {
                $conversation->restore();
            }

            $normalizedMessageId = $messageId !== '' ? $messageId : null;
            $existingMessage = $normalizedMessageId !== null
                ? Message::where('conversation_id', $conversation->id)
                    ->where('platform_message_id', $normalizedMessageId)
                    ->first()
                : null;

            if (! $existingMessage) {
                $senderType = $isFromMe ? 'agent' : 'contact';

                $storedMedia = null;
                if (! empty($mediaRef)) {
                    $storedMedia = $mediaStorage->resolveStagedMedia((string) $mediaRef, $biz->id, $business->id);
                } elseif ($mediaPayload !== null && ! empty($mediaPayload['base64'])) {
                    $storedMedia = $mediaStorage->storeFromBase64(
                        (string) $mediaPayload['base64'],
                        (string) ($mediaPayload['mimetype'] ?? 'application/octet-stream'),
                        $biz->id,
                        $mediaPayload['filename'] ?? null
                    );
                } elseif (! empty($mediaUrl)) {
                    $fallbackExt = match ($msgType) {
                        'image' => 'jpg',
                        'audio' => 'ogg',
                        'video' => 'mp4',
                        default => 'pdf',
                    };
                    $storedMedia = $mediaStorage->storeFromUrl((string) $mediaUrl, $biz->id, [], $fallbackExt);
                }

                if ($storedMedia !== null) {
                    $msgType = $storedMedia['file_type'];
                }

                $isDuplicateRace = false;

                try {
                    $message = Message::create([
                        'conversation_id' => $conversation->id,
                        'sender_type' => $senderType,
                        'platform_message_id' => $normalizedMessageId,
                        'type' => $msgType,
                        'body' => $text,
                        'status' => 'delivered',
                        'metadata' => [
                            'raw_payload' => $this->stripBinaryFromPayload($data),
                            'is_from_me' => $isFromMe,
                        ],
                    ]);
                } catch (UniqueConstraintViolationException $e) {
                    if ($normalizedMessageId === null) {
                        throw $e;
                    }

                    $existingMessage = Message::where('conversation_id', $conversation->id)
                        ->where('platform_message_id', $normalizedMessageId)
                        ->firstOrFail();

                    $isDuplicateRace = true;
                }

                if ($isDuplicateRace) {
                    if ($bizId === $business->id) {
                        $primaryConversationId = $conversation->id;
                        $primaryMessageId = $existingMessage->id;
                    }

                    continue;
                }

                if ($storedMedia !== null) {
                    $message->attachments()->create([
                        'disk' => $storedMedia['disk'],
                        'file_path' => $storedMedia['file_path'],
                        'file_type' => $storedMedia['file_type'],
                        'file_size' => $storedMedia['file_size'],
                        'file_name' => $storedMedia['file_name'],
                        'expires_at' => $storedMedia['expires_at'],
                        'is_expired' => false,
                    ]);
                }

                if (! $isFromMe) {
                    $conversation->increment('unread_count');
                }
                $conversation->update([
                    'last_message_at' => now(),
                ]);

                if (! $isFromMe) {
                    $routingService->assignRoundRobin($conversation);
                    $conversation->refresh();
                }

                if ($bizId === $business->id) {
                    $primaryConversationId = $conversation->id;
                    $primaryMessageId = $message->id;
                }

                try {
                    broadcast(new MessageSent($conversation, $message));
                } catch (\Throwable $e) {
                    Log::warning('Broadcast failed for WhatsApp message: '.$e->getMessage());
                }

                if (! $isFromMe) {
                    $this->handleAiAutoReply($conversation, $text, $message);
                }
            } else {
                if ($bizId === $business->id) {
                    $primaryConversationId = $conversation->id;
                    $primaryMessageId = $existingMessage->id;
                }
            }
        }

        return [
            'status' => 'success',
            'conversation_id' => $primaryConversationId,
            'message_id' => $primaryMessageId,
            'synced_businesses' => $businessIds,
        ];
    }

    /**
     * Request QR Code generation for a business.
     */
    public function requestQrCode(Business $business): array
    {
        $sessionId = 'session_'.$business->id;

        try {
            $response = $this->httpWithAuth(8)->post("{$this->serviceUrl}/api/sessions/start", [
                'business_id' => $business->id,
                'session_id' => $sessionId,
                'webhook_url' => route('webhooks.whatsapp', $business->id),
            ]);

            if ($response->successful()) {
                $data = $response->json();
                $qrCode = $data['qr_image'] ?? $data['qr_code'] ?? null;
                $dbStatus = match ($data['status'] ?? '') {
                    'connected' => 'connected',
                    'disconnected' => 'disconnected',
                    default => 'connecting',
                };

                WhatsappAccount::withoutGlobalScopes()->updateOrCreate([
                    'business_id' => $business->id,
                ], [
                    'session_id' => $sessionId,
                    'status' => $dbStatus,
                    'qr_code' => $qrCode,
                ]);

                return $data;
            }
        } catch (\Throwable $e) {
            Log::info('Baileys microservice offline for QR generation: '.$e->getMessage());
        }

        $mockQr = 'https://wa.me/settings/linked_devices?auth=vertex_'.$business->id.'_'.time();

        WhatsappAccount::withoutGlobalScopes()->updateOrCreate([
            'business_id' => $business->id,
        ], [
            'session_id' => $sessionId,
            'status' => 'connecting',
            'qr_code' => $mockQr,
        ]);

        return [
            'status' => 'qr_ready',
            'qr_code' => $mockQr,
            'qr_image' => null,
            'simulated' => true,
        ];
    }

    /**
     * Request 8-digit Pairing Code for WhatsApp phone number connection.
     */
    public function requestPairingCode(Business $business, string $phoneNumber): array
    {
        $sessionId = 'session_'.$business->id;
        $cleanPhone = preg_replace('/[^0-9]/', '', $phoneNumber);

        try {
            $response = $this->httpWithAuth(10)->post("{$this->serviceUrl}/api/sessions/pairing-code", [
                'business_id' => $business->id,
                'session_id' => $sessionId,
                'phone_number' => $cleanPhone,
                'webhook_url' => route('webhooks.whatsapp', $business->id),
            ]);

            if ($response->successful()) {
                return $response->json();
            }

            return [
                'status' => 'failed',
                'message' => $response->json('error') ?? 'فشل الحصول على كود الربط من خادم واتساب.',
            ];
        } catch (\Throwable $e) {
            Log::warning('Pairing code request error: '.$e->getMessage());

            return [
                'status' => 'failed',
                'message' => 'تعذر الاتصال بخادم واتساب: '.$e->getMessage(),
            ];
        }
    }

    /**
     * Terminate and remove WhatsApp session from microservice.
     */
    public function disconnect(Business $business): bool
    {
        $account = $business->whatsappAccount;
        if ($account) {
            $sessionId = $account->session_id ?: ('session_'.$business->id);
            try {
                $this->httpWithAuth(5)->delete("{$this->serviceUrl}/api/sessions/{$sessionId}");
            } catch (\Throwable $e) {
                Log::warning("Failed to notify WhatsApp microservice of disconnect: {$e->getMessage()}");
            }
            $account->delete();

            return true;
        }

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    protected function markMessageFailed(Message $message, string $error): array
    {
        $message->update([
            'status' => 'failed',
            'metadata' => array_merge($message->metadata ?? [], ['error' => $error]),
        ]);

        return [
            'status' => 'failed',
            'error' => $error,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function markMessageSimulated(Message $message): array
    {
        $mockMsgId = 'BAE5_'.strtoupper(bin2hex(random_bytes(6)));
        $message->update([
            'platform_message_id' => $mockMsgId,
            'status' => 'delivered',
            'metadata' => array_merge($message->metadata ?? [], ['simulation_mode' => true]),
        ]);

        return [
            'status' => 'delivered',
            'platform_message_id' => $mockMsgId,
            'simulated' => true,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function stripBinaryFromPayload(array $data): array
    {
        if (isset($data['media']['base64'])) {
            $data['media']['base64'] = '[stored]';
        }

        return $data;
    }
}
