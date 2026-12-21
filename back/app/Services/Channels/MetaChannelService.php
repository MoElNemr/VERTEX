<?php

namespace App\Services\Channels;

use App\Events\MessageSent;
use App\Models\Business;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\FacebookAccount;
use App\Models\InstagramAccount;
use App\Models\Message;
use App\Models\MessageAttachment;
use App\Models\SystemSetting;
use App\Services\AutoReplyService;
use App\Services\Channels\Concerns\HandlesAiAutoReply;
use App\Services\ConversationRoutingService;
use App\Services\MediaStorageService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;

class MetaChannelService implements ChannelServiceInterface
{
    use HandlesAiAutoReply;

    /**
     * Send an outbound message to Facebook Messenger or Instagram Direct.
     */
    public function sendMessage(Conversation $conversation, Message $message): array
    {
        if ($conversation->platform === 'facebook') {
            return $this->sendFacebookMessage($conversation, $message);
        }

        if ($conversation->platform === 'instagram') {
            return $this->sendInstagramMessage($conversation, $message);
        }

        return [
            'status' => 'failed',
            'error' => 'Unsupported platform for MetaChannelService: '.$conversation->platform,
        ];
    }

    /**
     * Send message to Facebook Messenger via Graph API.
     */
    protected function sendFacebookMessage(Conversation $conversation, Message $message): array
    {
        $account = FacebookAccount::withoutGlobalScopes()
            ->where('business_id', $conversation->business_id)
            ->first();

        if (! $account || ! $account->page_access_token || $account->status !== 'connected') {
            Log::warning("Facebook account not connected for business {$conversation->business_id}");

            return $this->markMessageFailed($message, 'Facebook page is not connected or missing access token.');
        }

        $recipientId = $conversation->contact?->platform_sender_id;

        if (! $recipientId) {
            return $this->markMessageFailed($message, 'No PSID found for contact.');
        }

        $payload = [
            'recipient' => ['id' => $recipientId],
            'message' => $this->buildOutboundMessagePayload($message),
            'messaging_type' => 'RESPONSE',
        ];

        $result = $this->dispatchGraphMessage(
            $message,
            'https://graph.facebook.com/v21.0/me/messages',
            $account->page_access_token,
            $payload,
            $conversation->business_id,
            'Facebook'
        );

        if (($result['status'] ?? '') === 'delivered' && isset($payload['message']['attachment']) && $this->hasMeaningfulCaption($message->body)) {
            Http::withToken($account->page_access_token)->timeout(10)->post('https://graph.facebook.com/v21.0/me/messages', [
                'recipient' => ['id' => $recipientId],
                'message' => ['text' => (string) $message->body],
                'messaging_type' => 'RESPONSE',
            ]);
        }

        return $result;
    }

    /**
     * Send message to Instagram Direct via Graph API.
     */
    protected function sendInstagramMessage(Conversation $conversation, Message $message): array
    {
        $account = InstagramAccount::withoutGlobalScopes()
            ->where('business_id', $conversation->business_id)
            ->first();

        if (! $account || ! $account->access_token || $account->status !== 'connected') {
            Log::warning("Instagram account not connected for business {$conversation->business_id}");

            return $this->markMessageFailed($message, 'Instagram account is not connected or missing access token.');
        }

        $recipientId = $conversation->contact?->platform_sender_id;

        if (! $recipientId) {
            return $this->markMessageFailed($message, 'No IGSID found for contact.');
        }

        $pageId = $account->linked_facebook_page_id ?: 'me';

        $payload = [
            'recipient' => ['id' => $recipientId],
            'message' => $this->buildOutboundMessagePayload($message),
        ];

        $result = $this->dispatchGraphMessage(
            $message,
            "https://graph.facebook.com/v21.0/{$pageId}/messages",
            $account->access_token,
            $payload,
            $conversation->business_id,
            'Instagram'
        );

        if (($result['status'] ?? '') === 'delivered' && isset($payload['message']['attachment']) && $this->hasMeaningfulCaption($message->body)) {
            Http::withToken($account->access_token)->timeout(10)->post("https://graph.facebook.com/v21.0/{$pageId}/messages", [
                'recipient' => ['id' => $recipientId],
                'message' => ['text' => (string) $message->body],
            ]);
        }

        return $result;
    }

