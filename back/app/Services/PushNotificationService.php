<?php

namespace App\Services;

use App\Jobs\SendPushNotificationJob;
use App\Models\AppNotification;
use App\Models\Business;
use App\Models\Conversation;
use App\Models\DeviceToken;
use App\Models\Message;
use App\Models\Order;
use App\Models\SystemSetting;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Firebase Cloud Messaging HTTP v1 push notification engine with graceful no-op when unconfigured.
 */
class PushNotificationService
{
    /**
     * Resolve and validate Firebase Service Account credentials (encrypted SystemSetting or file path).
     *
     * @return array<string, mixed>|null
     */
    public function getServiceAccount(): ?array
    {
        if (! filter_var(SystemSetting::get('firebase_push_enabled', true), FILTER_VALIDATE_BOOLEAN)) {
            return null;
        }

        $raw = SystemSetting::get('firebase_service_account_json');
        $parsed = null;

        if (is_array($raw)) {
            $parsed = $raw;
        } elseif (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded) && json_last_error() === JSON_ERROR_NONE) {
                $parsed = $decoded;
            }
        }

        if (! $parsed) {
            $credentialsPath = (string) (config('services.firebase.credentials_path') ?? '');
            if ($credentialsPath !== '') {
                $resolvedPath = is_file($credentialsPath)
                    ? $credentialsPath
                    : (is_file(base_path($credentialsPath)) ? base_path($credentialsPath) : null);

                if ($resolvedPath !== null) {
                    $fileContents = @file_get_contents($resolvedPath);
                    if (is_string($fileContents) && trim($fileContents) !== '') {
                        $decoded = json_decode($fileContents, true);
                        if (is_array($decoded) && json_last_error() === JSON_ERROR_NONE) {
                            $parsed = $decoded;
                        }
                    }
                }
            }
        }

        if (! is_array($parsed)) {
            return null;
        }

        $projectId = trim((string) ($parsed['project_id'] ?? ''));
        $clientEmail = trim((string) ($parsed['client_email'] ?? ''));
        $privateKey = (string) ($parsed['private_key'] ?? '');

        if ($projectId === '' || $clientEmail === '' || trim($privateKey) === '') {
            return null;
        }

        return [
            'project_id' => $projectId,
            'client_email' => $clientEmail,
            'private_key' => $privateKey,
            'token_uri' => trim((string) ($parsed['token_uri'] ?? 'https://oauth2.googleapis.com/token')) ?: 'https://oauth2.googleapis.com/token',
        ];
    }

    /**
     * Return safe masked Firebase configuration summary for Super Admin overview.
     *
     * @return array{configured: bool, enabled: bool, project_id: string, client_email_preview: string}
     */
    public function getMaskedConfig(): array
    {
        $enabled = filter_var(SystemSetting::get('firebase_push_enabled', true), FILTER_VALIDATE_BOOLEAN);
        $sa = $this->getServiceAccount();

        $email = (string) ($sa['client_email'] ?? '');
        $emailPreview = '';
        if ($email !== '') {
            $parts = explode('@', $email);
            $local = $parts[0] ?? '';
            $domain = $parts[1] ?? '';
            $emailPreview = (strlen($local) > 6 ? substr($local, 0, 6).'•••' : '•••').($domain !== '' ? '@'.$domain : '');
        }

        return [
            'configured' => $sa !== null,
            'enabled' => $enabled,
            'project_id' => (string) ($sa['project_id'] ?? ''),
            'client_email_preview' => $emailPreview,
        ];
    }

    /**
     * Persist in-app notification rows and queue FCM v1 delivery for the given actor instances.
     *
     * @param  iterable<User|TeamMember|null>  $actors
     * @param  array<string, mixed>  $data
     */
    public function notifyActors(
        iterable $actors,
        string $type,
        string $title,
        string $body,
        array $data = [],
        ?int $businessId = null,
        ?string $androidChannelId = null
    ): void {
        $descriptors = [];
        $seen = [];

        foreach ($actors as $actor) {
            if (! $actor instanceof User && ! $actor instanceof TeamMember) {
                continue;
            }

            $key = $actor->getMorphClass().':'.$actor->getKey();
            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $descriptors[] = [
                'type' => $actor->getMorphClass(),
                'id' => (int) $actor->getKey(),
            ];
        }

        if ($descriptors === []) {
            return;
        }

        $this->persistNotificationsForDescriptors($descriptors, $type, $title, $body, $data, $businessId);

        SendPushNotificationJob::dispatch(
            $descriptors,
            $type,
            $title,
            $body,
            $data,
            $businessId,
            $androidChannelId,
            false
        );
    }

    /**
     * Persist AppNotification records for recipient descriptors.
     *
     * @param  array<int, array{type: class-string, id: int}>  $descriptors
     * @param  array<string, mixed>  $data
     */
    public function persistNotificationsForDescriptors(
        array $descriptors,
        string $type,
        string $title,
        string $body,
        array $data = [],
        ?int $businessId = null
    ): void {
        if ($descriptors === []) {
            return;
        }

        $now = now();
        $rows = [];
        $encodedData = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
        $safeTitle = Str::limit($title, 250, '...');

        foreach ($descriptors as $descriptor) {
            if (empty($descriptor['type']) || empty($descriptor['id'])) {
                continue;
            }

            $rows[] = [
                'notifiable_type' => $descriptor['type'],
                'notifiable_id' => (int) $descriptor['id'],
                'business_id' => $businessId,
                'type' => $type,
                'title' => $safeTitle,
                'body' => $body,
                'data' => $encodedData,
                'read_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($rows !== []) {
            foreach (array_chunk($rows, 200) as $chunk) {
                AppNotification::insert($chunk);
            }
        }
    }

    /**
     * Send FCM HTTP v1 push messages to active device tokens matching recipient descriptors and channel preferences.
     *
     * @param  array<int, array{type: class-string, id: int}>  $descriptors
     * @param  array<string, mixed>  $data
     */
    public function deliverFcmToDescriptors(
        array $descriptors,
        string $type,
        string $title,
        string $body,
        array $data = [],
        ?string $androidChannelId = null
    ): void {
        if ($descriptors === []) {
            return;
        }

        $sa = $this->getServiceAccount();
        if ($sa === null) {
            return;
        }

        $channelId = $androidChannelId ?: (DeviceToken::TYPE_TO_CHANNEL[$type] ?? 'messages');

        $grouped = [];
        foreach ($descriptors as $descriptor) {
            if (empty($descriptor['type']) || empty($descriptor['id'])) {
                continue;
            }

            $grouped[$descriptor['type']][] = (int) $descriptor['id'];
        }

        if ($grouped === []) {
            return;
        }

        $tokensQuery = DeviceToken::query();
        $tokensQuery->where(function ($outer) use ($grouped): void {
            foreach ($grouped as $morphType => $ids) {
                $outer->orWhere(function ($inner) use ($morphType, $ids): void {
                    $inner->where('tokenable_type', $morphType)
                        ->whereIn('tokenable_id', array_values(array_unique($ids)));
                });
            }
        });

        $deviceTokens = $tokensQuery->get()->filter(
            fn (DeviceToken $dt): bool => $dt->allowsChannel($channelId)
        );

        if ($deviceTokens->isEmpty()) {
            return;
        }

        $accessToken = $this->fetchAccessToken($sa);
        if ($accessToken === null) {
            return;
        }

        $stringData = ['type' => (string) $type];
        foreach ($data as $key => $value) {
            if ($value === null) {
                continue;
            }

            $stringData[(string) $key] = is_scalar($value)
                ? (string) $value
                : (json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '');
        }

        $endpoint = "https://fcm.googleapis.com/v1/projects/{$sa['project_id']}/messages:send";
        $priority = $channelId === 'escalations' ? 'HIGH' : 'NORMAL';

        foreach ($deviceTokens as $deviceToken) {
            try {
                $response = Http::withToken($accessToken)
                    ->timeout(10)
                    ->post($endpoint, [
                        'message' => [
                            'token' => $deviceToken->token,
                            'notification' => [
                                'title' => Str::limit($title, 120, '...'),
                                'body' => Str::limit($body, 240, '...'),
                            ],
                            'data' => $stringData,
                            'android' => [
                                'priority' => $priority,
                                'notification' => [
                                    'channel_id' => $channelId,
                                    'sound' => 'default',
                                ],
                            ],
                        ],
                    ]);

                if ($response->successful()) {
                    $deviceToken->update(['last_used_at' => now()]);

                    continue;
                }

                $errorStatus = strtoupper((string) $response->json('error.status', ''));
                $rawBody = strtoupper($response->body());
                $details = $response->json('error.details', []);
                $detailCodes = [];
                if (is_array($details)) {
                    foreach ($details as $detail) {
                        if (is_array($detail) && isset($detail['errorCode'])) {
                            $detailCodes[] = strtoupper((string) $detail['errorCode']);
                        }
                    }
                }

                $isStale = in_array($errorStatus, ['UNREGISTERED', 'NOT_FOUND', 'INVALID_ARGUMENT'], true)
                    || in_array('UNREGISTERED', $detailCodes, true)
                    || in_array('INVALID_ARGUMENT', $detailCodes, true)
                    || str_contains($rawBody, 'UNREGISTERED')
                    || str_contains($rawBody, 'INVALID_ARGUMENT');

                if ($isStale) {
                    $deviceToken->delete();
                } else {
                    Log::warning('FCM v1 send failed.', [
                        'status' => $response->status(),
                        'error_status' => $errorStatus,
                    ]);
                }
            } catch (\Throwable $e) {
                Log::warning('FCM v1 request exception: '.$e->getMessage());
            }
        }
    }

    /**
     * Mint and cache a Google OAuth2 access token using RS256 JWT assertion.
     *
     * @param  array<string, mixed>  $sa
     */
    public function fetchAccessToken(array $sa): ?string
    {
        $cacheKey = 'fcm_oauth_token_'.md5($sa['project_id'].'|'.$sa['client_email']);
        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        try {
            $now = time();
            $header = $this->base64UrlEncode((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
            $claims = $this->base64UrlEncode((string) json_encode([
                'iss' => $sa['client_email'],
                'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
                'aud' => $sa['token_uri'],
                'iat' => $now,
                'exp' => $now + 3600,
            ]));

            $signingInput = "{$header}.{$claims}";
            $signature = '';
            $signed = openssl_sign($signingInput, $signature, $sa['private_key'], OPENSSL_ALGO_SHA256);

            if (! $signed) {
                Log::warning('FCM JWT signing failed.');

                return null;
            }

            $jwt = $signingInput.'.'.$this->base64UrlEncode($signature);

            $response = Http::asForm()
                ->timeout(10)
                ->post($sa['token_uri'], [
                    'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                    'assertion' => $jwt,
                ]);

            if (! $response->successful()) {
                Log::warning('FCM OAuth2 token exchange failed.', ['status' => $response->status()]);

                return null;
            }

            $accessToken = (string) $response->json('access_token', '');
            if ($accessToken === '') {
                return null;
            }

            Cache::put($cacheKey, $accessToken, 3000);

            return $accessToken;
        } catch (\Throwable $e) {
            Log::warning('FCM OAuth2 token exception: '.$e->getMessage());

            return null;
        }
    }

    /**
     * Resolve strict tenant/role-isolated recipients for a conversation event.
     * Agents receive notifications ONLY for conversations assigned to them.
     *
     * @return array<int, User|TeamMember>
     */
    public function resolveConversationRecipients(Business $business, ?int $assignedTeamMemberId = null): array
    {
        $recipients = [];

        if ($business->user) {
            $recipients[] = $business->user;
        }

        $members = $business->teamMembers()->where('is_active', true)->get();
        foreach ($members as $member) {
            $effectiveRole = $member->pivot?->role ?: $member->role;

            if (in_array($effectiveRole, ['admin', 'supervisor'], true)) {
                $recipients[] = $member;
            } elseif ($effectiveRole === 'agent' && $assignedTeamMemberId !== null && (int) $member->id === (int) $assignedTeamMemberId) {
                $recipients[] = $member;
            }
        }

        return $recipients;
    }

    /**
     * Resolve recipients for order events (owner + active store admins).
     *
     * @return array<int, User|TeamMember>
     */
    public function resolveOrderRecipients(Business $business): array
    {
        $recipients = [];

        if ($business->user) {
            $recipients[] = $business->user;
        }

        $members = $business->teamMembers()->where('is_active', true)->get();
        foreach ($members as $member) {
            $effectiveRole = $member->pivot?->role ?: $member->role;
            if ($effectiveRole === 'admin') {
                $recipients[] = $member;
            }
        }

        return $recipients;
    }

    public function notifyNewCustomerMessage(Conversation $conversation, Message $message): void
    {
        try {
            $business = $conversation->relationLoaded('business')
                ? $conversation->business
                : Business::withoutGlobalScopes()->with('user')->find($conversation->business_id);

            if (! $business) {
                return;
            }

            $contact = $conversation->relationLoaded('contact')
                ? $conversation->contact
                : $conversation->contact()->first();

            $senderName = $contact?->name ?: 'عميل جديد';
            $preview = Str::limit(trim((string) ($message->body ?: 'رسالة وسائط جديدة')), 120, '...');
            $recipients = $this->resolveConversationRecipients($business, $conversation->assigned_to ? (int) $conversation->assigned_to : null);

            $this->notifyActors(
                $recipients,
                'message',
                "رسالة جديدة من {$senderName}",
                $preview,
                [
                    'type' => 'message',
                    'route' => '/inbox',
                    'conversation_id' => (string) $conversation->id,
                    'business_id' => (string) $business->id,
                ],
                (int) $business->id,
                'messages'
            );
        } catch (\Throwable $e) {
            Log::warning('notifyNewCustomerMessage failed: '.$e->getMessage());
        }
    }

    public function notifyHumanEscalation(Conversation $conversation, string $reason): void
    {
        try {
            $business = $conversation->relationLoaded('business')
                ? $conversation->business
                : Business::withoutGlobalScopes()->with('user')->find($conversation->business_id);

            if (! $business) {
                return;
            }

            $reasonLabel = match ($reason) {
                'angry' => 'عميل غاضب يحتاج تدخلاً فورياً',
                'payment_receipt' => 'إيصال دفع يحتاج مراجعة',
                default => 'شكوى تحتاج متابعة بشرية',
            };

            $contact = $conversation->relationLoaded('contact')
                ? $conversation->contact
                : $conversation->contact()->first();

            $senderName = $contact?->name ?: 'عميل';
            $recipients = $this->resolveConversationRecipients($business, $conversation->assigned_to ? (int) $conversation->assigned_to : null);

            $this->notifyActors(
                $recipients,
                'escalation',
                "تصعيد عاجل: {$senderName}",
                $reasonLabel,
                [
                    'type' => 'escalation',
                    'route' => '/inbox',
                    'conversation_id' => (string) $conversation->id,
                    'business_id' => (string) $business->id,
                    'reason' => $reason,
                ],
                (int) $business->id,
                'escalations'
            );
        } catch (\Throwable $e) {
            Log::warning('notifyHumanEscalation failed: '.$e->getMessage());
        }
    }

    public function notifyNewOrder(Order $order): void
    {
        try {
            $business = Business::withoutGlobalScopes()->with('user')->find($order->business_id);
            if (! $business) {
                return;
            }

            $recipients = $this->resolveOrderRecipients($business);

            $this->notifyActors(
                $recipients,
                'order',
                "طلب جديد #{$order->id}",
                "{$order->customer_name} — {$order->total_amount} {$order->currency}",
                [
                    'type' => 'order',
                    'route' => '/orders',
                    'order_id' => (string) $order->id,
                    'business_id' => (string) $business->id,
                ],
                (int) $business->id,
                'orders'
            );
        } catch (\Throwable $e) {
            Log::warning('notifyNewOrder failed: '.$e->getMessage());
        }
    }

    /**
     * @param  array<string, mixed>  $extraData
     */
    public function notifyBillingEvent(User $owner, string $title, string $body, array $extraData = []): void
    {
        try {
            $this->notifyActors(
                [$owner],
                'billing',
                $title,
                $body,
                array_merge([
                    'type' => 'billing',
                    'route' => '/subscription',
                ], $extraData),
                null,
                'billing'
            );
        } catch (\Throwable $e) {
            Log::warning('notifyBillingEvent failed: '.$e->getMessage());
        }
    }

    private function base64UrlEncode(string $input): string
    {
        return rtrim(strtr(base64_encode($input), '+/', '-_'), '=');
    }
}
