<?php

namespace App\Services;

use App\Models\BusinessAiSetting;
use App\Models\Conversation;
use App\Models\Product;
use App\Models\SystemSetting;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * خدمة التفاعل مع الذكاء الاصطناعي عبر GROQ Cloud API مركزياً
 */
class AiService
{
    protected string $apiUrl;

    public function __construct()
    {
        $this->apiUrl = (string) (config('services.groq.url') ?: 'https://api.groq.com/openai/v1');
    }

    /**
     * Generate a suggested reply for the agent using the latest 15 messages.
     */
    public function suggestReply(Conversation $conversation, BusinessAiSetting $setting): ?string
    {
        $messages = $conversation->messages()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(15)
            ->get()
            ->reverse()
            ->values();

        $history = $this->buildHistory($messages, $setting, (int) $conversation->business_id, true);
        $history[] = ['role' => 'user', 'content' => 'اقترح ردًا مناسبًا للوكيل للرسالة الأخيرة من العميل. أجب بالرد فقط دون شرح.'];

        $model = $setting->ai_model ?: SystemSetting::get('groq_model', 'llama-3.3-70b-versatile');

        return $this->callGroq($history, $model);
    }

    /**
     * Summarize a conversation (capped to the latest 60 messages to avoid token overflow).
     */
    public function summarize(Conversation $conversation, BusinessAiSetting $setting): ?string
    {
        $messages = $conversation->messages()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(60)
            ->get()
            ->reverse()
            ->values();

        $history = $this->buildHistory($messages, $setting);
        $history[] = ['role' => 'user', 'content' => 'لخص هذه المحادثة في فقرة قصيرة تشمل المشكلة والحل المقترح.'];

        $model = $setting->ai_model ?: SystemSetting::get('groq_model', 'llama-3.3-70b-versatile');

        return $this->callGroq($history, $model);
    }

    /**
     * Generate an auto-reply for an inbound message using the latest 15 messages without duplicating trailing customer messages.
     */
    public function autoReply(Conversation $conversation, BusinessAiSetting $setting, ?string $inboundMessage = null): ?string
    {
        $messages = $conversation->messages()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(15)
            ->get()
            ->reverse()
            ->values();

        $history = $this->buildHistory($messages, $setting, (int) $conversation->business_id, true);

        $trimmedInbound = trim((string) ($inboundMessage ?? ''));
        if ($trimmedInbound !== '' && ! $this->trailingMessagesCoverInbound($messages, $trimmedInbound)) {
            $history[] = ['role' => 'user', 'content' => $trimmedInbound];
        }

        $model = $setting->ai_model ?: SystemSetting::get('groq_model', 'llama-3.3-70b-versatile');

        return $this->callGroq($history, $model);
    }

    /**
     * Transcribe a stored voice note or audio file using Groq Whisper (whisper-large-v3-turbo).
     */
    public function transcribeAudio(string $filePath, string $disk = 'local'): ?string
    {
        $resolvedKey = $this->resolveCentralGroqKey();
        if ($resolvedKey === null) {
            return null;
        }

        try {
            $contents = Storage::disk($disk)->exists($filePath)
                ? Storage::disk($disk)->get($filePath)
                : (is_file($filePath) ? file_get_contents($filePath) : null);

            if ($contents === null || $contents === false || $contents === '') {
                Log::warning('Audio transcription skipped: file missing or empty.', ['file_path' => $filePath]);

                return null;
            }

            $response = Http::withToken($resolvedKey)
                ->timeout(30)
                ->attach('file', $contents, basename($filePath) ?: 'voice_note.ogg')
                ->post(rtrim($this->apiUrl, '/').'/audio/transcriptions', [
                    'model' => 'whisper-large-v3-turbo',
                ]);

            if ($response->successful()) {
                $text = trim((string) $response->json('text', ''));

                return $text !== '' ? $text : null;
            }

            Log::warning('Groq Whisper transcription error: '.$response->body());
        } catch (\Throwable $e) {
            Log::error('Groq Whisper service error: '.$e->getMessage());
        }

        return null;
    }

