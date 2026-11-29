<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\Contact;
use App\Services\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * وحدة التحكم بإدارة جهات الاتصال والعملاء وتصدير البيانات
 */
class ContactController extends Controller
{
    /**
     * عرض قائمة جهات الاتصال الخاصة بالمتجر الحالي مع البحث والتصفح
     */
    public function index(Request $request): Response|RedirectResponse
    {
        $currentBusinessId = app(TenantContext::class)->id() ?? session('current_business_id');

        if (! $currentBusinessId) {
            return redirect()->route('businesses.index');
        }

        $business = Business::findOrFail($currentBusinessId);
        $this->authorizeActor('view', $business, $request);
        $search = $request->query('search');
        $platform = $request->query('platform') ?: $request->query('channel');
        $validPlatforms = ['whatsapp', 'facebook', 'instagram', 'telegram', 'tiktok'];

        $query = Contact::where('business_id', $business->id)
            ->withCount('conversations')
            ->with(['conversations' => function ($q) {
                $q->latest('last_message_at')->limit(1)->select(['id', 'contact_id', 'platform', 'status', 'last_message_at']);
            }]);

        if (! empty($search)) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('platform_sender_id', 'like', "%{$search}%");
            });
        }

        if ($platform && in_array($platform, $validPlatforms)) {
            $query->where('platform', $platform);
        }

        $contacts = $query->orderByDesc('updated_at')->paginate(20)->withQueryString();

        $platformCounts = Contact::where('business_id', $business->id)
            ->selectRaw('platform, count(*) as count')
            ->groupBy('platform')
            ->pluck('count', 'platform')
            ->toArray();

        return Inertia::render('Contacts/Index', [
            'business' => $business->only(['id', 'name']),
            'contacts' => $contacts,
            'platformCounts' => $platformCounts,
            'filters' => [
                'search' => $search,
                'platform' => $platform,
            ],
        ]);
    }

    /**
     * عرض تفاصيل جهة الاتصال ومحادثاتها
     */
    public function show(Request $request, Contact $contact): JsonResponse|RedirectResponse
    {
        $this->authorizeActor('view', $contact, $request);

        $contact->loadCount('conversations');
        $contact->load([
            'conversations' => fn ($q) => $q->latest('last_message_at')->with('latestMessage'),
        ]);

        if ($request->wantsJson()) {
            return response()->json([
                'contact' => $contact,
            ]);
        }

        return redirect()->route('contacts.index', ['contact_id' => $contact->id]);
    }

    /**
     * إنشاء جهة اتصال جديدة يدوياً للمتجر الحالي
     */
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $currentBusinessId = app(TenantContext::class)->id() ?? session('current_business_id');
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

        if ($request->wantsJson()) {
            return response()->json([
                'status' => 'success',
                'contact' => $contact,
                'message' => "تمت إضافة جهة الاتصال {$contact->name} بنجاح.",
            ]);
        }

        return redirect()->back()->with('success', "تم إضافة جهة الاتصال {$contact->name} بنجاح.");
    }

    /**
     * تحديث بيانات جهة الاتصال (الاسم، الهاتف، البريد، الملاحظات، الوسوم)
     */
    public function update(Request $request, Contact $contact): JsonResponse|RedirectResponse
    {
        $this->authorizeActor('update', $contact, $request);

        $validated = $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'tags' => ['nullable'],
        ]);

        // التعامل مع الوسوم سواء جاءت كمصفوفة أو كنص مفصول بفواصل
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

        if ($request->wantsJson()) {
            return response()->json([
                'status' => 'success',
                'contact' => $contact->fresh(),
            ]);
        }

        return back()->with('success', 'تم تحديث بيانات جهة الاتصال بنجاح.');
    }

    /**
     * تصدير جهات اتصال المتجر الحالي كملف CSV (لجميع القنوات أو لقناة محددة)
     */
    public function export(Request $request): StreamedResponse|RedirectResponse
    {
        $currentBusinessId = app(TenantContext::class)->id() ?? session('current_business_id');

        if (! $currentBusinessId) {
            return redirect()->route('businesses.index');
        }

        $business = Business::findOrFail($currentBusinessId);
        $this->authorizeActor('view', $business, $request);
        $channel = $request->query('channel') ?: $request->query('platform');
        $validChannels = ['whatsapp', 'facebook', 'instagram', 'telegram', 'tiktok'];

        $query = Contact::where('business_id', $business->id);

        if ($channel && in_array($channel, $validChannels)) {
            $query->where('platform', $channel);
            $filename = 'contacts-'.$channel.'-'.$business->id.'-'.date('Y-m-d').'.csv';
        } else {
            $channel = null;
            $filename = 'contacts-all-'.$business->id.'-'.date('Y-m-d').'.csv';
        }

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        $callback = function () use ($query) {
            $file = fopen('php://output', 'w');
            // Write UTF-8 BOM for proper Arabic display in Excel
            fwrite($file, "\xEF\xBB\xBF");

            // CSV Header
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

    /**
     * Neutralize spreadsheet formula injection characters in CSV exports.
     */
    protected function sanitizeCsvCell(mixed $value): string
    {
        $text = (string) ($value ?? '');
        if ($text !== '' && in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$text;
        }

        return $text;
    }

    /**
     * Normalize phone numbers for WhatsApp.
     */
    protected function cleanPhoneNumber(string $phone): string
    {
        $cleaned = preg_replace('/[^\d+]/', '', $phone);
        $cleaned = ltrim($cleaned, '+');

        if (str_starts_with($cleaned, '01') && strlen($cleaned) === 11) {
            $cleaned = '2'.$cleaned;
        }

        return $cleaned;
    }
}