    protected function hasMeaningfulCaption(?string $body): bool
    {
        $trimmed = trim((string) $body);
        if ($trimmed === '') {
            return false;
        }

        return ! in_array($trimmed, ['[صورة]', '[تسجيل صوتي]', '[مقطع فيديو]', '[مستند]', '[مرفق]', '[مرفق وسائط]'], true);
    }

    /**
     * Build the Meta Graph API message payload (text or media attachment).
     *
     * @return array<string, mixed>
     */
    protected function buildOutboundMessagePayload(Message $message): array
    {
        $message->loadMissing('attachments');
        $attachment = $message->attachments->first();
        $mediaUrl = $this->resolveOutboundAttachmentUrl($attachment, $message);

        if ($mediaUrl !== null) {
            $rawType = strtolower((string) ($attachment?->file_type ?: $message->type));
            $metaType = match ($rawType) {
                'image' => 'image',
                'audio' => 'audio',
                'video' => 'video',
                default => 'file',
            };

            return [
                'attachment' => [
                    'type' => $metaType,
                    'payload' => [
                        'url' => $mediaUrl,
                        'is_reusable' => true,
                    ],
                ],
            ];
        }

        return ['text' => (string) $message->body];
    }

    /**
     * Resolve a public or temporary signed URL for an outbound attachment.
     */
    protected function resolveOutboundAttachmentUrl(?MessageAttachment $attachment, Message $message): ?string
    {
        if ($attachment && ! $attachment->is_expired && ! empty($attachment->file_path)) {
            if (str_starts_with($attachment->file_path, 'http://') || str_starts_with($attachment->file_path, 'https://')) {
                return $attachment->file_path;
            }

            if (Route::has('media.signed')) {
                return URL::temporarySignedRoute('media.signed', now()->addMinutes(15), [
                    'attachment' => $attachment->id,
                ]);
            }
        }

        $fallbackUrl = $message->metadata['media_url'] ?? null;
        if (is_string($fallbackUrl) && (str_starts_with($fallbackUrl, 'http://') || str_starts_with($fallbackUrl, 'https://'))) {
            return $fallbackUrl;
        }

        return null;
    }

    /**
     * Execute the Graph API outbound send request and update message state uniformly.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    protected function dispatchGraphMessage(
        Message $message,
        string $url,
        string $token,
        array $payload,
        int $businessId,
        string $platformLabel
    ): array {
        try {
            $response = Http::withToken($token)->timeout(10)->post($url, $payload);

            if ($response->successful()) {
                $data = $response->json();
                $metaMsgId = $data['message_id'] ?? null;

                $message->update([
                    'platform_message_id' => (string) $metaMsgId,
                    'status' => 'delivered',
                    'metadata' => array_merge($message->metadata ?? [], ['meta_response' => $data]),
                ]);

                return [
                    'status' => 'delivered',
                    'platform_message_id' => $metaMsgId,
                ];
            }

            $errCode = $response->json('error.code');
            $errSubcode = $response->json('error.error_subcode');
            $errMsg = (string) $response->json('error.message', '');

            if ($errCode === 10 || $errSubcode === 2018278 || str_contains(strtolower($errMsg), 'window')) {
                return $this->markMessageFailed(
                    $message,
                    'انتهت نافذة الـ 24 ساعة المسموحة من ميتا للرد على هذا العميل.',
                    $response->json('error')
                );
            }

            Log::error("{$platformLabel} outbound API error", [
                'business_id' => $businessId,
                'status' => $response->status(),
                'response' => $response->json(),
            ]);

            return $this->markMessageFailed(
                $message,
                $errMsg !== '' ? $errMsg : "{$platformLabel} Graph API error",
                $response->json('error')
            );
        } catch (\Throwable $e) {
            Log::error("{$platformLabel} sendMessage exception: ".$e->getMessage(), [
                'business_id' => $businessId,
            ]);

            return $this->markMessageFailed($message, $e->getMessage());
        }
    }

    /**
     * Persist failed delivery state and error details on the message record.
     *
     * @param  array<string, mixed>|null  $metaError
     * @return array<string, mixed>
     */
    protected function markMessageFailed(Message $message, string $error, ?array $metaError = null): array
    {
        $metadata = array_merge($message->metadata ?? [], ['error' => $error]);
        if ($metaError !== null) {
            $metadata['meta_error'] = $metaError;
        }

        $message->update([
            'status' => 'failed',
            'metadata' => $metadata,
        ]);

        return [
            'status' => 'failed',
            'error' => $error,
        ];
    }

