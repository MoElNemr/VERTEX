<?php

namespace App\Services\Channels;

use App\Events\MessageSent;
use App\Models\Business;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\SystemSetting;
use App\Models\TiktokAccount;
use App\Services\AutoReplyService;
use App\Services\Channels\Concerns\HandlesAiAutoReply;
use App\Services\ConversationRoutingService;
use App\Services\MediaStorageService;
use App\Services\TikTokOAuthService;
use Carbon\Carbon;
use Exception;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;

class TikTokChannelService implements ChannelServiceInterface
{
    use HandlesAiAutoReply;

    public function __construct(
        protected TikTokOAuthService $oauthService,
        protected AutoReplyService $autoReplyService
    ) {}

    /**
     * Send an outbound message to TikTok user via Business Messaging API.
     */
    public function sendMessage(Conversation $conversation, Message $message): array
    {
        $business = $conversation->business;
        $account = $business?->tiktokAccount;

        if (! $account || $account->status !== 'connected' || empty($account->access_token)) {
            $errorMsg = 'حساب تيك توك غير متصل أو منتهي الصلاحية لهذا المتجر.';
            $message->update([
                'status' => 'failed',
                'metadata' => array_merge($message->metadata ?? [], ['error' => $errorMsg]),
            ]);

            return [
                'status' => 'failed',
                'error' => $errorMsg,
            ];
        }

        // Auto-refresh access token if expired or about to expire in < 5 minutes
        if (! $this->ensureValidAccessToken($account)) {
            $errorMsg = 'انتهت صلاحية جلسة تيك توك وفشل تجديد التوكن. يرجى إعادة ربط الحساب.';
            $message->update([
                'status' => 'failed',
                'metadata' => array_merge($message->metadata ?? [], ['error' => $errorMsg]),
            ]);

            return [
                'status' => 'failed',
                'error' => $errorMsg,
            ];
        }

        $contact = $conversation->contact;
        $recipientOpenId = $contact?->platform_sender_id;

        if (empty($recipientOpenId)) {
            $errorMsg = 'معرف مستخدم تيك توك غير متوفر لهذا المحادثة.';
            $message->update([
                'status' => 'failed',
                'metadata' => array_merge($message->metadata ?? [], ['error' => $errorMsg]),
            ]);

            return [
                'status' => 'failed',
                'error' => $errorMsg,
            ];
        }

        $isMockMode = config('services.channel_mock_mode') === true && app()->environment('local', 'testing');

        $message->loadMissing('attachments');
        $attachment = $message->attachments->first();
        $payload = [
            'recipient_open_id' => $recipientOpenId,
            'message_type' => 'text',
            'content' => json_encode(['text' => (string) $message->body]),
        ];

        if ($attachment && ! $attachment->is_expired && ! empty($attachment->file_path) && $attachment->file_type === 'image') {
            $mediaUrl = str_starts_with($attachment->file_path, 'http')
                ? $attachment->file_path
                : (Route::has('media.signed')
                    ? URL::temporarySignedRoute('media.signed', now()->addMinutes(15), ['attachment' => $attachment->id])
                    : null);

            if ($mediaUrl !== null) {
                $payload['message_type'] = 'image';
                $payload['content'] = json_encode(['image_url' => $mediaUrl, 'text' => (string) $message->body]);
            }
        }

        try {
            $response = Http::withToken($account->access_token)
                ->timeout(10)
                ->post('https://open.tiktokapis.com/v2/business/im/message/send/', $payload);

            if ($response->successful()) {
                $data = $response->json();
                $platformMsgId = $data['data']['message_id'] ?? ('tt_'.uniqid());

                $message->update([
                    'status' => 'sent',
                    'platform_message_id' => $platformMsgId,
                ]);

                return [
                    'status' => 'sent',
                    'platform_message_id' => $platformMsgId,
                ];
            }

            $errorMsg = $response->json('message') ?? $response->json('error_description') ?? 'TikTok messaging API error';
            Log::warning('TikTok sendMessage API call returned error', [
                'status' => $response->status(),
                'body' => $response->json(),
            ]);

            if ($isMockMode) {
                $mockMsgId = 'tt_sim_'.uniqid();
                $message->update([
                    'status' => 'sent',
                    'platform_message_id' => $mockMsgId,
                ]);

                return [
                    'status' => 'sent',
                    'platform_message_id' => $mockMsgId,
                ];
            }

            $message->update([
                'status' => 'failed',
                'metadata' => array_merge($message->metadata ?? [], ['error' => $errorMsg]),
            ]);

            return [
                'status' => 'failed',
                'error' => $errorMsg,
            ];
        } catch (Exception $e) {
            Log::error('TikTok sendMessage exception: '.$e->getMessage());

            if ($isMockMode) {
                $mockMsgId = 'tt_sim_'.uniqid();
                $message->update([
                    'status' => 'sent',
                    'platform_message_id' => $mockMsgId,
                ]);

                return [
                    'status' => 'sent',
                    'platform_message_id' => $mockMsgId,
                ];
            }

            $message->update([
                'status' => 'failed',
                'metadata' => array_merge($message->metadata ?? [], ['error' => $e->getMessage()]),
            ]);

            return [
                'status' => 'failed',
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Handle incoming TikTok webhook events (POST /webhooks/tiktok).
     */
    public function handleWebhook(?Business $business, Request $request): array
    {
        if (! $this->verifySignature($request)) {
            return [
                'status' => 'error',
                'message' => 'Invalid TikTok webhook signature.',
            ];
        }

        $challenge = $request->input('challenge') ?? $request->input('data.challenge');
        if ($challenge !== null && $challenge !== '') {
            return [
                'status' => 'verified',
                'challenge' => (string) $challenge,
            ];
        }

        return $this->processWebhookPayload($business, $request->all());
    }

    /**
     * Process a pre-verified TikTok webhook payload asynchronously from queue workers.
     *
     * @param  array<string, mixed>  $payload
     */
    public function processWebhookPayload(?Business $business, array $payload): array
    {
        $request = new Request($payload);
        $event = $request->input('event') ?? $request->input('type');
        $entry = $request->input('entry') ?? $request->input('data') ?? $request->all();

        // 1. Inbound Direct Message
        if (in_array($event, ['im.receive_msg', 'im.direct_message', 'direct_message.create', 'message.create']) || isset($entry['message_id'])) {
            return $this->handleIncomingDirectMessage($business, $request);
        }

        // 2. Inbound Video Comment
        if ($event === 'comment.create' || $event === 'comment.publish' || isset($entry['comment_id'])) {
            return $this->handleIncomingComment($business, $request);
        }

        return [
            'status' => 'ignored',
            'message' => 'Unhandled TikTok event: '.$event,
        ];
    }

    /**
     * Process an inbound direct message from TikTok.
     */
    protected function handleIncomingDirectMessage(?Business $business, Request $request): array
    {
        $data = $request->input('data') ?? $request->input('entry') ?? $request->all();
        $businessOpenId = $data['to_user_id'] ?? $data['business_open_id'] ?? $request->input('business_open_id') ?? $request->input('user_open_id');
        $senderOpenId = $data['from_user_id'] ?? $data['sender_open_id'] ?? $request->input('sender_open_id');
        $extMsgId = $data['message_id'] ?? $data['msg_id'] ?? ('tt_in_'.uniqid());
        $text = $data['text'] ?? $data['content']['text'] ?? $data['content'] ?? $data['body'] ?? '';

        if (is_string($text) && str_starts_with(trim($text), '{')) {
            $decoded = json_decode($text, true);
            if (is_array($decoded) && isset($decoded['text'])) {
                $text = $decoded['text'];
            }
        } elseif (is_array($text)) {
            $text = $text['text'] ?? '';
        }

        // Resolve tenant Business
        if (! $business && $businessOpenId) {
            $account = TiktokAccount::withoutGlobalScopes()->where('open_id', $businessOpenId)->first();
            $business = $account?->business;
        }

        if (! $business) {
            return [
                'status' => 'ignored',
                'message' => 'No business found for TikTok OpenID: '.$businessOpenId,
            ];
        }

        if (empty($senderOpenId)) {
            return [
                'status' => 'ignored',
                'message' => 'Sender OpenID is missing.',
            ];
        }

        // 1. Resolve Contact
        $contact = Contact::withoutGlobalScopes()->firstOrCreate(
            [
                'business_id' => $business->id,
                'platform' => 'tiktok',
                'platform_sender_id' => (string) $senderOpenId,
            ],
            [
                'name' => $data['sender_name'] ?? ('عميل تيك توك #'.substr((string) $senderOpenId, -4)),
            ]
        );

        if ($contact->trashed()) {
            $contact->restore();
        }

        // 2. Resolve Conversation
        $conversation = Conversation::withoutGlobalScopes()->firstOrCreate(
            [
                'business_id' => $business->id,
                'contact_id' => $contact->id,
            ],
            [
                'platform' => 'tiktok',
                'status' => 'open',
                'last_message_at' => now(),
            ]
        );

        if ($conversation->trashed()) {
            $conversation->restore();
        }

        // 3. Deduplication Check
        $normalizedExtMsgId = (string) $extMsgId !== '' ? (string) $extMsgId : null;
        if ($normalizedExtMsgId !== null) {
            $exists = Message::where('conversation_id', $conversation->id)
                ->where('platform_message_id', $normalizedExtMsgId)
                ->exists();

            if ($exists) {
                return [
                    'status' => 'ignored',
                    'message' => 'Duplicate TikTok message ignored: '.$normalizedExtMsgId,
                ];
            }
        }

        // 4. Create Inbound Message & download remote media to private 3-day storage
        $rawType = strtolower($data['type'] ?? $data['message_type'] ?? '');
        $mediaUrl = $data['media_url'] ?? $data['url'] ?? $data['image_url'] ?? null;
        $msgType = 'text';

        if ($mediaUrl || in_array($rawType, ['image', 'photo', 'audio', 'voice', 'video'], true)) {
            if (str_contains($rawType, 'image') || str_contains($rawType, 'photo')) {
                $msgType = 'image';
            } elseif (str_contains($rawType, 'audio') || str_contains($rawType, 'voice')) {
                $msgType = 'audio';
            } elseif (str_contains($rawType, 'video')) {
                $msgType = 'video';
            }
        }

        $storedMedia = null;
        if (! empty($mediaUrl)) {
            $fallbackExt = match ($msgType) {
                'image' => 'jpg',
                'audio' => 'mp3',
                'video' => 'mp4',
                default => 'bin',
            };
            $storedMedia = app(MediaStorageService::class)->storeFromUrl((string) $mediaUrl, $business->id, [], $fallbackExt);
            if ($storedMedia !== null) {
                $msgType = $storedMedia['file_type'];
            }
        }

        if (empty($text)) {
            $text = match ($msgType) {
                'image' => '[صورة]',
                'audio' => '[تسجيل صوتي]',
                'video' => '[مقطع فيديو]',
                default => '[رسالة وسائط]',
            };
        }

        try {
            $inboundMessage = $conversation->messages()->create([
                'sender_type' => 'contact',
                'body' => $text,
                'type' => $msgType,
                'status' => 'delivered',
                'platform_message_id' => $normalizedExtMsgId,
                'metadata' => [
                    'raw_payload' => $data,
                ],
            ]);
        } catch (UniqueConstraintViolationException $e) {
            if ($normalizedExtMsgId === null) {
                throw $e;
            }

            Message::where('conversation_id', $conversation->id)
                ->where('platform_message_id', $normalizedExtMsgId)
                ->firstOrFail();

            return [
                'status' => 'ignored',
                'message' => 'Duplicate TikTok message ignored: '.$normalizedExtMsgId,
            ];
        }

        if ($storedMedia !== null) {
            $inboundMessage->attachments()->create([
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
            broadcast(new MessageSent($conversation, $inboundMessage));
        } catch (\Throwable $e) {
            Log::warning('Broadcast failed in TikTok inbound DM: '.$e->getMessage());
        }

        // 5. Trigger Auto-Reply / Whisper Pipeline
        $this->handleAiAutoReply($conversation, $text, $inboundMessage);

        return [
            'status' => 'processed',
            'conversation_id' => $conversation->id,
            'message_id' => $inboundMessage->id,
        ];
    }

    /**
     * Process an inbound comment on TikTok.
     */
    protected function handleIncomingComment(?Business $business, Request $request): array
    {
        $data = $request->input('entry') ?? $request->all();
        $businessOpenId = $data['business_open_id'] ?? $request->input('business_open_id');
        $commentId = (string) ($data['comment_id'] ?? ('tt_c_'.uniqid()));
        $commentText = (string) ($data['text'] ?? $data['content'] ?? '');
        $commenterId = (string) ($data['user_openid'] ?? $data['commenter_id'] ?? '');
        $commenterName = $data['username'] ?? $data['user_name'] ?? 'متابع تيك توك';

        if (! $business && $businessOpenId) {
            $account = TiktokAccount::withoutGlobalScopes()->where('open_id', $businessOpenId)->first();
            $business = $account?->business;
        }

        if (! $business) {
            return [
                'status' => 'ignored',
                'message' => 'Business not found for comment OpenID.',
            ];
        }

        $account = $business->tiktokAccount;
        if (! $account) {
            return ['status' => 'ignored', 'message' => 'TikTok account missing.'];
        }

        $isMockMode = config('services.channel_mock_mode') === true && app()->environment('local', 'testing');

        // Comment reply callback
        $publicReplySender = function (string $replyText) use ($account, $commentId, $isMockMode): bool {
            if (! $this->ensureValidAccessToken($account)) {
                return false;
            }

            try {
                $response = Http::withToken($account->access_token)
                    ->timeout(10)
                    ->post('https://open.tiktokapis.com/v2/comment/reply/create/', [
                        'comment_id' => $commentId,
                        'text' => $replyText,
                    ]);

                return $response->successful() || $isMockMode;
            } catch (\Throwable $e) {
                Log::warning('TikTok comment reply failed: '.$e->getMessage());

                return $isMockMode;
            }
        };

        // Optional DM reply callback
        $privateDmSender = function (string $dmText) use ($account, $commenterId, $isMockMode): bool {
            if (empty($commenterId) || ! $this->ensureValidAccessToken($account)) {
                return false;
            }

            try {
                $response = Http::withToken($account->access_token)
                    ->timeout(10)
                    ->post('https://open.tiktokapis.com/v2/business/im/message/send/', [
                        'recipient_open_id' => $commenterId,
                        'message_type' => 'text',
                        'content' => json_encode(['text' => $dmText]),
                    ]);

                return $response->successful() || $isMockMode;
            } catch (\Throwable $e) {
                Log::warning('TikTok private DM for comment failed: '.$e->getMessage());

                return false;
            }
        };

        $replied = $this->autoReplyService->handleInboundComment(
            $business,
            'tiktok',
            $commentId,
            $commentText,
            $commenterId,
            $commenterName,
            $publicReplySender,
            $privateDmSender
        );

        return [
            'status' => $replied ? 'replied' : 'ignored',
            'comment_id' => $commentId,
        ];
    }

    /**
     * Verify HMAC-SHA256 signature from TikTok-Signature header.
     */
    public function verifySignature(Request $request): bool
    {
        $secret = SystemSetting::get('tiktok_client_secret')
            ?: config('services.tiktok.client_secret');

        if (empty($secret)) {
            return app()->environment('local', 'testing');
        }

        $signatureHeader = $request->header('TikTok-Signature');
        if (! $signatureHeader) {
            return false;
        }

        $parts = explode(',', $signatureHeader);
        $parsed = [];
        foreach ($parts as $part) {
            $kv = explode('=', $part, 2);
            if (count($kv) === 2) {
                $parsed[trim($kv[0])] = trim($kv[1]);
            }
        }

        $timestamp = $parsed['t'] ?? null;
        $signature = $parsed['s'] ?? null;

        if (! $timestamp || ! $signature) {
            return false;
        }

        // 5-minute replay window tolerance
        if (abs(time() - (int) $timestamp) > 300) {
            return false;
        }

        $rawBody = $request->getContent();
        $signedPayload = $timestamp.'.'.$rawBody;
        $expected = hash_hmac('sha256', $signedPayload, $secret);

        return hash_equals($expected, $signature);
    }

    /**
     * Ensure access token is active, refreshing if necessary.
     */
    protected function ensureValidAccessToken(TiktokAccount $account): bool
    {
        if (! $account->token_expires_at || ! $account->token_expires_at->copy()->subMinutes(5)->isPast()) {
            return true;
        }

        if (empty($account->refresh_token)) {
            if ($account->token_expires_at->isPast()) {
                Log::warning('TikTok access token expired and no refresh token is available; disconnecting.', [
                    'business_id' => $account->business_id,
                    'tiktok_account_id' => $account->id,
                ]);
                $account->update(['status' => 'disconnected']);

                return false;
            }

            return true;
        }

        try {
            $tokenData = $this->oauthService->refreshToken($account->refresh_token);
            $newAccess = $tokenData['access_token'] ?? null;
            $newRefresh = $tokenData['refresh_token'] ?? $account->refresh_token;
            $expiresIn = (int) ($tokenData['expires_in'] ?? 86400);

            if (! $newAccess) {
                Log::error('TikTok token refresh returned empty access_token; disconnecting.', [
                    'business_id' => $account->business_id,
                    'tiktok_account_id' => $account->id,
                ]);
                $account->update(['status' => 'disconnected']);

                return false;
            }

            $account->update([
                'access_token' => $newAccess,
                'refresh_token' => $newRefresh,
                'token_expires_at' => Carbon::now()->addSeconds($expiresIn),
                'status' => 'connected',
            ]);

            return true;
        } catch (\Throwable $e) {
            Log::error('Automatic TikTok token refresh failed; marking account disconnected.', [
                'business_id' => $account->business_id,
                'tiktok_account_id' => $account->id,
                'error' => $e->getMessage(),
            ]);
            $account->update(['status' => 'disconnected']);

            return false;
        }
    }
}
