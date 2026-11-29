<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\BusinessAiSetting;
use App\Services\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response;

/**
 * وحدة التحكم بإعدادات المساعد الذكي للمتجر
 */
class AiSettingController extends Controller
{
    public function show(Request $request, Business $business): Response
    {
        $this->authorizeActor('manageChannels', $business, $request);

        session(['current_business_id' => $business->id]);
        app(TenantContext::class)->set($business->id);
        $request->merge(['tab' => 'ai']);

        return app(ChannelController::class)->index($request, $business);
    }

    public function update(Request $request, Business $business): RedirectResponse
    {
        $this->authorizeActor('manageChannels', $business, $request);

        session(['current_business_id' => $business->id]);
        app(TenantContext::class)->set($business->id);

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
        ]);

        $enabled = $request->has('ai_enabled') ? (bool) $request->input('ai_enabled') : (bool) $request->input('is_enabled', false);
        $model = $request->input('ai_model') ?: ($request->input('model') ?: 'llama-3.3-70b-versatile');
        $instructions = $request->input('ai_instructions') ?: ($request->input('system_prompt') ?: '');

        $dataToSave = [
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
        ];

        BusinessAiSetting::withoutGlobalScopes()->updateOrCreate(
            ['business_id' => $business->id],
            $dataToSave
        );

        return back()->with('success', 'تم حفظ إعدادات Groq للذكاء الاصطناعي لمتجر '.$business->name.' بنجاح.');
    }
}