    /**
     * Verify Meta Webhook Challenge.
     */
    public function verifyWebhook(?Business $business, Request $request): ?string
    {
        $mode = $request->query('hub_mode');
        $token = $request->query('hub_verify_token');
        $challenge = $request->query('hub_challenge');

        $globalVerifyToken = SystemSetting::get('meta_webhook_verify_token')
            ?: config('services.meta.verify_token')
            ?: config('services.meta.webhook_verify_token');

        if (empty($globalVerifyToken)) {
            Log::warning('Meta webhook verify token is not configured in SystemSetting or services.meta.verify_token.');
        }

        $expectedTokens = array_filter([
            $globalVerifyToken,
            $business ? 'vertex_meta_token_'.$business->id : null,
        ]);

        if (! empty($expectedTokens) && $mode === 'subscribe' && in_array($token, $expectedTokens, true)) {
            Log::info('Meta webhook verified successfully'.($business ? " for business {$business->id}" : ' globally'));

            return (string) $challenge;
        }

        Log::warning('Meta webhook verification failed'.($business ? " for business {$business->id}" : ' globally'), [
            'mode' => $mode,
            'has_token' => ! empty($token),
        ]);

        return null;
    }

    /**
     * Handle incoming Meta Webhook payload for Facebook and Instagram (DMs & Comments).
     */
    public function handleIncomingWebhook(Request $request, ?Business $business = null): array
    {
        return $this->handleWebhook($business, $request);
    }

