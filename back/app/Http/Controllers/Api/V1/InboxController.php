<?php

namespace App\Http\Controllers\Api\V1;

use App\Events\ConversationTyping;
use App\Events\ConversationUpdated;
use App\Events\MessageSent;
use App\Http\Controllers\Controller;
use App\Jobs\SendOutboundMessageJob;
use App\Models\Business;
use App\Models\BusinessAiSetting;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\QuickReply;
use App\Models\TeamMember;
use App\Services\AiBillingService;
use App\Services\AiService;
use App\Services\MediaStorageService;
use App\Services\MessageQuotaService;
use App\Services\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

class InboxController extends Controller
{
    /**
     * List paginated conversations (30 per page) for the active business with role isolation.
     */
    public function index(Request $request): JsonResponse
    {
        $currentBusinessId = app(TenantContext::class)->id();

        if (! $currentBusinessId) {
            return response()->json([
                'message' => 'لا يوجد متجر نشط حالياً.',
            ], 404);
        }

        $business = Business::findOrFail($currentBusinessId);
        $this->authorizeActor('view', $business, $request);

        $actor = $this->resolveActor($request);
        $isAgent = $actor instanceof TeamMember && $actor->roleForBusiness((int) $business->id) === 'agent';

        $conversationsQuery = Conversation::where('business_id', $business->id)
            ->with(['contact', 'latestMessage', 'assignedAgent:id,name,role', 'latestPendingOrder'])
            ->orderByDesc('needs_human_attention')
            ->orderByDesc('last_message_at')
            ->orderByDesc('updated_at');

        if ($isAgent) {
            $conversationsQuery->where('assigned_to', $actor->id);
        }

        if ($request->filled('status') && $request->input('status') !== 'all') {
            $conversationsQuery->where('status', $request->input('status'));
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $conversationsQuery->where(function ($q) use ($search): void {
                $q->whereHas('contact', function ($cQ) use ($search): void {
                    $cQ->where('name', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                })->orWhereHas('latestMessage', function ($mQ) use ($search): void {
                    $mQ->where('body', 'like', "%{$search}%");
                });
            });
        }

        $platformCounts = (clone $conversationsQuery)
            ->toBase()
            ->reorder()
            ->selectRaw('platform, COUNT(*) as aggregate')
            ->groupBy('platform')
            ->pluck('aggregate', 'platform')
            ->map(fn ($count): int => (int) $count);

        if ($request->filled('platform') && $request->input('platform') !== 'all') {
            $conversationsQuery->where('platform', $request->input('platform'));
        }

        $paginator = $conversationsQuery->paginate(30)->withQueryString();

        $teamMembers = $business->teamMembers()
            ->where('team_members.is_active', true)
            ->select(['team_members.id', 'team_members.name', 'business_team_member.role as role'])
            ->get();

        $quickReplies = QuickReply::where('business_id', $business->id)->get();

        $otherBusinesses = Business::where('user_id', $business->user_id)
            ->where('id', '!=', $business->id)
            ->select(['id', 'name'])
            ->get();

        return JsonResource::collection($paginator)
            ->additional([
                'business' => $business->only(['id', 'name']),
                'otherBusinesses' => $otherBusinesses,
                'teamMembers' => $teamMembers,
                'quickReplies' => $quickReplies,
                'platformCounts' => $platformCounts,
            ])
            ->response();
    }

    /**
     * Fetch the latest 40 messages for a conversation, or older messages via before_id cursor.
     */
    public function messages(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorizeActor('view', $conversation, $request);

        if (! $request->filled('before_id')) {
            $conversation->update(['unread_count' => 0]);
        }

        $query = $conversation->messages()
            ->with(['senderAgent:id,name', 'attachments'])
            ->orderByDesc('id');

        if ($request->filled('before_id')) {
            $query->where('id', '<', (int) $request->input('before_id'));
        }

        $fetched = $query->limit(41)->get();
        $hasMore = $fetched->count() > 40;
        $messages = $fetched->take(40)->reverse()->values();

        return response()->json([
            'data' => [
                'conversation' => $conversation->load(['contact', 'assignedAgent:id,name,role', 'latestPendingOrder']),
                'messages' => $messages,
                'has_more' => $hasMore,
                'oldest_id' => $messages->first()?->id,
            ],
        ]);
    }

    /**
     * Send an outbound text or media reply message and pause AI for 2 hours.
     */
    public function sendMessage(
        Request $request,
        Conversation $conversation,
        MediaStorageService $mediaStorage,
        MessageQuotaService $quotaService
    ): JsonResponse {
        $this->authorizeActor('reply', $conversation, $request);

        $validated = $request->validate([
            'body' => ['nullable', 'string', 'max:5000', 'required_without:attachment'],
            'attachment' => ['nullable', 'file', 'max:15360'],
        ], [
            'body.required_without' => 'يرجى كتابة رسالة أو إرفاق ملف قبل الإرسال.',
            'attachment.max' => 'حجم المرفق يجب ألا يتجاوز 15 ميجابايت.',
        ]);

        $business = $conversation->business;
        $owner = $business?->user;
        if ($owner && ! $quotaService->canSendRegular($owner, 1)) {
            return response()->json([
                'message' => 'كوتة الرسائل الاعتيادية نفدت. يرجى ترقية الباقة.',
                'code' => 'SUBSCRIPTION_READ_ONLY',
            ], 402);
        }

        $storedMedia = null;
        if ($request->hasFile('attachment')) {
            try {
                $storedMedia = $mediaStorage->storeFromUpload($request->file('attachment'), (int) $conversation->business_id);
            } catch (InvalidArgumentException $e) {
                return response()->json([
                    'message' => $e->getMessage(),
                ], 422);
            }
        }

        $msgType = $storedMedia !== null ? $storedMedia['file_type'] : 'text';
        $body = trim((string) ($validated['body'] ?? ''));
        if ($body === '' && $storedMedia !== null) {
            $body = match ($msgType) {
                'image' => '[صورة]',
                'audio' => '[تسجيل صوتي]',
                'video' => '[مقطع فيديو]',
                default => '[مستند]',
            };
        }

        $actor = $this->resolveActor($request);
        $senderId = $actor instanceof TeamMember ? $actor->id : null;

        $message = $conversation->messages()->create([
            'sender_type' => 'agent',
            'sender_id' => $senderId,
            'body' => $body,
            'type' => $msgType,
            'status' => 'pending',
        ]);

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

        $conversation->update([
            'status' => 'open',
            'last_message_at' => now(),
            'first_response_at' => $conversation->first_response_at ?? now(),
            'ai_paused_until' => now()->addHours(2),
        ]);

        $message->load(['senderAgent:id,name', 'attachments']);

        try {
            broadcast(new MessageSent($conversation, $message))->toOthers();
        } catch (\Throwable $e) {
            Log::warning('Broadcast failed in Api\V1\InboxController::sendMessage: '.$e->getMessage());
        }

        SendOutboundMessageJob::dispatch($conversation->id, $message->id);

        $message->refresh()->load(['senderAgent:id,name', 'attachments']);

        return response()->json([
            'data' => [
                'message' => $message,
                'conversation' => $conversation->fresh(['contact', 'assignedAgent:id,name,role']),
            ],
            'message' => 'تم إرسال الرسالة بنجاح.',
        ]);
    }

    /**
     * Retry dispatching a failed outbound message.
     */
    public function retryMessage(
        Request $request,
        Conversation $conversation,
        Message $message,
        MessageQuotaService $quotaService
    ): JsonResponse {
        $this->authorizeActor('reply', $conversation, $request);

        if ((int) $message->conversation_id !== (int) $conversation->id) {
            abort(404);
        }

        if ($message->status !== 'failed') {
            return response()->json([
                'message' => 'يمكن إعادة إرسال الرسائل الفاشلة فقط.',
            ], 422);
        }

        $business = $conversation->business;
        $owner = $business?->user;
        if ($owner && ! $quotaService->canSendRegular($owner, 1)) {
            return response()->json([
                'message' => 'كوتة الرسائل الاعتيادية نفدت. يرجى ترقية الباقة.',
                'code' => 'SUBSCRIPTION_READ_ONLY',
            ], 402);
        }

        $message->update([
            'status' => 'pending',
            'metadata' => Arr::except($message->metadata ?? [], ['error']),
        ]);

        SendOutboundMessageJob::dispatch($conversation->id, $message->id);

        $message->refresh()->load(['senderAgent:id,name', 'attachments']);

        return response()->json([
            'data' => [
                'message' => $message,
                'conversation' => $conversation->fresh(['contact', 'assignedAgent:id,name,role']),
            ],
            'message' => 'تمت إعادة محاولة إرسال الرسالة.',
        ]);
    }

    /**
     * Broadcast an agent typing indicator to other participants in the conversation.
     */
    public function typing(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorizeActor('view', $conversation, $request);

        $validated = $request->validate([
            'is_typing' => ['sometimes', 'boolean'],
        ]);

        $isTyping = array_key_exists('is_typing', $validated) ? (bool) $validated['is_typing'] : true;
        $actor = $this->resolveActor($request);
        $actorType = $actor instanceof TeamMember ? 'team_member' : 'user';

        try {
            broadcast(new ConversationTyping(
                $conversation,
                (int) $actor->id,
                $actorType,
                (string) $actor->name,
                $isTyping
            ))->toOthers();
        } catch (\Throwable $e) {
            Log::warning('Broadcast failed in Api\V1\InboxController::typing: '.$e->getMessage());
        }

        return response()->json([
            'status' => 'ok',
        ]);
    }

    /**
     * Toggle per-conversation AI auto-reply on or off.
     */
    public function toggleAi(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorizeActor('toggleAi', $conversation, $request);

        $newState = $request->has('ai_enabled')
            ? $request->boolean('ai_enabled')
            : ! (bool) $conversation->ai_enabled;

        $conversation->update([
            'ai_enabled' => $newState,
            'ai_paused_until' => $newState ? null : $conversation->ai_paused_until,
        ]);

        try {
            broadcast(new ConversationUpdated($conversation));
        } catch (\Throwable $e) {
            Log::warning('Broadcast failed in Api\V1\InboxController::toggleAi: '.$e->getMessage());
        }

        return response()->json([
            'data' => [
                'ai_enabled' => (bool) $conversation->ai_enabled,
                'ai_paused_until' => $conversation->ai_paused_until,
                'conversation' => $conversation->load(['contact', 'assignedAgent:id,name,role']),
            ],
        ]);
    }

    /**
     * Resolve human escalation flag and resume AI auto-reply on the conversation.
     */
    public function resolveEscalation(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorizeActor('toggleAi', $conversation, $request);

        $conversation->update([
            'needs_human_attention' => false,
            'escalation_reason' => null,
            'ai_paused_until' => null,
        ]);

        try {
            broadcast(new ConversationUpdated($conversation->fresh() ?? $conversation));
        } catch (\Throwable $e) {
            Log::warning('Broadcast failed in Api\V1\InboxController::resolveEscalation: '.$e->getMessage());
        }

        return response()->json([
            'data' => [
                'conversation' => $conversation->fresh(['contact', 'assignedAgent:id,name,role', 'latestPendingOrder']),
            ],
            'message' => 'تم التعامل مع التصعيد واستئناف الذكاء الاصطناعي.',
        ]);
    }

    /**
     * Update conversation status (open / closed / pending).
     */
    public function updateStatus(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorizeActor('updateStatus', $conversation, $request);

        $validated = $request->validate([
            'status' => ['required', 'in:open,closed,pending'],
        ]);

        $conversation->update([
            'status' => $validated['status'],
        ]);

        try {
            broadcast(new ConversationUpdated($conversation));
        } catch (\Throwable $e) {
            Log::warning('Broadcast failed in Api\V1\InboxController::updateStatus: '.$e->getMessage());
        }

        return response()->json([
            'data' => [
                'conversation' => $conversation->load(['contact', 'assignedAgent:id,name,role']),
            ],
        ]);
    }

    /**
     * Assign conversation to an active team member of the business.
     */
    public function assignAgent(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorizeActor('assign', $conversation, $request);

        $validated = $request->validate([
            'assigned_to' => ['nullable', 'integer'],
        ]);

        if (! empty($validated['assigned_to'])) {
            $business = Business::findOrFail($conversation->business_id);
            $belongsToBusiness = $business->teamMembers()
                ->where('team_members.id', $validated['assigned_to'])
                ->where('team_members.is_active', true)
                ->exists();

            if (! $belongsToBusiness) {
                return response()->json([
                    'message' => 'العضو المحدد لا ينتمي لهذا المتجر.',
                ], 422);
            }
        }

        $conversation->update([
            'assigned_to' => $validated['assigned_to'],
        ]);

        try {
            broadcast(new ConversationUpdated($conversation));
        } catch (\Throwable $e) {
            Log::warning('Broadcast failed in Api\V1\InboxController::assignAgent: '.$e->getMessage());
        }

        return response()->json([
            'data' => [
                'conversation' => $conversation->load(['contact', 'assignedAgent:id,name,role']),
            ],
        ]);
    }

    /**
     * Transfer conversation to another business owned by the same merchant.
     */
    public function transfer(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorizeActor('transfer', $conversation, $request);

        $validated = $request->validate([
            'target_business_id' => ['required', 'integer', 'exists:businesses,id'],
        ]);

        $targetBusiness = Business::findOrFail($validated['target_business_id']);
        $currentBusiness = Business::findOrFail($conversation->business_id);

        if ($targetBusiness->user_id !== $currentBusiness->user_id) {
            abort(403, 'غير مصرح بتحويل المحادثة لمتجر غير تابع لك.');
        }

        $result = DB::transaction(function () use ($conversation, $targetBusiness): array {
            $lockedSource = Conversation::withoutGlobalScope('business')
                ->lockForUpdate()
                ->findOrFail($conversation->id);

            $contact = Contact::withoutGlobalScopes()->findOrFail($lockedSource->contact_id);

            $targetContact = Contact::withoutGlobalScopes()
                ->where([
                    'business_id' => $targetBusiness->id,
                    'platform' => $lockedSource->platform,
                    'platform_sender_id' => $contact->platform_sender_id,
                ])
                ->lockForUpdate()
                ->first();

            if ($targetContact) {
                if ($targetContact->trashed()) {
                    $targetContact->restore();
                }
            } else {
                $targetContact = Contact::withoutGlobalScopes()->create([
                    'business_id' => $targetBusiness->id,
                    'platform' => $lockedSource->platform,
                    'platform_sender_id' => $contact->platform_sender_id,
                    'name' => $contact->name,
                    'phone' => $contact->phone,
                    'email' => $contact->email,
                    'avatar' => $contact->avatar,
                ]);
            }

            $existingTargetConversation = Conversation::withoutGlobalScopes()
                ->where('business_id', $targetBusiness->id)
                ->where('contact_id', $targetContact->id)
                ->lockForUpdate()
                ->first();

            if ($existingTargetConversation && $existingTargetConversation->id !== $lockedSource->id) {
                if ($existingTargetConversation->trashed()) {
                    $existingTargetConversation->restore();
                }

                $collidingMessageIds = $existingTargetConversation->messages()
                    ->whereNotNull('platform_message_id')
                    ->pluck('platform_message_id');

                if ($collidingMessageIds->isNotEmpty()) {
                    $lockedSource->messages()
                        ->whereIn('platform_message_id', $collidingMessageIds)
                        ->delete();
                }

                $lockedSource->messages()->update([
                    'conversation_id' => $existingTargetConversation->id,
                ]);

                $existingTargetConversation->update([
                    'status' => 'open',
                    'last_message_at' => now(),
                ]);

                $lockedSource->delete();

                return [
                    'target_conversation_id' => $existingTargetConversation->id,
                    'merged' => true,
                ];
            }

            $lockedSource->update([
                'business_id' => $targetBusiness->id,
                'contact_id' => $targetContact->id,
                'assigned_to' => null,
                'status' => 'open',
            ]);

            return [
                'target_conversation_id' => $lockedSource->id,
                'merged' => false,
            ];
        });

        if ($result['merged']) {
            return response()->json([
                'data' => ['target_conversation_id' => $result['target_conversation_id']],
                'message' => 'تم نقل وتفعيل المحادثة في متجر '.$targetBusiness->name.' بنجاح.',
            ]);
        }

        return response()->json([
            'data' => ['target_conversation_id' => $result['target_conversation_id']],
            'message' => 'تم تحويل المحادثة إلى متجر '.$targetBusiness->name.' بنجاح.',
        ]);
    }

    /**
     * Generate an AI-suggested reply and consume 1 AI quota unit.
     */
    public function suggestReply(
        Request $request,
        Conversation $conversation,
        MessageQuotaService $quotaService
    ): JsonResponse {
        $this->authorizeActor('reply', $conversation, $request);

        $setting = BusinessAiSetting::where('business_id', $conversation->business_id)->first();
        if (! $setting || ! $setting->ai_enabled) {
            return response()->json([
                'message' => 'المساعد الذكي غير مفعّل لهذا المتجر.',
            ], 422);
        }

        $owner = $conversation->business?->user;
        if ($owner && ! $quotaService->canSendAi($owner, 1)) {
            return response()->json([
                'message' => 'كوتة رسائل الذكاء الاصطناعي نفدت. يرجى ترقية الباقة.',
                'code' => 'SUBSCRIPTION_READ_ONLY',
            ], 402);
        }

        if ($conversation->business && ! app(AiBillingService::class)->preFlightCheck($conversation->business)) {
            return response()->json([
                'message' => 'رصيد محفظة الذكاء الاصطناعي غير كافٍ. يرجى شحن الرصيد للمتابعة.',
                'code' => 'AI_INSUFFICIENT_BALANCE',
            ], 402);
        }

        $suggestion = app(AiService::class)->suggestReply($conversation, $setting);
        if ($suggestion === null || trim($suggestion) === '') {
            return response()->json([
                'message' => 'تعذر توليد اقتراح ذكي حالياً. تحقق من إعدادات Groq AI.',
            ], 422);
        }

        if ($owner) {
            $quotaService->consumeQuota(
                $owner,
                (int) $conversation->business_id,
                $conversation->platform,
                1,
                'اقتراح رد ذكي في صندوق الوارد',
                true
            );
        }

        return response()->json([
            'data' => ['suggestion' => $suggestion],
        ]);
    }

    /**
     * Generate an AI summary enforcing daily Redis limits.
     */
    public function summarize(
        Request $request,
        Conversation $conversation,
        MessageQuotaService $quotaService
    ): JsonResponse {
        $this->authorizeActor('view', $conversation, $request);

        $owner = $conversation->business?->user;
        if ($owner) {
            $dailyStatus = $quotaService->canSummarize($owner, (int) $conversation->business_id);
            if (! $dailyStatus['allowed']) {
                return response()->json([
                    'message' => 'تم استهلاك الحد اليومي لتلخيص المحادثات ('.($dailyStatus['limit'] ?? 0).' مرات يومياً).',
                    'data' => [
                        'remaining_daily' => 0,
                        'daily_limit' => $dailyStatus['limit'],
                    ],
                ], 429);
            }
        }

        $setting = BusinessAiSetting::where('business_id', $conversation->business_id)->first()
            ?: new BusinessAiSetting([
                'ai_model' => 'llama-3.3-70b-versatile',
                'ai_personality' => '',
            ]);

        if ($conversation->business && ! app(AiBillingService::class)->preFlightCheck($conversation->business)) {
            return response()->json([
                'message' => 'رصيد محفظة الذكاء الاصطناعي غير كافٍ. يرجى شحن الرصيد للمتابعة.',
                'code' => 'AI_INSUFFICIENT_BALANCE',
            ], 402);
        }

        $summary = app(AiService::class)->summarize($conversation, $setting);
        if ($summary === null || trim($summary) === '') {
            return response()->json([
                'message' => 'تعذر تلخيص المحادثة حالياً. تحقق من إعدادات Groq AI.',
            ], 422);
        }

        $remainingDaily = null;
        $dailyLimit = null;
        if ($owner) {
            $quotaService->consumeSummarize($owner, (int) $conversation->business_id);
            $after = $quotaService->canSummarize($owner, (int) $conversation->business_id);
            $dailyLimit = $after['limit'];
            $remainingDaily = $dailyLimit === null ? null : max(0, $dailyLimit - $after['used']);
        }

        return response()->json([
            'data' => [
                'summary' => $summary,
                'remaining_daily' => $remainingDaily,
                'daily_limit' => $dailyLimit,
            ],
        ]);
    }
}
