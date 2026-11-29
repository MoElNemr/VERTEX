<?php

namespace App\Http\Controllers;

use App\Models\AutoReplyRule;
use App\Models\Business;
use App\Models\BusinessAiSetting;
use App\Models\TiktokAccount;
use App\Services\Channels\WhatsAppChannelService;
use App\Services\MetaOAuthService;
use App\Services\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class ChannelController extends Controller
{
    /**
     * Show channels configuration page for a business.
     */
    public function index(Request $request, Business $business): Response
    {
        $this->authorizeActor('manageChannels', $business, $request);

        session(['current_business_id' => $business->id]);
        app(TenantContext::class)->set($business->id);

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
            ]
        );

        $actor = $this->resolveActor($request);
        $cachedAccounts = Cache::get(MetaOAuthService::accountsCacheKey($actor, $business->id), []);
        if (! is_array($cachedAccounts)) {
            $cachedAccounts = [];
        }

        $safeMetaAccounts = collect($cachedAccounts)->map(function ($acc) {
            return [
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
            ];
        })->all();

        return Inertia::render('Businesses/Channels', [
            'business' => $business->only(['id', 'name', 'logo']),
            'whatsapp' => $business->whatsappAccount,
            'facebook' => $business->facebookAccount,
            'instagram' => $business->instagramAccount,
            'telegram' => $business->telegramAccount,
            'tiktok' => $business->tiktokAccount,
            'autoReplyRules' => $business->autoReplyRules()->orderBy('priority')->get(),
            'aiSetting' => $aiSetting,
            'sharedApiKey' => null,
            'metaAccounts' => $safeMetaAccounts,
            'showMetaModal' => (bool) ($request->boolean('select_meta_asset') && ! empty($cachedAccounts)),
            'initialTab' => $request->query('tab', 'channels'),
        ]);
    }

    /**
     * Save / Connect Telegram Bot.
     */
    public function connectTelegram(Request $request, Business $business): RedirectResponse
    {
        $this->authorizeActor('manageChannels', $business, $request);

        $validated = $request->validate([
            'bot_token' => ['required', 'string'],
        ]);

        $token = trim($validated['bot_token']);

        // فحص صحة التوكن وجلب معلومات البوت من تليجرام
        try {
            $response = Http::timeout(10)->get("https://api.telegram.org/bot{$token}/getMe");

            if (! $response->successful() || ! $response->json('ok')) {
                return back()->withErrors(['bot_token' => 'توكن البوت غير صحيح أو غير متاح في تيليجرام.']);
            }

            $botData = $response->json('result');
            $secret = Str::random(40);

            // تفعيل الـ Webhook
            $webhookUrl = route('webhooks.telegram', ['business' => $business->id]);
            $setWebhook = Http::timeout(10)->post("https://api.telegram.org/bot{$token}/setWebhook", [
                'url' => $webhookUrl,
                'secret_token' => $secret,
            ]);

            $business->telegramAccount()->updateOrCreate(
                ['business_id' => $business->id],
                [
                    'bot_username' => $botData['username'] ?? null,
                    'bot_token' => $token,
                    'webhook_secret' => $secret,
                    'status' => 'connected',
                ]
            );

            return back()->with('success', 'تم ربط بوت تيليجرام بنجاح!');
        } catch (\Exception $e) {
            return back()->withErrors(['bot_token' => 'تعذر الاتصال بخوادم تيليجرام: '.$e->getMessage()]);
        }
    }

    /**
     * Disconnect a channel.
     */
    public function disconnect(Request $request, Business $business, string $channel): RedirectResponse
    {
        $this->authorizeActor('manageChannels', $business, $request);

        match ($channel) {
            'telegram' => $business->telegramAccount()?->delete(),
            'facebook' => $business->facebookAccount()?->delete(),
            'instagram' => $business->instagramAccount()?->delete(),
            'both', 'meta' => DB::transaction(function () use ($business) {
                $business->facebookAccount()?->delete();
                $business->instagramAccount()?->delete();
            }),
            'tiktok' => TiktokAccount::withoutGlobalScopes()->where('business_id', $business->id)->delete(),
            'whatsapp' => app(WhatsAppChannelService::class)->disconnect($business),
            default => null,
        };

        return back()->with('success', 'تم فصل القناة بنجاح.');
    }

    /**
     * Generate or request WhatsApp connection QR code.
     */
    public function generateWhatsAppQr(Request $request, Business $business): JsonResponse
    {
        $this->authorizeActor('manageChannels', $business, $request);

        $result = app(WhatsAppChannelService::class)->requestQrCode($business);

        return response()->json($result);
    }

    /**
     * Request 8-digit Pairing Code for WhatsApp connection.
     */
    public function requestWhatsAppPairingCode(Request $request, Business $business): JsonResponse
    {
        $this->authorizeActor('manageChannels', $business, $request);

        $validated = $request->validate([
            'phone_number' => ['required', 'string', 'min:8', 'max:20'],
        ]);

        $result = app(WhatsAppChannelService::class)->requestPairingCode($business, $validated['phone_number']);

        return response()->json($result);
    }

    /**
     * Check current WhatsApp connection status.
     */
    public function checkWhatsAppStatus(Request $request, Business $business): JsonResponse
    {
        $this->authorizeActor('manageChannels', $business, $request);

        $account = $business->whatsappAccount;

        return response()->json([
            'status' => $account?->status ?? 'disconnected',
            'phone_number' => $account?->phone_number,
            'connected' => ($account?->status === 'connected'),
        ]);
    }

    /**
     * Update Comment-to-DM automation settings for Facebook or Instagram.
     */
    public function updateCommentSettings(Request $request, Business $business): RedirectResponse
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

        if ($validated['platform'] === 'facebook') {
            $account = $business->facebookAccount;
            if (! $account) {
                return back()->with('error', 'يرجى ربط صفحة فيسبوك أولاً قبل ضبط إعدادات الرد على التعليقات.');
            }

            $account->update([
                'comment_reply_enabled' => $validated['comment_reply_enabled'],
                'comment_reply_mode' => $replyMode,
                'comment_reply_text' => $validated['comment_reply_text'],
                'dm_message_text' => $validated['dm_message_text'],
                'comment_keywords' => $keywords,
            ]);

            return back()->with('success', 'تم حفظ إعدادات الرد التلقائي على تعليقات فيسبوك بنجاح!');
        }

        if ($validated['platform'] === 'instagram') {
            $account = $business->instagramAccount;
            if (! $account) {
                return back()->with('error', 'يرجى ربط حساب إنستجرام أولاً قبل ضبط إعدادات الرد على التعليقات.');
            }

            $account->update([
                'comment_reply_enabled' => $validated['comment_reply_enabled'],
                'comment_reply_mode' => $replyMode,
                'comment_reply_text' => $validated['comment_reply_text'],
                'dm_message_text' => $validated['dm_message_text'],
                'comment_keywords' => $keywords,
            ]);

            return back()->with('success', 'تم حفظ إعدادات الرد التلقائي على تعليقات إنستجرام بنجاح!');
        }

        if ($validated['platform'] === 'tiktok') {
            $account = $business->tiktokAccount;
            if (! $account) {
                return back()->with('error', 'يرجى ربط حساب تيك توك أولاً قبل ضبط إعدادات الرد على التعليقات.');
            }

            $account->update([
                'comment_reply_enabled' => $validated['comment_reply_enabled'],
                'comment_reply_mode' => $replyMode,
                'comment_reply_text' => $validated['comment_reply_text'],
                'dm_message_text' => $validated['dm_message_text'],
                'comment_keywords' => $keywords,
            ]);

            return back()->with('success', 'تم حفظ إعدادات الرد التلقائي على تعليقات تيك توك بنجاح!');
        }

        return back();
    }

    /**
     * Store a new static auto-reply rule.
     */
    public function storeAutoReplyRule(Request $request, Business $business): RedirectResponse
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

        $business->autoReplyRules()->create([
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

        return back()->with('success', 'تم إضافة قاعدة الرد التلقائي بنجاح.');
    }

    /**
     * Update an existing static auto-reply rule.
     */
    public function updateAutoReplyRule(Request $request, Business $business, AutoReplyRule $rule): RedirectResponse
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

        return back()->with('success', 'تم تعديل قاعدة الرد التلقائي بنجاح.');
    }

    /**
     * Toggle auto-reply rule active state.
     */
    public function toggleAutoReplyRule(Request $request, Business $business, AutoReplyRule $rule): JsonResponse
    {
        $this->authorizeActor('manageChannels', $business, $request);

        if ($rule->business_id !== $business->id) {
            abort(403);
        }

        $rule->update(['is_active' => ! $rule->is_active]);

        return response()->json([
            'status' => 'success',
            'is_active' => $rule->is_active,
        ]);
    }

    /**
     * Delete an auto-reply rule.
     */
    public function deleteAutoReplyRule(Request $request, Business $business, AutoReplyRule $rule): RedirectResponse
    {
        $this->authorizeActor('manageChannels', $business, $request);

        if ($rule->business_id !== $business->id) {
            abort(403);
        }

        $rule->delete();

        return back()->with('success', 'تم حذف قاعدة الرد بنجاح.');
    }
}
