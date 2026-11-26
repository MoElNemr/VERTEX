<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Services\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BusinessController extends Controller
{
    /**
     * Display a listing of the user's businesses.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();

        $businesses = $user->businesses()
            ->with([
                'whatsappAccount:business_id,phone_number,status',
                'facebookAccount:business_id,page_name,status',
                'instagramAccount:business_id,username,status',
                'telegramAccount:business_id,bot_username,status',
                'tiktokAccount:business_id,username,display_name,status',
            ])
            ->withCount(['conversations', 'teamMembers'])
            ->latest()
            ->get();

        return Inertia::render('Businesses/Index', [
            'businesses' => $businesses,
            'canCreateBusiness' => $user->canCreateBusiness(),
            'currentSubscription' => $user->activeSubscription()->with('plan')->first(),
        ]);
    }

    /**
     * Store a newly created business in storage.
     */
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (! $user->canCreateBusiness()) {
            return back()->withErrors([
                'name' => 'لقد وصلت للحد الأقصى لعدد البيزنسس المسموح بها في باقتك الحالية. يرجى الترقية للمتابعة.',
            ]);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $business = $user->businesses()->create($validated);

        // تعيين البيزنس الجديد كالبيزنس النشط تلقائياً
        session(['current_business_id' => $business->id]);
        app(TenantContext::class)->set($business->id);

        return redirect()->route('businesses.index')->with('success', 'تم إنشاء البيزنس بنجاح');
    }

    /**
     * Switch current active business.
     */
    public function switch(Request $request, Business $business): RedirectResponse
    {
        $this->authorizeActor('view', $business, $request);

        session(['current_business_id' => $business->id]);
        app(TenantContext::class)->set($business->id);

        if ($request->user('web') && (bool) $request->user('web')->is_super_admin) {
            return redirect()->route('dashboard')->with('success', "تم التحويل إلى متجر {$business->name}");
        }

        $previousUrl = url()->previous();
        if ($previousUrl && str_contains($previousUrl, '/businesses/') && str_contains($previousUrl, '/channels')) {
            return redirect()->route('channels.index', $business->id);
        }

        return back();
    }
}
