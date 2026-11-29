<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessInboundWebhookJob;
use App\Models\Business;
use App\Services\Channels\TikTokChannelService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TikTokWebhookController extends Controller
{
    public function __construct(
        protected TikTokChannelService $tiktokService
    ) {}

    /**
     * Verify TikTok HMAC signature, answer verification challenges, and queue event processing.
     */
    public function handle(Request $request, ?Business $business = null): JsonResponse
    {
        if (! $this->tiktokService->verifySignature($request)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Invalid TikTok webhook signature.',
            ], 401);
        }

        $challenge = $request->input('challenge') ?? $request->input('data.challenge');
        if ($challenge !== null && $challenge !== '') {
            return response()->json(['challenge' => (string) $challenge]);
        }

        ProcessInboundWebhookJob::dispatch('tiktok', $business?->id, $request->all());

        return response()->json(['status' => 'success', 'queued' => true]);
    }
}
