<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessInboundWebhookJob;
use App\Models\Business;
use App\Services\MediaStorageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class WhatsAppWebhookController extends Controller
{
    /**
     * Verify Baileys webhook secret and dispatch asynchronous processing job immediately.
     */
    public function handle(Request $request, Business $business): JsonResponse
    {
        if ($errorResponse = $this->verifyWebhookSecret($request)) {
            return $errorResponse;
        }

        ProcessInboundWebhookJob::dispatch('whatsapp', $business->id, $request->all());

        return response()->json(['status' => 'success', 'queued' => true]);
    }

    /**
     * Ingest raw binary or multipart WhatsApp inbound media and return a staged cache reference.
     */
    public function ingestMedia(Request $request, Business $business, MediaStorageService $mediaStorage): JsonResponse
    {
        if ($errorResponse = $this->verifyWebhookSecret($request)) {
            return $errorResponse;
        }

        $storedMedia = null;

        if ($request->hasFile('file')) {
            $file = $request->file('file');
            if (! $file || ! $file->isValid()) {
                return response()->json(['error' => 'Invalid uploaded media file'], 422);
            }

            try {
                $storedMedia = $mediaStorage->storeFromUpload($file, (int) $business->id);
            } catch (InvalidArgumentException $e) {
                return response()->json(['error' => $e->getMessage()], 422);
            }
        } else {
            $binary = (string) $request->getContent();
            $size = strlen($binary);

            if ($size === 0 || $size > MediaStorageService::MAX_BYTES) {
                return response()->json(['error' => 'Media payload is empty or exceeds 15MB limit'], 422);
            }

            $mime = (string) ($request->header('X-Media-Mime') ?: $request->header('Content-Type', 'application/octet-stream'));
            $rawFilename = (string) $request->header('X-File-Name', '');
            $filename = $rawFilename !== '' ? urldecode($rawFilename) : null;

            $storedMedia = $mediaStorage->storeFromBinary($binary, $mime, (int) $business->id, $filename);
        }

        if ($storedMedia === null) {
            return response()->json(['error' => 'Invalid or unsupported media payload'], 422);
        }

        $mediaRef = $mediaStorage->stageInboundMedia($storedMedia, (int) $business->id);

        return response()->json([
            'status' => 'stored',
            'media_ref' => $mediaRef,
            'file_type' => $storedMedia['file_type'],
            'mime_type' => $storedMedia['mime_type'],
            'file_size' => $storedMedia['file_size'],
            'file_name' => $storedMedia['file_name'],
        ], 201);
    }

    /**
     * Validate Baileys webhook shared secret via constant-time comparison.
     */
    private function verifyWebhookSecret(Request $request): ?JsonResponse
    {
        $webhookSecret = config('services.whatsapp.webhook_secret') ?: config('services.whatsapp.api_key');
        if (empty($webhookSecret)) {
            return response()->json(['error' => 'Webhook secret is not configured'], 403);
        }

        $providedSecret = $request->header('x-webhook-secret') ?: $request->header('x-api-key');
        if (empty($providedSecret) || ! hash_equals((string) $webhookSecret, (string) $providedSecret)) {
            return response()->json(['error' => 'Unauthorized webhook token'], 403);
        }

        return null;
    }
}
