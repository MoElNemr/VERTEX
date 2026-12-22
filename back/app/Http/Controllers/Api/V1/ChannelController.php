<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AutoReplyRule;
use App\Models\Business;
use App\Models\BusinessAiSetting;
use App\Models\TiktokAccount;
use App\Services\Channels\WhatsAppChannelService;
use App\Services\MetaOAuthService;
use App\Services\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ChannelController extends Controller
{
    public function __construct(
        protected MetaOAuthService $metaOAuthService
    ) {}

    /**
     * Return channel connections, auto-reply rules, AI settings, and cached Meta pages for a business.
     */
    public function index(Request $request, Business $business): JsonResponse
    {
        $this->authorizeActor('manageChannels', $business, $request);
        app(TenantContext::class)->set((int) $business->id);

        $aiSetting = BusinessAiSetting::withoutGlobalScopes()->firstOrCreate(
            ['business_id' => $business->id],
            [
                'ai_enabled' => false,
                'is_enabled' => false,
                'provider' => 'groq',
                'ai_model' => 'llama-3.3-70b-versatile',
                'model' => 'llama-3.3-70b-versatile',
                'ai_personality' => 'أنت ممثل مبيعات وخدمة عملاء ودود واحترافي لمتجر '.$business->name.'، تتحدث بلباقة وترحب بالعميل دائمًا.',
                'ai_instructions' => '',
                'system_prompt' => '',
                'working_hours_only' => false,
                'work_start_hour' => 9,
                'work_end_hour' => 18,
                'auto_reply_platforms' => ['whatsapp', 'facebook', 'instagram', 'telegram', 'tiktok'],
                'reply_delay_seconds' => 6,
                'followup_enabled' => false,
                'followup_delay_hours' => 3,
                'followup_message' => null,
            ]
        );

        $actor = $this->resolveActor($request);
        $cachedAccounts = Cache::get(MetaOAuthService::accountsCacheKey($actor, $business->id), []);
        if (! is_array($cachedAccounts)) {
            $cachedAccounts = [];
        }

        $safeMetaAccounts = collect($cachedAccounts)->map(fn (array $acc): array => [
            'id' => $acc['id'] ?? null,
            'name' => $acc['name'] ?? null,
            'category' => $acc['category'] ?? null,
            'picture' => $acc['picture'] ?? null,
            'instagram_business_account' => isset($acc['instagram_business_account']) ? [
                'id' => $acc['instagram_business_account']['id'] ?? null,
                'username' => $acc['instagram_business_account']['username'] ?? null,
                'name' => $acc['instagram_business_account']['name'] ?? null,
                'profile_picture_url' => $acc['instagram_business_account']['profile_picture_url'] ?? null,
            ] : null,
        ])->values()->all();

        return response()->json([
            'data' => [
                'business' => $business->only(['id', 'name', 'logo']),
                'whatsapp' => $business->whatsappAccount,
                'facebook' => $business->facebookAccount,
                'instagram' => $business->instagramAccount,
                'telegram' => $business->telegramAccount,
                'tiktok' => $business->tiktokAccount,
                'autoReplyRules' => $business->autoReplyRules()->orderBy('priority')->get(),
                'aiSetting' => $aiSetting,
                'metaAccounts' => $safeMetaAccounts,
                'hasPendingMetaSelection' => ! empty($safeMetaAccounts),
            ],
        ]);
    }

    /**
     * Connect Telegram bot by token and register webhook.
     */
    public function connectTelegram(Request $request, Business $business): JsonResponse
    {
        $this->authorizeActor('manageChannels', $business, $request);

        $validated = $request->validate([
            'bot_token' => ['required', 'string'],
        ]);

        $token = trim($validated['bot_token']);

        try {
            $response = Http::timeout(10)->get("https://api.telegram.org/bot{$token}/getMe");

            if (! $response->successful() || ! $response->json('ok')) {
                throw ValidationException::withMessages([
                    'bot_token' => ['توكن البوت غير صحيح أو غير متاح في تيليجرام.'],
                ]);
            }

            $botData = $response->json('result');
            $secret = Str::random(40);
            $webhookUrl = route('webhooks.telegram', ['business' => $business->id]);

            Http::timeout(10)->post("https://api.telegram.org/bot{$token}/setWebhook", [
                'url' => $webhookUrl,
                'secret_token' => $secret,
            ]);

            $account = $business->telegramAccount()->updateOrCreate(
                ['business_id' => $business->id],
                [
                    'bot_username' => $botData['username'] ?? null,
                    'bot_token' => $token,
                    'webhook_secret' => $secret,
                    'status' => 'connected',
                ]
            );

            return response()->json([
                'data' => ['telegram' => $account->fresh()],
                'message' => 'تم ربط بوت تيليجرام بنجاح!',
            ]);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw ValidationException::withMessages([
                'bot_token' => ['تعذر الاتصال بخوادم تيليجرام: '.$e->getMessage()],
            ]);
        }
    }

    /**
     * Disconnect any channel on a business.
     */
    public function disconnect(Request $request, Business $business, string $channel): JsonResponse
    {
        $this->authorizeActor('manageChannels', $business, $request);

        match ($channel) {
            'telegram' => $business->telegramAccount()?->delete(),
            'facebook' => $business->facebookAccount()?->delete(),
            'instagram' => $business->instagramAccount()?->delete(),
            'both', 'meta' => DB::transaction(function () use ($business): void {
                $business->facebookAccount()?->delete();
                $business->instagramAccount()?->delete();
            }),
            'tiktok' => TiktokAccount::withoutGlobalScopes()->where('business_id', $business->id)->delete(),
            'whatsapp' => app(WhatsAppChannelService::class)->disconnect($business),
            default => abort(404, 'قناة غير معروفة.'),
        };

        return response()->json([
            'data' => ['channel' => $channel, 'disconnected' => true],
            'message' => 'تم فصل القناة بنجاح.',
        ]);
    }

    /**
     * Generate or request WhatsApp QR code.
     */
    public function generateWhatsAppQr(Request $request, Business $business): JsonResponse
    {
        $this->authorizeActor('manageChannels', $business, $request);

        return response()->json([
            'data' => app(WhatsAppChannelService::class)->requestQrCode($business),
        ]);
    }

    /**
     * Request 8-digit WhatsApp pairing code.
     */
    public function requestWhatsAppPairingCode(Request $request, Business $business): JsonResponse
    {
        $this->authorizeActor('manageChannels', $business, $request);

        $validated = $request->validate([
            'phone_number' => ['required', 'string', 'min:8', 'max:20'],
        ]);

        return response()->json([
            'data' => app(WhatsAppChannelService::class)->requestPairingCode($business, $validated['phone_number']),
        ]);
    }

    /**
     * Poll current WhatsApp connection status.
     */
    public function checkWhatsAppStatus(Request $request, Business $business): JsonResponse
    {
        $this->authorizeActor('manageChannels', $business, $request);

        $account = $business->whatsappAccount;

        return response()->json([
            'data' => [
                'status' => $account?->status ?? 'disconnected',
                'phone_number' => $account?->phone_number,
                'qr_code' => $account?->qr_code,
                'connected' => ($account?->status === 'connected'),
            ],
        ]);
    }

    /**
     * Persist selected Facebook Page & linked Instagram account from Meta OAuth cache.
     */
    public function persistMetaAsset(Request $request, Business $business): JsonResponse
    {
        $this->authorizeActor('manageChannels', $business, $request);

        $validated = $request->validate([
            'page_id' => ['required', 'string'],
            'connect_instagram' => ['nullable', 'boolean'],
        ]);

        $actor = $this->resolveActor($request);
        $result = $this->metaOAuthService->persistSelectedAccount(
            $business,
            $actor,
            (string) $validated['page_id'],
            (bool) ($validated['connect_instagram'] ?? false)
        );

        if (! $result['ok']) {
            return response()->json([
                'message' => $result['message'],
            ], $result['status'] === 'conflict' ? 409 : 422);
        }

        return response()->json([
            'data' => [
                'facebook' => $business->facebookAccount()->first(),
                'instagram' => $business->instagramAccount()->first(),
                'warning' => $result['warning'] ?? null,
            ],
            'message' => $result['message'],
        ]);
    }

    /**
     * Update Comment-to-DM automation settings for Facebook, Instagram, or TikTok.
     */
    public function updateCommentSettings(Request $request, Business $business): JsonResponse
    {
        $this->authorizeActor('manageChannels', $business, $request);

        $validated = $request->validate([
            'platform' => ['required', 'in:facebook,instagram,tiktok'],
            'comment_reply_enabled' => ['required', 'boolean'],
            'comment_reply_mode' => ['nullable', 'in:fixed,ai'],
            'comment_reply_text' => ['nullable', 'string', 'max:1000'],
            'dm_message_text' => ['nullable', 'string', 'max:2000'],
            'comment_keywords' => ['nullable'],
        ]);

        $replyMode = $validated['comment_reply_mode'] ?? 'fixed';
        $keywords = null;

        if (! empty($validated['comment_keywords'])) {
            if (is_string($validated['comment_keywords'])) {
                $keywords = array_values(array_filter(array_map('trim', explode(',', $validated['comment_keywords']))));
            } elseif (is_array($validated['comment_keywords'])) {
                $keywords = array_values(array_filter(array_map('trim', $validated['comment_keywords'])));
            }
        }

        $account = match ($validated['platform']) {
            'facebook' => $business->facebookAccount,
            'instagram' => $business->instagramAccount,
            'tiktok' => $business->tiktokAccount,
        };

        if (! $account) {
            return response()->json([
                'message' => 'يرجى ربط حساب المنصة أولاً قبل ضبط إعدادات الرد على التعليقات.',
            ], 422);
        }

        $account->update([
            'comment_reply_enabled' => $validated['comment_reply_enabled'],
            'comment_reply_mode' => $replyMode,
            'comment_reply_text' => $validated['comment_reply_text'] ?? null,
            'dm_message_text' => $validated['dm_message_text'] ?? null,
            'comment_keywords' => $keywords,
        ]);

        return response()->json([
            'data' => ['account' => $account->fresh()],
            'message' => 'تم حفظ إعدادات الرد التلقائي على التعليقات بنجاح!',
        ]);
    }

    /**
     * Store a new static auto-reply rule.
     */
    public function storeAutoReplyRule(Request $request, Business $business): JsonResponse
    {
        $this->authorizeActor('manageChannels', $business, $request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:191'],
            'platform' => ['required', 'in:all,whatsapp,facebook,instagram,telegram,tiktok'],
            'trigger_type' => ['required', 'in:keyword,welcome,fallback,comment'],
            'match_type' => ['required', 'in:exact,contains,starts_with'],
            'keywords' => ['nullable', 'string'],
            'reply_text' => ['required', 'string', 'max:5000'],
            'private_dm_text' => ['nullable', 'string', 'max:5000'],
            'priority' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $keywords = ! empty($validated['keywords'])
            ? array_values(array_filter(array_map('trim', explode(',', $validated['keywords']))))
            : null;

        $rule = $business->autoReplyRules()->create([
            'name' => $validated['name'],
            'platform' => $validated['platform'],
            'trigger_type' => $validated['trigger_type'],
            'match_type' => $validated['match_type'],
            'keywords' => $keywords,
            'reply_text' => $validated['reply_text'],
            'private_dm_text' => $validated['private_dm_text'] ?? null,
            'priority' => $validated['priority'] ?? 10,
            'is_active' => true,
        ]);

        return response()->json([
            'data' => ['rule' => $rule],
            'message' => 'تم إضافة قاعدة الرد التلقائي بنجاح.',
        ], 201);
    }

    /**
     * Update an existing static auto-reply rule.
     */
    public function updateAutoReplyRule(Request $request, Business $business, AutoReplyRule $rule): JsonResponse
    {
        $this->authorizeActor('manageChannels', $business, $request);

        if ($rule->business_id !== $business->id) {
            abort(403);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:191'],
            'platform' => ['required', 'in:all,whatsapp,facebook,instagram,telegram,tiktok'],
            'trigger_type' => ['required', 'in:keyword,welcome,fallback,comment'],
            'match_type' => ['required', 'in:exact,contains,starts_with'],
            'keywords' => ['nullable', 'string'],
            'reply_text' => ['required', 'string', 'max:5000'],
            'private_dm_text' => ['nullable', 'string', 'max:5000'],
            'priority' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $keywords = ! empty($validated['keywords'])
            ? array_values(array_filter(array_map('trim', explode(',', $validated['keywords']))))
            : null;

        $rule->update([
            'name' => $validated['name'],
            'platform' => $validated['platform'],
            'trigger_type' => $validated['trigger_type'],
            'match_type' => $validated['match_type'],
            'keywords' => $keywords,
            'reply_text' => $validated['reply_text'],
            'private_dm_text' => $validated['private_dm_text'] ?? null,
            'priority' => $validated['priority'] ?? 10,
        ]);

        return response()->json([
            'data' => ['rule' => $rule->fresh()],
            'message' => 'تم تعديل قاعدة الرد التلقائي بنجاح.',
        ]);
    }

    /**
     * Toggle active state of an auto-reply rule.
     */
    public function toggleAutoReplyRule(Request $request, Business $business, AutoReplyRule $rule): JsonResponse
    {
        $this->authorizeActor('manageChannels', $business, $request);

        if ($rule->business_id !== $business->id) {
            abort(403);
        }

        $rule->update(['is_active' => ! $rule->is_active]);

        return response()->json([
            'data' => ['is_active' => (bool) $rule->is_active],
            'message' => 'تم تحديث حالة القاعدة بنجاح.',
        ]);
    }

    /**
     * Delete an auto-reply rule.
     */
    public function deleteAutoReplyRule(Request $request, Business $business, AutoReplyRule $rule): JsonResponse
    {
        $this->authorizeActor('manageChannels', $business, $request);

        if ($rule->business_id !== $business->id) {
            abort(403);
        }

        $rule->delete();

        return response()->json([
            'data' => null,
            'message' => 'تم حذف قاعدة الرد بنجاح.',
        ]);
    }

    /**
     * Return AI settings for the business.
     */
    public function showAiSettings(Request $request, Business $business): JsonResponse
    {
        $this->authorizeActor('manageChannels', $business, $request);

        $setting = BusinessAiSetting::withoutGlobalScopes()->firstOrCreate(
            ['business_id' => $business->id],
            [
                'ai_enabled' => false,
                'is_enabled' => false,
                'provider' => 'groq',
                'ai_model' => 'llama-3.3-70b-versatile',
                'model' => 'llama-3.3-70b-versatile',
                'ai_personality' => 'أنت ممثل مبيعات وخدمة عملاء ودود واحترافي لمتجر '.$business->name.'، تتحدث بلباقة وترحب بالعميل دائمًا.',
                'ai_instructions' => '',
                'system_prompt' => '',
                'working_hours_only' => false,
                'work_start_hour' => 9,
                'work_end_hour' => 18,
                'auto_reply_platforms' => ['whatsapp', 'facebook', 'instagram', 'telegram', 'tiktok'],
                'reply_delay_seconds' => 6,
                'followup_enabled' => false,
                'followup_delay_hours' => 3,
                'followup_message' => null,
            ]
        );

        return response()->json([
            'data' => ['aiSetting' => $setting],
        ]);
    }

    /**
     * Update business AI auto-reply settings (Centralized Groq only).
     */
    public function updateAiSettings(Request $request, Business $business): JsonResponse
    {
        $this->authorizeActor('manageChannels', $business, $request);

        $request->validate([
            'ai_enabled' => ['nullable', 'boolean'],
            'is_enabled' => ['nullable', 'boolean'],
            'ai_model' => ['nullable', 'string', 'max:100'],
            'model' => ['nullable', 'string', 'max:100'],
            'ai_personality' => ['nullable', 'string', 'max:1000'],
            'ai_instructions' => ['nullable', 'string', 'max:5000'],
            'system_prompt' => ['nullable', 'string', 'max:5000'],
            'working_hours_only' => ['nullable', 'boolean'],
            'work_start_hour' => ['nullable', 'integer', 'min:0', 'max:23'],
            'work_end_hour' => ['nullable', 'integer', 'min:0', 'max:23'],
            'auto_reply_platforms' => ['nullable', 'array'],
            'auto_reply_platforms.*' => ['string', 'in:whatsapp,facebook,instagram,telegram,tiktok'],
            'reply_delay_seconds' => ['nullable', 'integer', 'min:0', 'max:60'],
            'followup_enabled' => ['nullable', 'boolean'],
            'followup_delay_hours' => ['nullable', 'integer', 'min:1', 'max:20'],
            'followup_message' => ['nullable', 'string', 'max:2000'],
        ]);

        $existingSetting = BusinessAiSetting::withoutGlobalScopes()
            ->where('business_id', $business->id)
            ->first();

        $enabled = $request->has('ai_enabled') ? (bool) $request->input('ai_enabled') : (bool) $request->input('is_enabled', false);
        $model = $request->input('ai_model') ?: ($request->input('model') ?: 'llama-3.3-70b-versatile');
        $instructions = $request->input('ai_instructions') ?: ($request->input('system_prompt') ?: '');
        $followupEnabled = $request->has('followup_enabled')
            ? (bool) $request->input('followup_enabled')
            : (bool) ($existingSetting?->followup_enabled ?? false);
        $followupDelayHours = $request->has('followup_delay_hours') && $request->input('followup_delay_hours') !== null
            ? (int) $request->input('followup_delay_hours')
            : (int) ($existingSetting?->followup_delay_hours ?? 3);
        $followupMessage = $request->has('followup_message')
            ? $request->input('followup_message')
            : $existingSetting?->followup_message;

        $setting = BusinessAiSetting::withoutGlobalScopes()->updateOrCreate(
            ['business_id' => $business->id],
            [
                'ai_enabled' => $enabled,
                'is_enabled' => $enabled,
                'provider' => 'groq',
                'ai_model' => $model,
                'model' => $model,
                'ai_personality' => $request->input('ai_personality', ''),
                'ai_instructions' => $instructions,
                'system_prompt' => $instructions,
                'working_hours_only' => (bool) $request->input('working_hours_only', false),
                'work_start_hour' => (int) ($request->input('work_start_hour') ?? 9),
                'work_end_hour' => (int) ($request->input('work_end_hour') ?? 18),
                'auto_reply_platforms' => $request->has('auto_reply_platforms')
                    ? ($request->input('auto_reply_platforms') ?? [])
                    : ['whatsapp', 'facebook', 'instagram', 'telegram', 'tiktok'],
                'reply_delay_seconds' => (int) ($request->input('reply_delay_seconds') ?? 6),
                'followup_enabled' => $followupEnabled,
                'followup_delay_hours' => $followupDelayHours,
                'followup_message' => $followupMessage,
            ]
        );

        return response()->json([
            'data' => ['aiSetting' => $setting->fresh()],
            'message' => 'تم حفظ إعدادات Groq للذكاء الاصطناعي لمتجر '.$business->name.' بنجاح.',
        ]);
    }
}
