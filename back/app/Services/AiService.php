<?php

namespace App\Services;

use App\Models\Business;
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
    public const ESCALATION_REASONS = ['angry', 'complaint', 'payment_receipt'];

    protected string $apiUrl;

    protected AiBillingService $billingService;

    public function __construct(?AiBillingService $billingService = null)
    {
        $this->apiUrl = (string) (config('services.groq.url') ?: 'https://api.groq.com/openai/v1');
        $this->billingService = $billingService ?? app(AiBillingService::class);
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

        $rawReply = $this->callGroq($history, $model, (int) $conversation->business_id);
        if ($rawReply === null) {
            return null;
        }

        return self::stripControlTags($rawReply);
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

        $rawReply = $this->callGroq($history, $model, (int) $conversation->business_id);
        if ($rawReply === null) {
            return null;
        }

        return self::stripControlTags($rawReply);
    }

    /**
     * Generate a raw auto-reply (preserving internal control tags such as <order_json> and <escalate />)
     * for pipeline processors like AutoReplyService::dispatchBotReply().
     */
    public function autoReplyRaw(Conversation $conversation, BusinessAiSetting $setting, ?string $inboundMessage = null): ?string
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

        return $this->callGroq($history, $model, (int) $conversation->business_id);
    }

    /**
     * Generate an auto-reply for an inbound message using the latest 15 messages without duplicating trailing customer messages.
     */
    public function autoReply(Conversation $conversation, BusinessAiSetting $setting, ?string $inboundMessage = null): ?string
    {
        $rawReply = $this->autoReplyRaw($conversation, $setting, $inboundMessage);
        if ($rawReply === null) {
            return null;
        }

        return self::stripControlTags($rawReply);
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
    public function generateCommentReply(string $commentText, ?string $commenterName, string $platform, ?BusinessAiSetting $setting = null, ?int $tenantId = null): ?string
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
        $effectiveTenantId = $tenantId ?? ($setting?->business_id ? (int) $setting->business_id : null);

        return $this->callGroq($messages, $model, $effectiveTenantId);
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
            $system .= "\n\n".$this->buildOrderCaptureInstruction();
            $system .= "\n\n".$this->buildEscalationInstruction();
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

    /**
     * Instruction appended to the AI system prompt for structured order capture.
     */
    protected function buildOrderCaptureInstruction(): string
    {
        return "التقاط الطلبات التلقائي:\n"
            ."عندما يزودك العميل ببيانات طلب واضحة (مثل: الاسم أو رقم الهاتف أو العنوان أو المنتج المطلوب والكمية)، أكد له تفاصيل الطلب بلباقة ثم أضف في نهاية ردك مباشرة كتلة JSON مخفية بالصيغة التالية فقط (لن تظهر للعميل):\n"
            ."<order_json>{\"customer_name\":\"الاسم\",\"customer_phone\":\"الهاتف\",\"governorate\":\"المحافظة\",\"address\":\"العنوان\",\"items\":[{\"name\":\"اسم المنتج\",\"quantity\":1,\"price\":0}],\"total_amount\":0,\"currency\":\"EGP\",\"notes\":\"ملاحظات اختيارية\"}</order_json>\n"
            .'لا تذكر أبداً وسم <order_json> في نص الرد للعميل، ولا تضفه إلا إذا أعطى العميل بيانات طلب حقيقية.';
    }

    /**
     * Instruction appended to the AI system prompt for smart human escalation.
     */
    protected function buildEscalationInstruction(): string
    {
        return "التصعيد الذكي للدعم البشري:\n"
            ."إذا كان العميل غاضباً أو منزعجاً بشدة، أو يقدم شكوى رسمية/مشكلة في طلب، أو يرسل إيصال دفع/تحويل بنكي أو فودافون كاش يحتاج مراجعة، أجب باعتذار لطيف ومطمئن وأخبره أن أحد ممثلي خدمة العملاء سيتابع معه حالاً، ثم أضف في نهاية ردك مباشرة الوسم المخفي التالي (لن يظهر للعميل):\n"
            ."<escalate reason=\"angry|complaint|payment_receipt\" />\n"
            ."اختر سبباً واحداً فقط من: angry (عميل غاضب)، complaint (شكوى)، payment_receipt (إيصال دفع أو تحويل).\n"
            .'لا تذكر أبداً وسم <escalate> في نص الرد للعميل، ولا تضفه إلا عند وجود حالة تصعيد حقيقية.';
    }

    /**
     * Strip all internal AI control tags (<order_json> and <escalate>) from a reply.
     */
    public static function stripControlTags(string $rawReply): string
    {
        $clean = self::extractOrderFromReply($rawReply)['clean_reply'];

        return self::extractEscalationFromReply($clean)['clean_reply'];
    }

    /**
     * Extract and ALWAYS strip any <escalate ... /> tag (including malformed/unclosed ones)
     * from an AI reply without throwing exceptions.
     *
     * @return array{clean_reply: string, escalate: bool, reason: ?string}
     */
    public static function extractEscalationFromReply(string $reply): array
    {
        $escalate = false;
        $reason = null;

        if (preg_match('/<escalate\b([^>]*)\/?>(?:<\/escalate>)?/is', $reply, $matches) === 1) {
            $escalate = true;
            $attributes = $matches[1] ?? '';
            $rawReason = null;

            if (preg_match('/reason\s*=\s*["\']?([a-z_]+)["\']?/i', $attributes, $reasonMatches) === 1) {
                $rawReason = strtolower(trim($reasonMatches[1]));
            }

            $reason = in_array($rawReason, self::ESCALATION_REASONS, true)
                ? $rawReason
                : 'complaint';
        } elseif (preg_match('/<escalate\b/is', $reply) === 1) {
            $escalate = true;
            $reason = 'complaint';
        }

        // Always strip complete tags first, then any malformed/unclosed trailing <escalate tag.
        $cleanReply = (string) preg_replace('/<escalate\b[^>]*>.*?<\/escalate>/is', '', $reply);
        $cleanReply = (string) preg_replace('/<escalate\b[^>]*\/?>/is', '', $cleanReply);
        $cleanReply = (string) preg_replace('/<escalate\b.*$/is', '', $cleanReply);
        $cleanReply = trim((string) preg_replace('/[ \t]{2,}/', ' ', $cleanReply));

        return [
            'clean_reply' => $cleanReply,
            'escalate' => $escalate,
            'reason' => $reason,
        ];
    }

    /**
     * Extract and ALWAYS strip any <order_json>...</order_json> block (including malformed/unclosed ones)
     * from an AI reply without throwing exceptions.
     *
     * @return array{clean_reply: string, order: ?array<string, mixed>}
     */
    public static function extractOrderFromReply(string $rawReply): array
    {
        $order = null;

        if (preg_match('/<order_json>(.*?)<\/order_json>/is', $rawReply, $matches) === 1) {
            $jsonPayload = trim($matches[1]);
            $decoded = json_decode($jsonPayload, true);

            if (is_array($decoded) && json_last_error() === JSON_ERROR_NONE) {
                $order = self::normalizeExtractedOrder($decoded);
            }
        }

        // Always strip complete blocks first, then any malformed/unclosed trailing <order_json> tag.
        $cleanReply = (string) preg_replace('/<order_json>.*?<\/order_json>/is', '', $rawReply);
        $cleanReply = (string) preg_replace('/<order_json>.*$/is', '', $cleanReply);
        $cleanReply = trim((string) preg_replace('/[ \t]{2,}/', ' ', $cleanReply));

        return [
            'clean_reply' => $cleanReply,
            'order' => $order,
        ];
    }

    /**
     * Validate and normalize extracted order data.
     *
     * @param  array<string, mixed>  $decoded
     * @return array<string, mixed>|null
     */
    protected static function normalizeExtractedOrder(array $decoded): ?array
    {
        $customerName = trim((string) ($decoded['customer_name'] ?? ''));
        $customerPhone = trim((string) ($decoded['customer_phone'] ?? ''));
        $governorate = trim((string) ($decoded['governorate'] ?? ''));
        $address = trim((string) ($decoded['address'] ?? ''));
        $notes = trim((string) ($decoded['notes'] ?? ''));
        $currency = trim((string) ($decoded['currency'] ?? 'EGP')) ?: 'EGP';

        $normalizedItems = [];
        $rawItems = $decoded['items'] ?? [];
        if (is_array($rawItems)) {
            foreach ($rawItems as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $itemName = trim((string) ($item['name'] ?? ''));
                if ($itemName === '') {
                    continue;
                }
                $quantity = max(1, (int) ($item['quantity'] ?? 1));
                $price = isset($item['price']) && is_numeric($item['price'])
                    ? max(0.0, (float) $item['price'])
                    : 0.0;

                $normalizedItem = [
                    'name' => $itemName,
                    'quantity' => $quantity,
                    'price' => round($price, 2),
                ];

                if (! empty($item['variant'])) {
                    $normalizedItem['variant'] = trim((string) $item['variant']);
                }

                $normalizedItems[] = $normalizedItem;
            }
        }

        $hasItems = $normalizedItems !== [];
        $hasContact = $customerName !== '' && $customerPhone !== '';

        if (! $hasItems && ! $hasContact) {
            return null;
        }

        $computedTotal = 0.0;
        foreach ($normalizedItems as $item) {
            $computedTotal += $item['quantity'] * $item['price'];
        }

        $totalAmount = isset($decoded['total_amount']) && is_numeric($decoded['total_amount']) && (float) $decoded['total_amount'] > 0
            ? round((float) $decoded['total_amount'], 2)
            : round($computedTotal, 2);

        return [
            'customer_name' => $customerName,
            'customer_phone' => $customerPhone !== '' ? $customerPhone : null,
            'governorate' => $governorate !== '' ? $governorate : null,
            'address' => $address !== '' ? $address : null,
            'items' => $normalizedItems,
            'total_amount' => $totalAmount,
            'currency' => mb_substr($currency, 0, 10),
            'notes' => $notes !== '' ? $notes : null,
        ];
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
    public function callGroq(array $messages, string $model = 'llama-3.3-70b-versatile', ?int $tenantId = null): ?string
    {
        if ($tenantId !== null) {
            $tenant = Business::withoutGlobalScopes()->find($tenantId);
            if ($tenant && ! $this->billingService->preFlightCheck($tenant)) {
                return null;
            }
        }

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
                $content = $response->json('choices.0.message.content');

                if ($tenantId !== null && $content !== null) {
                    $promptTokens = max(0, (int) $response->json('usage.prompt_tokens', 0));
                    $completionTokens = max(0, (int) $response->json('usage.completion_tokens', 0));
                    $this->billingService->deductAndLog($tenantId, $resolvedModel, $promptTokens, $completionTokens);
                }

                return $content;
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
