<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessInboundWebhookJob;
use App\Models\Business;
use App\Models\SystemSetting;
use App\Services\Channels\MetaChannelService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class MetaWebhookController extends Controller
{
    public function __construct(
        protected MetaChannelService $metaService
    ) {}

    /**
     * Handle Meta webhook verification challenge (GET).
     */
    public function verify(Request $request, ?Business $business = null): Response
    {
        $challenge = $this->metaService->verifyWebhook($business, $request);

        if ($challenge !== null) {
            return response($challenge, 200)->header('Content-Type', 'text/plain');
        }

        return response('Forbidden', 403);
    }

    /**
     * Handle global Meta webhook verification challenge without business parameter in URL.
     */
    public function verifyGlobal(Request $request): Response
    {
        return $this->verify($request, null);
    }

    /**
     * Verify Meta webhook signature and dispatch asynchronous processing job immediately.
     */
    public function handle(Request $request, ?Business $business = null): Response|JsonResponse
    {
        $appSecret = SystemSetting::get('meta_app_secret')
            ?: config('services.meta.app_secret')
            ?: config('services.meta.client_secret');

        if (empty($appSecret)) {
            return response('Webhook secret not configured', 403);
        }

        $signatureHeader = $request->header('X-Hub-Signature-256');

        if (! $signatureHeader) {
            return response('Signature missing', 403);
        }

        $providedSignature = str_starts_with($signatureHeader, 'sha256=')
            ? substr($signatureHeader, 7)
            : $signatureHeader;

        $expectedSignature = hash_hmac('sha256', $request->getContent(), $appSecret);

        if (! hash_equals($expectedSignature, $providedSignature)) {
            return response('Invalid signature', 403);
        }

        ProcessInboundWebhookJob::dispatch('meta', $business?->id, $request->all());

        if ($request->expectsJson()) {
            return response()->json(['status' => 'success', 'queued' => true]);
        }

        return response('EVENT_RECEIVED', 200);
    }

    /**
     * Handle global incoming Meta webhook events without business parameter in URL.
     */
    public function handleGlobal(Request $request): Response|JsonResponse
    {
        return $this->handle($request, null);
    }
}