    /**
     * Generate an AI reply for an inbound comment on social media (Meta / TikTok).
     */
    public function generateCommentReply(string $commentText, ?string $commenterName, string $platform, ?BusinessAiSetting $setting = null): ?string
    {
        $systemPrompt = "أنت مساعد ذكي ومحترف لخدمة عملاء متجر عبر الإنترنت. مهمتك الرد على تعليق العميل على منصة {$platform} بلباقة، احترافية، وود.\n";
        if ($setting && $setting->ai_personality) {
            $systemPrompt .= "نبرة المتجر: {$setting->ai_personality}\n";
        }
        if ($setting && $setting->ai_instructions) {
            $systemPrompt .= "تعليمات المتجر: {$setting->ai_instructions}\n";
        }
        $systemPrompt .= "القواعد:\n1. اجعل الرد جذاباً ومختصراً (جملة أو جملتين كحد أقصى).\n2. إذا كان التعليق يسأل عن السعر أو تفاصيل الشراء، رحب به وأخبره أنه تم أو يمكنه التواصل عبر الرسائل الخاصة (DM) للتفاصيل الكاملة.\n3. أجب بنص الرد فقط دون مقدمات أو شرح.";

        $userPrompt = 'اسم المعلق: '.($commenterName ?: 'العميل')."\nنص التعليق: \"{$commentText}\"";

        $messages = [
            ['role' => 'system', 'content' => $systemPrompt],
            ['role' => 'user', 'content' => $userPrompt],
        ];

        $model = $setting?->ai_model ?: SystemSetting::get('groq_model', 'llama-3.3-70b-versatile');

        return $this->callGroq($messages, $model);
    }

    protected function buildHistory(
        Collection $messages,
        BusinessAiSetting $setting,
        ?int $businessId = null,
        bool $includeCatalog = false
    ): array {
        $system = $setting->ai_personality ?: 'أنت مساعد دعم عملاء مفيد ومهذب.';
        if ($setting->ai_instructions) {
            $system .= "\n".$setting->ai_instructions;
        }

        if ($includeCatalog && $businessId) {
            $catalogPrompt = $this->buildProductCatalogPrompt($businessId);
            if ($catalogPrompt !== null) {
                $system .= "\n\n".$catalogPrompt;
            }
        }

        $history = [['role' => 'system', 'content' => $system]];
        foreach ($messages as $msg) {
            $content = (string) $msg->body;
            $transcript = $msg->metadata['transcript'] ?? null;
            if ($msg->type === 'audio' && is_string($transcript) && trim($transcript) !== '') {
                $content = trim($transcript);
            }

            $history[] = [
                'role' => in_array($msg->sender_type, ['agent', 'bot'], true) ? 'assistant' : 'user',
                'content' => $content,
            ];
        }

        return $history;
    }

