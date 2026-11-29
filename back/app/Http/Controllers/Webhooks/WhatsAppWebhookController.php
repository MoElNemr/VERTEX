<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessInboundWebhookJob;
use App\Models\Business;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WhatsAppWebhookController extends Controller
{
    /**
     * Verify Baileys webhook secret and dispatch asynchronous processing job immediately.
     */
    public function handle(Request $request, Business $business): JsonResponse
    {
        $webhookSecret = config('services.whatsapp.webhook_secret') ?: config('services.whatsapp.api_key');
        if (empty($webhookSecret)) {
            return response()->json(['error' => 'Webhook secret is not configured'], 403);
        }

        $providedSecret = $request->header('x-webhook-secret') ?: $request->header('x-api-key');
        if (empty($providedSecret) || ! hash_equals($webhookSecret, $providedSecret)) {
            return response()->json(['error' => 'Unauthorized webhook token'], 403);
        }

        ProcessInboundWebhookJob::dispatch('whatsapp', $business->id, $request->all());

        return response()->json(['status' => 'success', 'queued' => true]);
    }
}
