<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\Contact;
use App\Services\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ContactController extends Controller
{
    /**
     * List paginated contacts for the active business with search and platform filtering.
     */
    public function index(Request $request): JsonResponse
    {
        $currentBusinessId = app(TenantContext::class)->id();
        if (! $currentBusinessId) {
            return response()->json(['message' => 'لا يوجد متجر نشط حالياً.'], 404);
        }

        $business = Business::findOrFail($currentBusinessId);
        $this->authorizeActor('view', $business, $request);

        $search = $request->query('search');
        $platform = $request->query('platform') ?: $request->query('channel');
        $validPlatforms = ['whatsapp', 'facebook', 'instagram', 'telegram', 'tiktok'];

        $query = Contact::where('business_id', $business->id)
            ->withCount('conversations')
            ->with(['conversations' => function ($q): void {
                $q->latest('last_message_at')->limit(1)->select(['id', 'contact_id', 'platform', 'status', 'last_message_at']);
            }]);

        if (! empty($search)) {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('platform_sender_id', 'like', "%{$search}%");
            });
        }

        if ($platform && in_array($platform, $validPlatforms, true)) {
            $query->where('platform', $platform);
        }

        $contacts = $query->orderByDesc('updated_at')->paginate(20)->withQueryString();

        $platformCounts = Contact::where('business_id', $business->id)
            ->selectRaw('platform, count(*) as count')
            ->groupBy('platform')
            ->pluck('count', 'platform')
            ->toArray();

        return JsonResource::collection($contacts)
            ->additional([
                'business' => $business->only(['id', 'name']),
                'platformCounts' => $platformCounts,
                'filters' => [
                    'search' => $search,
                    'platform' => $platform,
                ],
            ])
            ->response();
    }

    /**
     * Show contact details with conversation history.
     */
    public function show(Request $request, Contact $contact): JsonResponse
    {
        $this->authorizeActor('view', $contact, $request);

        $contact->loadCount('conversations');
        $contact->load([
            'conversations' => fn ($q) => $q->latest('last_message_at')->with('latestMessage'),
        ]);

        return response()->json([
            'data' => [
                'contact' => $contact,
            ],
        ]);
    }

    /**
     * Create a manual contact for the active business.
     */
    public function store(Request $request): JsonResponse
    {
        $currentBusinessId = app(TenantContext::class)->id();
        if (! $currentBusinessId) {
            abort(403, 'لم يتم تحديد متجر نشط.');
        }

        $business = Business::findOrFail($currentBusinessId);
        $this->authorizeActor('view', $business, $request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'platform' => ['required', 'in:whatsapp,facebook,instagram,telegram,tiktok'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:255'],
            'platform_sender_id' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'tags' => ['nullable'],
        ]);

        $tags = $validated['tags'] ?? [];
        if (is_string($tags)) {
            $tags = array_values(array_filter(array_map('trim', explode(',', $tags))));
        }

        $senderId = $validated['platform_sender_id'] ?? null;
        if (empty($senderId)) {
            if ($validated['platform'] === 'whatsapp' && ! empty($validated['phone'])) {
                $senderId = $this->cleanPhoneNumber($validated['phone']);
            } elseif (! empty($validated['email'])) {
                $senderId = $validated['email'];
            } else {
                $senderId = 'contact_'.uniqid();
            }
        }

        $contact = Contact::withoutGlobalScopes()->create([
            'business_id' => $currentBusinessId,
            'name' => $validated['name'],
            'platform' => $validated['platform'],
            'platform_sender_id' => $senderId,
            'phone' => ! empty($validated['phone']) ? $this->cleanPhoneNumber($validated['phone']) : null,
            'email' => $validated['email'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'tags' => ! empty($tags) ? array_values(array_unique($tags)) : null,
        ]);

        return response()->json([
            'data' => ['contact' => $contact],
            'message' => "تمت إضافة جهة الاتصال {$contact->name} بنجاح.",
        ], 201);
    }

    /**
     * Update an existing contact.
     */
    public function update(Request $request, Contact $contact): JsonResponse
    {
        $this->authorizeActor('update', $contact, $request);

        $validated = $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'tags' => ['nullable'],
        ]);

        $tags = $validated['tags'] ?? [];
        if (is_string($tags)) {
            $tags = array_values(array_filter(array_map('trim', explode(',', $tags))));
        }

        $contact->update([
            'name' => $validated['name'] ?? $contact->name,
            'phone' => $validated['phone'] ?? $contact->phone,
            'email' => $validated['email'] ?? $contact->email,
            'notes' => $validated['notes'] ?? $contact->notes,
            'tags' => $tags,
        ]);

        return response()->json([
            'data' => ['contact' => $contact->fresh()],
            'message' => 'تم تحديث بيانات جهة الاتصال بنجاح.',
        ]);
    }

    /**
     * Stream formula-safe CSV export of contacts.
     */
    public function export(Request $request): StreamedResponse|JsonResponse
    {
        $currentBusinessId = app(TenantContext::class)->id();
        if (! $currentBusinessId) {
            return response()->json(['message' => 'لا يوجد متجر نشط حالياً.'], 404);
        }

        $business = Business::findOrFail($currentBusinessId);
        $this->authorizeActor('view', $business, $request);

        $channel = $request->query('channel') ?: $request->query('platform');
        $validChannels = ['whatsapp', 'facebook', 'instagram', 'telegram', 'tiktok'];

        $query = Contact::where('business_id', $business->id);

        if ($channel && in_array($channel, $validChannels, true)) {
            $query->where('platform', $channel);
            $filename = 'contacts-'.$channel.'-'.$business->id.'-'.date('Y-m-d').'.csv';
        } else {
            $filename = 'contacts-all-'.$business->id.'-'.date('Y-m-d').'.csv';
        }

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        $callback = function () use ($query): void {
            $file = fopen('php://output', 'w');
            fwrite($file, "\xEF\xBB\xBF");

            fputcsv($file, [
                'ID',
                'الاسم',
                'رقم الهاتف',
                'البريد الإلكتروني',
                'المنصة',
                'معرف المنصة',
                'الوسوم',
                'الملاحظات',
                'تاريخ الإنشاء',
            ]);

            $query->orderBy('id')->chunk(200, function ($contacts) use ($file): void {
                foreach ($contacts as $contact) {
                    fputcsv($file, [
                        $contact->id,
                        $this->sanitizeCsvCell($contact->name),
                        $this->sanitizeCsvCell($contact->phone),
                        $this->sanitizeCsvCell($contact->email),
                        $this->sanitizeCsvCell($contact->platform),
                        $this->sanitizeCsvCell($contact->platform_sender_id),
                        $this->sanitizeCsvCell(is_array($contact->tags) ? implode(', ', $contact->tags) : ''),
                        $this->sanitizeCsvCell($contact->notes),
                        $this->sanitizeCsvCell($contact->created_at?->format('Y-m-d H:i') ?? ''),
                    ]);
                }
            });

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    protected function sanitizeCsvCell(mixed $value): string
    {
        $text = (string) ($value ?? '');
        if ($text !== '' && in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$text;
        }

        return $text;
    }

    protected function cleanPhoneNumber(string $phone): string
    {
        $cleaned = preg_replace('/[^\d+]/', '', $phone);
        $cleaned = ltrim((string) $cleaned, '+');

        if (str_starts_with($cleaned, '01') && strlen($cleaned) === 11) {
            $cleaned = '2'.$cleaned;
        }

        return $cleaned;
    }
}