    /**
     * Build a compact product catalog prompt containing only active in-stock products (capped at 100 items).
     */
    protected function buildProductCatalogPrompt(int $businessId): ?string
    {
        $products = Product::withoutGlobalScope('business')
            ->where('business_id', $businessId)
            ->activeInStock()
            ->orderBy('id')
            ->limit(100)
            ->get(['id', 'name', 'price', 'currency', 'variants', 'stock_quantity']);

        if ($products->isEmpty()) {
            return null;
        }

        $catalogPayload = $products->map(function (Product $product): array {
            $item = [
                'id' => $product->id,
                'name' => $product->name,
                'price' => (float) $product->price,
                'currency' => $product->currency ?: 'EGP',
                'stock' => (int) $product->stock_quantity,
            ];

            if (! empty($product->variants)) {
                $item['variants'] = $product->variants;
            }

            return $item;
        })->values()->all();

        $json = json_encode($catalogPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return "كتالوج المنتجات المتاحة حالياً في المخزون (استخدم هذه الأسعار والكميات فقط ولا تخترع أو تخمن منتجات غير موجودة أو أسعار غير مدرجة):\n"
            ."قواعد صارمة:\n"
            ."1. اعتمد فقط على الأسعار والكميات والخيارات المذكورة في الكتالوج أدناه.\n"
            ."2. إذا سأل العميل عن منتج غير موجود في الكتالوج أو غير متوفر، أخبره بلباقة أنه غير متوفر حالياً.\n"
            ."3. لا تعد بخصومات أو منتجات أو مقاسات/ألوان غير مذكورة.\n"
            ."الكتالوج (JSON):\n".$json;
    }

    protected function trailingMessagesCoverInbound(Collection $messages, string $trimmedInbound): bool
    {
        if ($messages->isEmpty()) {
            return false;
        }

        $trailingTexts = [];
        for ($i = $messages->count() - 1; $i >= 0; $i--) {
            $msg = $messages->get($i);
            if ($msg->sender_type !== 'contact') {
                break;
            }

            $text = $msg->type === 'audio' && ! empty($msg->metadata['transcript'])
                ? trim((string) $msg->metadata['transcript'])
                : trim((string) $msg->body);

            if ($text !== '') {
                array_unshift($trailingTexts, $text);
            }
        }

        if ($trailingTexts === []) {
            return false;
        }

        if (end($trailingTexts) === $trimmedInbound) {
            return true;
        }

        return implode("\n", $trailingTexts) === $trimmedInbound;
    }

    /**
     * Map legacy/deprecated model identifiers to active Groq models.
     */
    protected function mapModel(string $model): string
    {
        $map = [
            'gpt-4o-mini' => 'llama-3.3-70b-versatile',
            'gpt-4o' => 'llama-3.3-70b-versatile',
            'gpt-4-turbo' => 'llama-3.3-70b-versatile',
            'claude-3-5-sonnet' => 'llama-3.3-70b-versatile',
            'gemini-1.5-flash' => 'llama-3.1-8b-instant',
            'mixtral-8x7b-32768' => 'llama-3.3-70b-versatile',
            'gemma2-9b-it' => 'llama-3.1-8b-instant',
        ];

        return $map[$model] ?? $model;
    }

    /**
     * Call Groq Cloud API directly using the centralized Super Admin configuration.
     */
    public function callGroq(array $messages, string $model = 'llama-3.3-70b-versatile'): ?string
    {
        $resolvedKey = $this->resolveCentralGroqKey();
        if ($resolvedKey === null) {
            return null;
        }

        $resolvedModel = $this->mapModel($model ?: (string) SystemSetting::get('groq_model', 'llama-3.3-70b-versatile'));

        try {
            $response = Http::withToken($resolvedKey)
                ->timeout(30)
                ->post(rtrim($this->apiUrl, '/').'/chat/completions', [
                    'model' => $resolvedModel,
                    'messages' => $messages,
                    'max_tokens' => 500,
                    'temperature' => 0.7,
                ]);

            if ($response->successful()) {
                return $response->json('choices.0.message.content');
            }

            Log::warning('Groq API error: '.$response->body());
        } catch (\Throwable $e) {
            Log::error('Groq service error: '.$e->getMessage());
        }

        return null;
    }

    protected function resolveCentralGroqKey(): ?string
    {
        if (! filter_var(SystemSetting::get('groq_enabled', true), FILTER_VALIDATE_BOOLEAN)) {
            Log::info('AI request skipped: Groq AI is disabled globally in Super Admin settings.');

            return null;
        }

        $resolvedKey = trim((string) (SystemSetting::get('groq_api_key') ?: config('services.groq.key', '')));
        if ($resolvedKey === '') {
            Log::warning('AI request blocked: No GROQ API key configured in Super Admin settings.');

            return null;
        }

        return $resolvedKey;
    }
}
