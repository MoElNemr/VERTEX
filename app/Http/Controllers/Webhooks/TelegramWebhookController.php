<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessInboundWebhookJob;
use App\Models\Business;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TelegramWebhookController extends Controller
{
    /**
     * Verify Telegram webhook secret token and dispatch asynchronous processing job immediately.
     */
    public function handle(Request $request, Business $business): JsonResponse
    {
        $account = $business->telegramAccount;
        if (! $account || empty($account->webhook_secret)) {
            return response()->json(['error' => 'Telegram account or webhook secret not configured'], 403);
        }

        $providedSecret = $request->header('X-Telegram-Bot-Api-Secret-Token');
        if (! $providedSecret || ! hash_equals($account->webhook_secret, $providedSecret)) {
            return response()->json(['error' => 'Unauthorized secret token'], 403);
        }

        ProcessInboundWebhookJob::dispatch('telegram', $business->id, $request->all());

        return response()->json(['status' => 'success', 'queued' => true]);
    }
}