    public function handleWebhook(?Business $business, Request $request): array
    {
        $object = $request->input('object');
        $entries = $request->input('entry', []);

        if (! in_array($object, ['page', 'instagram'])) {
            return [
                'status' => 'ignored',
                'message' => 'Unsupported Meta object: '.$object,
            ];
        }

        $processedMessages = [];
        $processedComments = [];

        foreach ($entries as $entry) {
            $entryId = (string) ($entry['id'] ?? '');
            $targetBusiness = null;

            if ($object === 'page' && ! empty($entryId)) {
                $fbAcc = FacebookAccount::withoutGlobalScopes()->where('page_id', $entryId)->first();
                $targetBusiness = $fbAcc?->business;
            } elseif ($object === 'instagram' && ! empty($entryId)) {
                $igAcc = InstagramAccount::withoutGlobalScopes()->where('instagram_business_id', $entryId)->first();
                $targetBusiness = $igAcc?->business;
            }

            if (! $targetBusiness) {
                $targetBusiness = $business;
            }

            if (! $targetBusiness) {
                Log::warning("No business found for Meta webhook entry ID: {$entryId}");

                continue;
            }

            // 1. Direct Messaging Events (Messenger / IG Direct)
            $messagingEvents = $entry['messaging'] ?? [];
            foreach ($messagingEvents as $event) {
                if (! empty($event['message']['is_echo'])) {
                    continue;
                }

                $senderId = (string) ($event['sender']['id'] ?? null);
                $messageData = $event['message'] ?? null;

                if (! $senderId || ! $messageData) {
                    continue;
                }

                $text = $messageData['text'] ?? '';
                $mid = (string) ($messageData['mid'] ?? '');
                $platform = ($object === 'instagram') ? 'instagram' : 'facebook';

                // Detect and download media attachments into private 3-day storage
                $msgType = 'text';
                $mediaUrl = null;
                $attachments = $messageData['attachments'] ?? [];
                if (! empty($attachments) && is_array($attachments)) {
                    $firstAttachment = $attachments[0] ?? [];
                    $rawType = strtolower($firstAttachment['type'] ?? '');
                    $payloadUrl = $firstAttachment['payload']['url'] ?? null;
                    if ($payloadUrl) {
                        $mediaUrl = $payloadUrl;
                        if (in_array($rawType, ['image', 'video'], true)) {
                            $msgType = $rawType;
                        } elseif (in_array($rawType, ['audio', 'voice'], true)) {
                            $msgType = 'audio';
                        } else {
                            $msgType = 'document';
                        }
                    }
                }

                $storedMedia = null;
                if ($mediaUrl) {
                    $fallbackExt = match ($msgType) {
                        'image' => 'jpg',
                        'audio' => 'm4a',
                        'video' => 'mp4',
                        default => 'pdf',
                    };
                    $storedMedia = app(MediaStorageService::class)->storeFromUrl((string) $mediaUrl, $targetBusiness->id, [], $fallbackExt);
                    if ($storedMedia !== null) {
                        $msgType = $storedMedia['file_type'];
                    }
                }

                if (empty($text)) {
                    $text = match ($msgType) {
                        'image' => '[صورة]',
                        'audio' => '[تسجيل صوتي]',
                        'video' => '[مقطع فيديو]',
                        'document' => '[مستند]',
                        default => '[مرفق وسائط]',
                    };
                }

                $contactName = ($platform === 'instagram')
                    ? 'عميل إنستجرام '.substr($senderId, -4)
                    : 'عميل فيسبوك '.substr($senderId, -4);

                $contact = Contact::withoutGlobalScopes()->firstOrCreate([
                    'business_id' => $targetBusiness->id,
                    'platform' => $platform,
                    'platform_sender_id' => $senderId,
                ], [
                    'name' => $contactName,
                ]);

                if ($contact->trashed()) {
                    $contact->restore();
                }

                $conversation = Conversation::withoutGlobalScopes()->firstOrCreate([
                    'business_id' => $targetBusiness->id,
                    'contact_id' => $contact->id,
                    'platform' => $platform,
                ], [
                    'status' => 'open',
                    'unread_count' => 0,
                    'last_message_at' => now(),
                ]);

                if ($conversation->trashed()) {
                    $conversation->restore();
                }

                // Deduplicate incoming message by platform_message_id
                $normalizedMid = $mid !== '' ? $mid : null;
                if ($normalizedMid !== null) {
                    $existingMessage = Message::where('conversation_id', $conversation->id)
                        ->where('platform_message_id', $normalizedMid)
                        ->first();
                    if ($existingMessage) {
                        continue;
                    }
                }

                try {
                    $message = Message::create([
                        'conversation_id' => $conversation->id,
                        'sender_type' => 'contact',
                        'platform_message_id' => $normalizedMid,
                        'type' => $msgType,
                        'body' => $text,
                        'status' => 'delivered',
                        'metadata' => [
                            'meta_entry_id' => $entry['id'] ?? null,
                            'raw_event' => $event,
                        ],
                    ]);
                } catch (UniqueConstraintViolationException $e) {
                    if ($normalizedMid === null) {
                        throw $e;
                    }

                    Message::where('conversation_id', $conversation->id)
                        ->where('platform_message_id', $normalizedMid)
                        ->firstOrFail();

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

                $conversation->increment('unread_count');
                $conversation->update([
                    'status' => 'open',
                    'last_message_at' => now(),
                ]);

                app(ConversationRoutingService::class)->assignRoundRobin($conversation);
                $conversation->refresh();

                try {
                    broadcast(new MessageSent($conversation, $message));
                } catch (\Throwable $e) {
                    Log::warning('Broadcast failed in Meta message: '.$e->getMessage());
                }

                $this->handleAiAutoReply($conversation, $text, $message);

                $processedMessages[] = $message->id;
            }

            // 2. Changes Events: Facebook Page Feed & Instagram Comments
            $changes = $entry['changes'] ?? [];
            if (! empty($changes)) {
                $commentResults = $this->handleChangesWebhook($targetBusiness, $object, $changes, $entry['id'] ?? null);
                $processedComments = array_merge($processedComments, $commentResults);
            }
        }

        return [
            'status' => 'success',
            'processed_count' => count($processedMessages),
            'message_ids' => $processedMessages,
            'processed_comments' => $processedComments,
        ];
    }

    /**
     * Process Meta "changes" webhooks for Comments-to-DM automation.
     */
    public function handleChangesWebhook(Business $business, string $object, array $changes, ?string $pageOrIgId): array
    {
        $results = [];

        foreach ($changes as $change) {
            $field = $change['field'] ?? '';
            $value = $change['value'] ?? [];

            // A. Facebook Page Feed Comments
            if ($object === 'page' && $field === 'feed') {
                $item = $value['item'] ?? '';
                $verb = $value['verb'] ?? '';

                if ($item === 'comment' && in_array($verb, ['add', 'created'])) {
                    $commentId = (string) ($value['comment_id'] ?? '');
                    $senderId = (string) ($value['from']['id'] ?? $value['sender_id'] ?? '');
                    $senderName = $value['from']['name'] ?? $value['sender_name'] ?? 'عميل فيسبوك';
                    $commentText = $value['message'] ?? '';

                    $res = $this->processFacebookCommentToDm($business, $commentId, $senderId, $senderName, $commentText, $value);
                    if ($res) {
                        $results[] = $res;
                    }
                }
            }

            // B. Instagram Post Comments
            if ($object === 'instagram' && in_array($field, ['comments', 'mention'])) {
                $commentId = (string) ($value['id'] ?? '');
                $senderId = (string) ($value['from']['id'] ?? '');
                $senderUsername = $value['from']['username'] ?? 'عميل إنستجرام';
                $commentText = $value['text'] ?? '';

                $res = $this->processInstagramCommentToDm($business, $commentId, $senderId, $senderUsername, $commentText, $value);
                if ($res) {
                    $results[] = $res;
                }
            }
        }

        return $results;
    }

    /**
     * Process Facebook comment: public reply + private DM + record in inbox.
     */
    protected function processFacebookCommentToDm(
        Business $business,
        string $commentId,
        string $senderId,
        string $senderName,
        string $commentText,
        array $rawPayload
    ): ?array {
        $account = FacebookAccount::withoutGlobalScopes()
            ->where('business_id', $business->id)
            ->first();

        if (! $account) {
            return null;
        }

        // Prevent replying to comments made by the page itself
        if ($senderId && $account->page_id && $senderId === $account->page_id) {
            return null;
        }

        // Find or create Contact
        $contact = Contact::withoutGlobalScopes()->firstOrCreate([
            'business_id' => $business->id,
            'platform' => 'facebook',
            'platform_sender_id' => $senderId ?: $commentId,
        ], [
            'name' => $senderName,
        ]);

        if ($contact->trashed()) {
            $contact->restore();
        }

        // Find or create Conversation
        $conversation = Conversation::withoutGlobalScopes()->firstOrCreate([
            'business_id' => $business->id,
            'contact_id' => $contact->id,
            'platform' => 'facebook',
        ], [
            'status' => 'open',
            'unread_count' => 0,
            'last_message_at' => now(),
        ]);

        if ($conversation->trashed()) {
            $conversation->restore();
        }

        // Check deduplication for incoming comment (BUG-10)
        $normalizedCommentId = $commentId !== '' ? $commentId : null;
        if ($normalizedCommentId !== null) {
            $existingComment = Message::where('conversation_id', $conversation->id)
                ->where('platform_message_id', $normalizedCommentId)
                ->first();
            if ($existingComment) {
                return null;
            }
        }

        // Record incoming comment message in conversation
        try {
            $commentMessage = Message::create([
                'conversation_id' => $conversation->id,
                'sender_type' => 'contact',
                'platform_message_id' => $normalizedCommentId,
                'type' => 'comment',
                'body' => $commentText,
                'status' => 'delivered',
                'metadata' => [
                    'comment_id' => $commentId,
                    'raw_event' => $rawPayload,
                ],
            ]);
        } catch (UniqueConstraintViolationException $e) {
            if ($normalizedCommentId === null) {
                throw $e;
            }

            Message::where('conversation_id', $conversation->id)
                ->where('platform_message_id', $normalizedCommentId)
                ->firstOrFail();

            return null;
        }

        $conversation->increment('unread_count');
        $conversation->update(['last_message_at' => now()]);

        app(ConversationRoutingService::class)->assignRoundRobin($conversation);
        $conversation->refresh();

        // Broadcast incoming comment to live inbox
        try {
            broadcast(new MessageSent($conversation, $commentMessage));
        } catch (\Throwable $e) {
            Log::warning('Broadcast failed in Facebook comment: '.$e->getMessage());
        }

        $replySent = false;
        $dmSent = false;

        // Delegate to unified AutoReplyService (handles rules, settings, keywords, AI mode & idempotency)
        $publicReplySender = function (string $text) use ($account, $commentId, &$replySent): bool {
            if (! $account->page_access_token) {
                return false;
            }
            try {
                $replyRes = Http::withToken($account->page_access_token)->timeout(10)
                    ->post("https://graph.facebook.com/v21.0/{$commentId}/comments", [
                        'message' => $text,
                    ]);

                $replySent = $replyRes->successful();

                return $replySent;
            } catch (\Throwable $e) {
                Log::error('Facebook public comment reply failed: '.$e->getMessage());

                return false;
            }
        };

        $privateDmSender = function (string $text) use ($account, $commentId, $conversation, &$dmSent): bool {
            if (! $account->page_access_token) {
                return false;
            }
            try {
                $dmRes = Http::withToken($account->page_access_token)->timeout(10)
                    ->post('https://graph.facebook.com/v21.0/me/messages', [
                        'recipient' => ['comment_id' => $commentId],
                        'message' => ['text' => $text],
                    ]);

                if ($dmRes->successful()) {
                    $dmSent = true;
                    $botMsg = Message::create([
                        'conversation_id' => $conversation->id,
                        'sender_type' => 'bot',
                        'type' => 'text',
                        'body' => $text,
                        'status' => 'delivered',
                        'metadata' => [
                            'triggered_by_comment_id' => $commentId,
                            'api_response' => $dmRes->json(),
                        ],
                    ]);

                    try {
                        broadcast(new MessageSent($conversation, $botMsg));
                    } catch (\Throwable $e) {
                        Log::warning('Broadcast failed for Facebook bot DM: '.$e->getMessage());
                    }

                    return true;
                }
            } catch (\Throwable $e) {
                Log::error('Facebook comment private DM failed: '.$e->getMessage());
            }

            return false;
        };

        app(AutoReplyService::class)->handleInboundComment(
            $business,
            'facebook',
            $commentId,
            $commentText,
            $senderId,
            $senderName,
            $publicReplySender,
            $privateDmSender
        );

        return [
            'platform' => 'facebook',
            'comment_id' => $commentId,
            'sender_id' => $senderId,
            'sender_name' => $senderName,
            'comment_message_id' => $commentMessage->id,
            'reply_sent' => $replySent,
            'dm_sent' => $dmSent,
        ];
    }

    /**
     * Process Instagram comment: public reply + private DM + record in inbox.
     */
    protected function processInstagramCommentToDm(
        Business $business,
        string $commentId,
        string $senderId,
        string $senderUsername,
        string $commentText,
        array $rawPayload
    ): ?array {
        $account = InstagramAccount::withoutGlobalScopes()
            ->where('business_id', $business->id)
            ->first();

        if (! $account) {
            return null;
        }

        // Prevent replying to comments made by the IG account itself
        if ($senderId && $account->instagram_business_id && $senderId === $account->instagram_business_id) {
            return null;
        }

        // Find or create Contact
        $contact = Contact::withoutGlobalScopes()->firstOrCreate([
            'business_id' => $business->id,
            'platform' => 'instagram',
            'platform_sender_id' => $senderId ?: $commentId,
        ], [
            'name' => '@'.$senderUsername,
        ]);

        if ($contact->trashed()) {
            $contact->restore();
        }

        // Find or create Conversation
        $conversation = Conversation::withoutGlobalScopes()->firstOrCreate([
            'business_id' => $business->id,
            'contact_id' => $contact->id,
            'platform' => 'instagram',
        ], [
            'status' => 'open',
            'unread_count' => 0,
            'last_message_at' => now(),
        ]);

        if ($conversation->trashed()) {
            $conversation->restore();
        }

        // Check deduplication for incoming comment
        $normalizedCommentId = $commentId !== '' ? $commentId : null;
        if ($normalizedCommentId !== null) {
            $existingComment = Message::where('conversation_id', $conversation->id)
                ->where('platform_message_id', $normalizedCommentId)
                ->first();
            if ($existingComment) {
                return null;
            }
        }

        // Record incoming comment
        try {
            $commentMessage = Message::create([
                'conversation_id' => $conversation->id,
                'sender_type' => 'contact',
                'platform_message_id' => $normalizedCommentId,
                'type' => 'comment',
                'body' => $commentText,
                'status' => 'delivered',
                'metadata' => [
                    'comment_id' => $commentId,
                    'raw_event' => $rawPayload,
                ],
            ]);
        } catch (UniqueConstraintViolationException $e) {
            if ($normalizedCommentId === null) {
                throw $e;
            }

            Message::where('conversation_id', $conversation->id)
                ->where('platform_message_id', $normalizedCommentId)
                ->firstOrFail();

            return null;
        }

        $conversation->increment('unread_count');
        $conversation->update(['last_message_at' => now()]);

        app(ConversationRoutingService::class)->assignRoundRobin($conversation);
        $conversation->refresh();

        // Broadcast incoming comment to live inbox
        try {
            broadcast(new MessageSent($conversation, $commentMessage));
        } catch (\Throwable $e) {
            Log::warning('Broadcast failed in Instagram comment: '.$e->getMessage());
        }

        $replySent = false;
        $dmSent = false;

        // Delegate to unified AutoReplyService
        $publicReplySender = function (string $text) use ($account, $commentId, &$replySent): bool {
            if (! $account->access_token) {
                return false;
            }
            try {
                $replyRes = Http::withToken($account->access_token)->timeout(10)
                    ->post("https://graph.facebook.com/v21.0/{$commentId}/replies", [
                        'message' => $text,
                    ]);

                $replySent = $replyRes->successful();

                return $replySent;
            } catch (\Throwable $e) {
                Log::error('Instagram public comment reply failed: '.$e->getMessage());

                return false;
            }
        };

        $privateDmSender = function (string $text) use ($account, $commentId, $conversation, &$dmSent): bool {
            if (! $account->access_token) {
                return false;
            }
            try {
                $pageId = $account->linked_facebook_page_id ?: 'me';
                $dmRes = Http::withToken($account->access_token)->timeout(10)
                    ->post("https://graph.facebook.com/v21.0/{$pageId}/messages", [
                        'recipient' => ['comment_id' => $commentId],
                        'message' => ['text' => $text],
                    ]);

                if ($dmRes->successful()) {
                    $dmSent = true;
                    $botMsg = Message::create([
                        'conversation_id' => $conversation->id,
                        'sender_type' => 'bot',
                        'type' => 'text',
                        'body' => $text,
                        'status' => 'delivered',
                        'metadata' => [
                            'triggered_by_comment_id' => $commentId,
                            'api_response' => $dmRes->json(),
                        ],
                    ]);

                    try {
                        broadcast(new MessageSent($conversation, $botMsg));
                    } catch (\Throwable $e) {
                        Log::warning('Broadcast failed for Instagram bot DM: '.$e->getMessage());
                    }

                    return true;
                }
            } catch (\Throwable $e) {
                Log::error('Instagram comment private DM failed: '.$e->getMessage());
            }

            return false;
        };

        app(AutoReplyService::class)->handleInboundComment(
            $business,
            'instagram',
            $commentId,
            $commentText,
            $senderId,
            $senderUsername,
            $publicReplySender,
            $privateDmSender
        );

        return [
            'platform' => 'instagram',
            'comment_id' => $commentId,
            'sender_id' => $senderId,
            'sender_username' => $senderUsername,
            'comment_message_id' => $commentMessage->id,
            'reply_sent' => $replySent,
            'dm_sent' => $dmSent,
        ];
    }
}
