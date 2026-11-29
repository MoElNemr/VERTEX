<?php

namespace App\Http\Controllers;

use App\Events\ConversationUpdated;
use App\Events\MessageSent;
use App\Jobs\SendOutboundMessageJob;
use App\Models\Business;
use App\Models\BusinessAiSetting;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\QuickReply;
use App\Services\AiService;
use App\Services\MediaStorageService;
use App\Services\MessageQuotaService;
use App\Services\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

class InboxController extends Controller
{
    /**
     * Sync active business session/context when an owner opens a conversation from another store.
     */
    protected function syncOwnerTenantContext(Request $request, Conversation $conversation): void
    {
        $currentBusinessId = app(TenantContext::class)->id() ?? session('current_business_id');

        if ($request->user('web') && (int) $currentBusinessId !== (int) $conversation->business_id) {
            session(['current_business_id' => $conversation->business_id]);
            app(TenantContext::class)->set($conversation->business_id);
        }
    }

    /**
     * Show Unified Omnichannel Inbox with 30-item pagination.
     */
    public function index(Request $request): Response|RedirectResponse|JsonResponse
    {
        $currentBusinessId = app(TenantContext::class)->id() ?? session('current_business_id');

        if (! $currentBusinessId) {
            return redirect()->route('businesses.index');
        }

        $business = Business::findOrFail($currentBusinessId);
        $this->authorizeActor('view', $business, $request);

        $teamMember = $request->user('team');
        $isAgent = $teamMember !== null && $teamMember->roleForBusiness((int) $business->id) === 'agent';

        $conversationsQuery = Conversation::where('business_id', $business->id)
            ->with(['contact', 'latestMessage', 'assignedAgent:id,name,role'])
            ->orderByDesc('last_message_at')
            ->orderByDesc('updated_at');

        if ($isAgent) {
            $conversationsQuery->where('assigned_to', $teamMember->id);
        }

        if ($request->filled('platform') && $request->input('platform') !== 'all') {
            $conversationsQuery->where('platform', $request->input('platform'));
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

        $paginator = $conversationsQuery->paginate(30);
        $paginationMeta = [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'has_more' => $paginator->hasMorePages(),
            'total' => $paginator->total(),
        ];

        if ($request->boolean('load_more') || ($request->wantsJson() && ! $request->header('X-Inertia'))) {
            return response()->json([
                'conversations' => $paginator->items(),
                'pagination' => $paginationMeta,
            ]);
        }

        $teamMembers = $business->teamMembers()
            ->where('team_members.is_active', true)
            ->select(['team_members.id', 'team_members.name', 'business_team_member.role as role'])
            ->get();

        $quickReplies = QuickReply::where('business_id', $business->id)->get();

        $otherBusinesses = Business::where('user_id', $business->user_id)
            ->where('id', '!=', $business->id)
            ->select(['id', 'name'])
            ->get();

        return Inertia::render('Inbox/Index', [
            'business' => $business->only(['id', 'name']),
            'otherBusinesses' => $otherBusinesses,
            'conversations' => $paginator->items(),
            'conversationsPagination' => $paginationMeta,
            'teamMembers' => $teamMembers,
            'quickReplies' => $quickReplies,
            'activeConversationId' => $request->query('conversation_id'),
        ]);
    }

    /**
     * Fetch the latest 40 messages for a conversation, or older messages using before_id cursor.
     */
    public function messages(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorizeActor('view', $conversation, $request);
        $this->syncOwnerTenantContext($request, $conversation);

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
            'conversation' => $conversation->load(['contact', 'assignedAgent:id,name,role']),
            'messages' => $messages,
            'has_more' => $hasMore,
            'oldest_id' => $messages->first()?->id,
        ]);
    }

    /**
     * Send an outbound text or media reply message from an agent and pause AI for 2 hours.
     */
    public function sendMessage(
        Request $request,
        Conversation $conversation,
        MediaStorageService $mediaStorage,
        MessageQuotaService $quotaService
    ): JsonResponse {
        $this->authorizeActor('reply', $conversation, $request);
        $this->syncOwnerTenantContext($request, $conversation);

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
                'status' => 'error',
                'error' => 'كوتة الرسائل الاعتيادية نفدت. يرجى ترقية الباقة.',
            ], 402);
        }

        $storedMedia = null;
        if ($request->hasFile('attachment')) {
            try {
                $storedMedia = $mediaStorage->storeFromUpload($request->file('attachment'), (int) $conversation->business_id);
            } catch (InvalidArgumentException $e) {
                return response()->json([
                    'status' => 'error',
                    'error' => $e->getMessage(),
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

        $user = $request->user('web') ?: $request->user('team');
        $senderId = $request->user('team') ? $user->id : null;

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
            Log::warning('Broadcast failed in InboxController::sendMessage: '.$e->getMessage());
        }

        SendOutboundMessageJob::dispatch($conversation->id, $message->id);

        $message->refresh()->load(['senderAgent:id,name', 'attachments']);

        return response()->json([
            'status' => 'success',
            'message' => $message,
            'conversation' => $conversation->fresh(['contact', 'assignedAgent:id,name,role']),
        ]);
    }

    /**
     * Toggle per-conversation AI auto-reply on or off (clears human takeover pause when turned ON).
     */
    public function toggleAi(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorizeActor('toggleAi', $conversation, $request);
        $this->syncOwnerTenantContext($request, $conversation);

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
            Log::warning('Broadcast failed in InboxController::toggleAi: '.$e->getMessage());
        }

        return response()->json([
            'status' => 'success',
            'ai_enabled' => (bool) $conversation->ai_enabled,
            'ai_paused_until' => $conversation->ai_paused_until,
            'conversation' => $conversation->load(['contact', 'assignedAgent:id,name,role']),
        ]);
    }

    /**
     * Update conversation status (open / closed / pending).
     */
    public function updateStatus(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorizeActor('updateStatus', $conversation, $request);
        $this->syncOwnerTenantContext($request, $conversation);

        $validated = $request->validate([
            'status' => ['required', 'in:open,closed,pending'],
        ]);

        $conversation->update([
            'status' => $validated['status'],
        ]);

        try {
            broadcast(new ConversationUpdated($conversation));
        } catch (\Throwable $e) {
            Log::warning('Broadcast failed in InboxController::updateStatus: '.$e->getMessage());
        }

        return response()->json([
            'status' => 'success',
            'conversation' => $conversation->load(['contact', 'assignedAgent:id,name,role']),
        ]);
    }

    /**
     * Assign conversation to a team member.
     */
    public function assignAgent(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorizeActor('assign', $conversation, $request);
        $this->syncOwnerTenantContext($request, $conversation);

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
                abort(422, 'العضو المحدد لا ينتمي لهذا المتجر.');
            }
        }

        $conversation->update([
            'assigned_to' => $validated['assigned_to'],
        ]);

        try {
            broadcast(new ConversationUpdated($conversation));
        } catch (\Throwable $e) {
            Log::warning('Broadcast failed in InboxController::assignAgent: '.$e->getMessage());
        }

        return response()->json([
            'status' => 'success',
            'conversation' => $conversation->load(['contact', 'assignedAgent:id,name,role']),
        ]);
    }

    /**
     * Transfer conversation to another business owned by the same merchant.
     */
    public function transfer(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorizeActor('transfer', $conversation, $request);
        $this->syncOwnerTenantContext($request, $conversation);

        $validated = $request->validate([
            'target_business_id' => ['required', 'integer', 'exists:businesses,id'],
        ]);

        $targetBusiness = Business::findOrFail($validated['target_business_id']);
        $currentBusiness = Business::findOrFail($conversation->business_id);

        if ($targetBusiness->user_id !== $currentBusiness->user_id) {
            abort(403, 'غير مصرح بتحويل المحادثة لمتجر غير تابع لك.');
        }

        $contact = $conversation->contact;
        $targetContact = Contact::withoutGlobalScopes()->firstOrCreate([
            'business_id' => $targetBusiness->id,
            'platform' => $conversation->platform,
            'platform_sender_id' => $contact->platform_sender_id,
        ], [
            'name' => $contact->name,
            'phone' => $contact->phone,
            'email' => $contact->email,
            'avatar' => $contact->avatar,
        ]);

        $existingTargetConversation = Conversation::withoutGlobalScopes()
            ->where('business_id', $targetBusiness->id)
            ->where('contact_id', $targetContact->id)
            ->where('platform', $conversation->platform)
            ->first();

        if ($existingTargetConversation) {
            $conversation->messages()->update([
                'conversation_id' => $existingTargetConversation->id,
            ]);

            $existingTargetConversation->update([
                'status' => 'open',
                'last_message_at' => now(),
            ]);

            $conversation->delete();

            return response()->json([
                'status' => 'success',
                'message' => 'تم نقل وتفعيل المحادثة في متجر '.$targetBusiness->name.' بنجاح.',
                'target_conversation_id' => $existingTargetConversation->id,
            ]);
        }

        $conversation->update([
            'business_id' => $targetBusiness->id,
            'contact_id' => $targetContact->id,
            'assigned_to' => null,
            'status' => 'open',
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'تم تحويل المحادثة إلى متجر '.$targetBusiness->name.' بنجاح.',
            'target_conversation_id' => $conversation->id,
        ]);
    }

    /**
     * Generate an AI-suggested response for the active conversation and consume 1 AI quota unit.
     */
    public function suggestReply(
        Request $request,
        Conversation $conversation,
        MessageQuotaService $quotaService
    ): JsonResponse {
        $this->authorizeActor('reply', $conversation, $request);
        $this->syncOwnerTenantContext($request, $conversation);

        $setting = BusinessAiSetting::where('business_id', $conversation->business_id)->first();
        if (! $setting || ! $setting->ai_enabled) {
            return response()->json(['error' => 'المساعد الذكي غير مفعّل لهذا المتجر.'], 422);
        }

        $owner = $conversation->business?->user;
        if ($owner && ! $quotaService->canSendAi($owner, 1)) {
            return response()->json(['error' => 'كوتة رسائل الذكاء الاصطناعي نفدت. يرجى ترقية الباقة.'], 402);
        }

        $suggestion = app(AiService::class)->suggestReply($conversation, $setting);
        if ($suggestion === null || trim($suggestion) === '') {
            return response()->json(['error' => 'تعذر توليد اقتراح ذكي حالياً. تحقق من إعدادات Groq AI.'], 422);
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

        return response()->json(['suggestion' => $suggestion]);
    }

    /**
     * Generate an AI summary for the active conversation enforcing daily Redis limits.
     */
    public function summarize(
        Request $request,
        Conversation $conversation,
        MessageQuotaService $quotaService
    ): JsonResponse {
        $this->authorizeActor('view', $conversation, $request);
        $this->syncOwnerTenantContext($request, $conversation);

        $owner = $conversation->business?->user;
        if ($owner) {
            $dailyStatus = $quotaService->canSummarize($owner, (int) $conversation->business_id);
            if (! $dailyStatus['allowed']) {
                return response()->json([
                    'error' => 'تم استهلاك الحد اليومي لتلخيص المحادثات ('.($dailyStatus['limit'] ?? 0).' مرات يومياً).',
                    'remaining_daily' => 0,
                    'daily_limit' => $dailyStatus['limit'],
                ], 429);
            }
        }

        $setting = BusinessAiSetting::where('business_id', $conversation->business_id)->first();
        if (! $setting) {
            $setting = new BusinessAiSetting([
                'ai_model' => 'llama-3.3-70b-versatile',
                'ai_personality' => '',
            ]);
        }

        $summary = app(AiService::class)->summarize($conversation, $setting);
        if ($summary === null || trim($summary) === '') {
            return response()->json(['error' => 'تعذر تلخيص المحادثة حالياً. تحقق من إعدادات Groq AI.'], 422);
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
            'summary' => $summary,
            'remaining_daily' => $remainingDaily,
            'daily_limit' => $dailyLimit,
        ]);
    }
}
