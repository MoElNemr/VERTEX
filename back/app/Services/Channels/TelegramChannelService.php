<?php

namespace App\Services\Channels;

use App\Events\MessageSent;
use App\Models\Business;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageAttachment;
use App\Models\TelegramAccount;
use App\Services\Channels\Concerns\HandlesAiAutoReply;
use App\Services\ConversationRoutingService;
use App\Services\MediaStorageService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class TelegramChannelService implements ChannelServiceInterface
{
    use HandlesAiAutoReply;

    /**
     * Send an outbound text or media message to Telegram.
     */
    public function sendMessage(Conversation $conversation, Message $message): array
    {
        $account = TelegramAccount::withoutGlobalScopes()
            ->where('business_id', $conversation->business_id)
            ->first();

        if (! $account || ! $account->bot_token || $account->status !== 'connected') {
            Log::warning("Telegram account not connected for business {$conversation->business_id}");

            return $this->markMessageFailed($message, 'حساب تيليجرام غير متصل لهذا المتجر.');
        }

        $chatId = $conversation->contact?->platform_sender_id;

        if (! $chatId) {
            return $this->markMessageFailed($message, 'معرف محادثة تيليجرام غير متوفر للعميل.');
        }

        $message->loadMissing('attachments');
        $attachment = $message->attachments->first();

        try {
            if ($attachment && ! $attachment->is_expired && ! empty($attachment->file_path)) {
                $response = $this->sendAttachmentToTelegram($account->bot_token, (string) $chatId, $message, $attachment);
            } else {
                $response = Http::timeout(10)->post("https://api.telegram.org/bot{$account->bot_token}/sendMessage", [
                    'chat_id' => $chatId,
                    'text' => (string) $message->body,
                ]);
            }

            if ($response->successful()) {
                $data = $response->json();
                $telegramMsgId = $data['result']['message_id'] ?? null;

                $message->update([
                    'platform_message_id' => (string) $telegramMsgId,
                    'status' => 'delivered',
                    'metadata' => array_merge($message->metadata ?? [], ['telegram_response' => $data]),
                ]);

                return [
                    'status' => 'delivered',
                    'platform_message_id' => $telegramMsgId,
                ];
            }

            $errorDesc = (string) ($response->json('description') ?: 'Unknown Telegram API error');
            Log::error('Telegram outbound API error', [
                'business_id' => $conversation->business_id,
                'status' => $response->status(),
                'description' => $errorDesc,
            ]);

            return $this->markMessageFailed($message, $errorDesc);
        } catch (\Throwable $e) {
            Log::error('Telegram sendMessage exception: '.$e->getMessage());

            return $this->markMessageFailed($message, $e->getMessage());
        }
    }

    /**
     * Handle an incoming webhook update from Telegram.
     */
    public function handleWebhook(Business $business, Request $request): array
    {
        $data = $request->all();
        $telegramMessage = $data['message'] ?? $data['edited_message'] ?? null;

        if (! $telegramMessage) {
            return [
                'status' => 'ignored',
                'message' => 'No supported message payload found in update.',
            ];
        }

        $chat = $telegramMessage['chat'] ?? [];
        $from = $telegramMessage['from'] ?? [];
        $fromId = (string) ($from['id'] ?? $chat['id'] ?? null);

        if (! $fromId) {
            return [
                'status' => 'ignored',
                'error' => 'No sender ID in Telegram payload.',
            ];
        }

        $name = trim(($from['first_name'] ?? '').' '.($from['last_name'] ?? ''));
        if ($name === '') {
            $name = $from['username'] ?? 'عميل تيليجرام '.substr($fromId, -4);
        }

        $mediaStorage = app(MediaStorageService::class);
        $botToken = $business->telegramAccount?->bot_token;
        $msgType = 'text';
        $storedMedia = null;
        $fallbackName = null;

        if (! empty($telegramMessage['photo']) && is_array($telegramMessage['photo'])) {
            $msgType = 'image';
            $highestPhoto = end($telegramMessage['photo']);
            $fileId = $highestPhoto['file_id'] ?? null;
            if ($fileId && $botToken) {
                $storedMedia = $this->downloadTelegramMedia($mediaStorage, $botToken, (string) $fileId, $business->id, 'jpg');
            }
        } elseif (! empty($telegramMessage['voice']) || ! empty($telegramMessage['audio'])) {
            $msgType = 'audio';
            $voiceObj = $telegramMessage['voice'] ?? $telegramMessage['audio'];
            $fileId = $voiceObj['file_id'] ?? null;
            $ext = ! empty($telegramMessage['voice']) ? 'ogg' : 'mp3';
            if ($fileId && $botToken) {
                $storedMedia = $this->downloadTelegramMedia($mediaStorage, $botToken, (string) $fileId, $business->id, $ext);
            }
        } elseif (! empty($telegramMessage['video'])) {
            $msgType = 'video';
            $fileId = $telegramMessage['video']['file_id'] ?? null;
            if ($fileId && $botToken) {
                $storedMedia = $this->downloadTelegramMedia($mediaStorage, $botToken, (string) $fileId, $business->id, 'mp4');
            }
        } elseif (! empty($telegramMessage['document'])) {
            $msgType = 'document';
            $fileId = $telegramMessage['document']['file_id'] ?? null;
            $fallbackName = $telegramMessage['document']['file_name'] ?? null;
            $ext = $fallbackName ? pathinfo($fallbackName, PATHINFO_EXTENSION) : 'pdf';
            if ($fileId && $botToken) {
                $storedMedia = $this->downloadTelegramMedia($mediaStorage, $botToken, (string) $fileId, $business->id, $ext ?: 'pdf');
            }
        }

        $text = $telegramMessage['text'] ?? $telegramMessage['caption'] ?? match ($msgType) {
            'image' => '[صورة]',
            'audio' => '[تسجيل صوتي]',
            'video' => '[مقطع فيديو]',
            'document' => '[مستند]',
            default => '[مرفق بدون نص]',
        };
        $telegramMsgId = (string) ($telegramMessage['message_id'] ?? '');

        $contact = Contact::withoutGlobalScopes()->firstOrCreate([
            'business_id' => $business->id,
            'platform' => 'telegram',
            'platform_sender_id' => $fromId,
        ], [
            'name' => $name,
        ]);

        if ($contact->trashed()) {
            $contact->restore();
        }

        $conversation = Conversation::withoutGlobalScopes()->firstOrCreate([
            'business_id' => $business->id,
            'contact_id' => $contact->id,
            'platform' => 'telegram',
        ], [
            'status' => 'open',
            'unread_count' => 0,
            'last_message_at' => now(),
        ]);

        if ($conversation->trashed()) {
            $conversation->restore();
        }

        $normalizedMsgId = $telegramMsgId !== '' ? $telegramMsgId : null;
        if ($normalizedMsgId !== null) {
            $existingMessage = Message::where('conversation_id', $conversation->id)
                ->where('platform_message_id', $normalizedMsgId)
                ->first();
            if ($existingMessage) {
                return [
                    'status' => 'duplicate',
                    'message_id' => $existingMessage->id,
                ];
            }
        }

        // Never store Telegram download URLs containing bot_token in metadata or attachments
        try {
            $message = Message::create([
                'conversation_id' => $conversation->id,
                'sender_type' => 'contact',
                'platform_message_id' => $normalizedMsgId,
                'type' => $msgType,
                'body' => $text,
                'status' => 'delivered',
                'metadata' => [
                    'telegram_update_id' => $data['update_id'] ?? null,
                    'raw_payload' => $telegramMessage,
                ],
            ]);
        } catch (UniqueConstraintViolationException $e) {
            if ($normalizedMsgId === null) {
                throw $e;
            }

            $existingMessage = Message::where('conversation_id', $conversation->id)
                ->where('platform_message_id', $normalizedMsgId)
                ->firstOrFail();

            return [
                'status' => 'duplicate',
                'message_id' => $existingMessage->id,
            ];
        }

        if ($storedMedia !== null) {
            $message->attachments()->create([
                'disk' => $storedMedia['disk'],
                'file_path' => $storedMedia['file_path'],
                'file_type' => $storedMedia['file_type'],
                'file_size' => $storedMedia['file_size'],
                'file_name' => $fallbackName ?: $storedMedia['file_name'],
                'expires_at' => $storedMedia['expires_at'],
                'is_expired' => false,
            ]);
        }

        $conversation->increment('unread_count');
        $conversation->update([
            'status' => 'open',
            'last_message_at' => now(),
        ]);

        app(ConversationRoutingService::class)->assignRoundRobin($conversation);
        $conversation->refresh();

        $this->dispatchRealtimeEvent($message);
        $this->handleAiAutoReply($conversation, $text, $message);

        return [
            'status' => 'success',
            'conversation_id' => $conversation->id,
            'message_id' => $message->id,
        ];
    }

    /**
     * Verify Bot Token and get bot profile.
     */
    public function getMe(string $botToken): ?array
    {
        try {
            $response = Http::timeout(10)->get("https://api.telegram.org/bot{$botToken}/getMe");

            if ($response->successful() && $response->json('ok')) {
                return $response->json('result');
            }
        } catch (\Throwable $e) {
            Log::error('Telegram getMe error: '.$e->getMessage());
        }

        return null;
    }

    /**
     * Register Webhook URL with Telegram API.
     */
    public function setWebhook(string $botToken, string $webhookUrl, ?string $secretToken = null): bool
    {
        try {
            $params = ['url' => $webhookUrl];
            if ($secretToken) {
                $params['secret_token'] = $secretToken;
            }

            $response = Http::timeout(10)->post("https://api.telegram.org/bot{$botToken}/setWebhook", $params);

            return $response->successful() && $response->json('ok');
        } catch (\Throwable $e) {
            Log::error('Telegram setWebhook error: '.$e->getMessage());

            return false;
        }
    }

    /**
     * Download Telegram media server-side to private local storage without persisting bot_token URLs.
     *
     * @return array<string, mixed>|null
     */
    protected function downloadTelegramMedia(
        MediaStorageService $mediaStorage,
        string $botToken,
        string $fileId,
        int $businessId,
        string $fallbackExt
    ): ?array {
        try {
            $response = Http::timeout(8)->get("https://api.telegram.org/bot{$botToken}/getFile", [
                'file_id' => $fileId,
            ]);

            if ($response->successful() && $response->json('ok')) {
                $filePath = $response->json('result.file_path');
                if (! empty($filePath)) {
                    $tempUrl = "https://api.telegram.org/file/bot{$botToken}/{$filePath}";

                    return $mediaStorage->storeFromUrl($tempUrl, $businessId, [], $fallbackExt);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Telegram media resolution error: '.$e->getMessage());
        }

        return null;
    }

    protected function sendAttachmentToTelegram(
        string $botToken,
        string $chatId,
        Message $message,
        MessageAttachment $attachment
    ) {
        $type = strtolower((string) ($attachment->file_type ?: $message->type));
        $ext = strtolower(pathinfo((string) ($attachment->file_name ?: $attachment->file_path), PATHINFO_EXTENSION));

        [$endpoint, $field] = match ($type) {
            'image' => ['sendPhoto', 'photo'],
            'audio' => ($ext === 'ogg' || $ext === 'oga' || $ext === 'opus') ? ['sendVoice', 'voice'] : ['sendAudio', 'audio'],
            'video' => ['sendVideo', 'video'],
            default => ['sendDocument', 'document'],
        };

        $caption = trim((string) $message->body);
        $isPlaceholder = in_array($caption, ['[صورة]', '[تسجيل صوتي]', '[مقطع فيديو]', '[مستند]', '[مرفق]'], true);
        $payload = ['chat_id' => $chatId];
        if ($caption !== '' && ! $isPlaceholder) {
            $payload['caption'] = $caption;
        }

        $url = "https://api.telegram.org/bot{$botToken}/{$endpoint}";

        if (str_starts_with($attachment->file_path, 'http://') || str_starts_with($attachment->file_path, 'https://')) {
            return Http::timeout(15)->post($url, array_merge($payload, [
                $field => $attachment->file_path,
            ]));
        }

        $disk = $attachment->disk ?: 'local';
        $contents = Storage::disk($disk)->get($attachment->file_path);
        $filename = $attachment->file_name ?: basename($attachment->file_path);

        return Http::timeout(20)
            ->attach($field, $contents, $filename)
            ->post($url, $payload);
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
     * Gracefully dispatch realtime broadcast event.
     */
    protected function dispatchRealtimeEvent(Message $message): void
    {
        try {
            broadcast(new MessageSent($message->conversation, $message));
        } catch (\Throwable $e) {
            Log::warning('Broadcast failed in Telegram message: '.$e->getMessage());
        }
    }
}
