<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\MessageAttachment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MediaController extends Controller
{
    /**
     * Serve a private chat attachment to an authorized store owner or agent.
     */
    public function show(Request $request, MessageAttachment $attachment): StreamedResponse
    {
        $attachment->loadMissing('message');
        $conversationId = $attachment->message?->conversation_id;

        if (! $conversationId) {
            abort(404);
        }

        $conversation = Conversation::withoutGlobalScope('business')
            ->with('business')
            ->find($conversationId);

        if (! $conversation) {
            abort(404);
        }

        $this->authorizeActor('view', $conversation, $request);

        return $this->streamAttachment($attachment);
    }

    /**
     * Serve a chat attachment via a temporary signed URL for external channels (Meta / WhatsApp).
     */
    public function signed(Request $request, MessageAttachment $attachment): StreamedResponse
    {
        return $this->streamAttachment($attachment);
    }

    protected function streamAttachment(MessageAttachment $attachment): StreamedResponse
    {
        if ($attachment->is_expired || ($attachment->expires_at && $attachment->expires_at->isPast()) || empty($attachment->file_path)) {
            abort(410, 'تم حذف الوسائط تلقائياً بعد مرور 3 أيام.');
        }

        $disk = $attachment->disk ?: 'local';

        if (! Storage::disk($disk)->exists($attachment->file_path)) {
            abort(410, 'ملف الوسائط غير متوفر أو تم حذفه.');
        }

        return Storage::disk($disk)->response($attachment->file_path, $attachment->file_name);
    }
}
