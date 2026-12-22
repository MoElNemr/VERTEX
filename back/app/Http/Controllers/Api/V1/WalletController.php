<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AiUsageLog;
use App\Models\WalletTopupRequest;
use App\Models\WalletTransaction;
use App\Services\FawryService;
use App\Services\WalletService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class WalletController extends Controller
{
    public function __construct(
        protected WalletService $walletService,
        protected FawryService $fawryService
    ) {}

    /**
     * Return owner wallet balance, immutable ledger, top-up requests, AI usage logs, and gateway info.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user()->fresh();
        $businessIds = $user->businesses()->pluck('id');

        $ledger = WalletTransaction::where('user_id', $user->id)
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $topupRequests = WalletTopupRequest::where('user_id', $user->id)
            ->orderByDesc('id')
            ->limit(30)
            ->get();

        $aiUsageLogs = $businessIds->isEmpty()
            ? []
            : AiUsageLog::whereIn('tenant_id', $businessIds)
                ->orderByDesc('id')
                ->limit(30)
                ->get();

        $fawryConfig = $this->fawryService->getConfig();

        return response()->json([
            'data' => [
                'wallet' => [
                    'balance' => round((float) $user->wallet_balance, 4),
                    'free_ai_balance' => round((float) $user->free_ai_balance, 4),
                    'total_ai_available' => $user->totalAiAvailable(),
                    'currency' => 'EGP',
                ],
                'ledger' => $ledger,
                'topupRequests' => $topupRequests,
                'aiUsageLogs' => $aiUsageLogs,
                'gateways' => [
                    'fawry' => [
                        'merchant_code' => $fawryConfig['merchant_code'],
                        'mode' => $fawryConfig['mode'],
                    ],
                    ...$this->walletService->getManualGatewaySettings(),
                ],
            ],
        ]);
    }

    /**
     * Initiate an automated Fawry charge to top up the owner's wallet.
     */
    public function topupFawry(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:10', 'max:250000'],
        ], [
            'amount.min' => 'الحد الأدنى للشحن هو 10 ج.م.',
        ]);

        try {
            $chargeData = $this->fawryService->createWalletTopupCharge(
                $request->user(),
                (float) $validated['amount']
            );

            return response()->json([
                'data' => ['charge' => $chargeData],
                'message' => 'تم إنشاء مرجع الدفع لشحن المحفظة عبر فوري بنجاح.',
            ]);
        } catch (\Throwable) {
            return response()->json([
                'message' => 'تعذر الاتصال ببوابة الدفع فوري. يرجى المحاولة مرة أخرى.',
            ], 502);
        }
    }

    /**
     * Submit a manual wallet top-up request via InstaPay or Vodafone Cash with private receipt image.
     */
    public function topupManual(Request $request): JsonResponse
    {
        if (! $request->filled('amount_egp') && $request->filled('amount')) {
            $request->merge(['amount_egp' => $request->input('amount')]);
        }

        $validated = $request->validate([
            'method' => ['required', 'in:'.implode(',', WalletTopupRequest::METHODS)],
            'amount_egp' => ['required', 'numeric', 'min:10', 'max:250000'],
            'sender_reference' => ['required', 'string', 'max:190'],
            'receipt' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'amount_egp.min' => 'الحد الأدنى للشحن هو 10 ج.م.',
            'sender_reference.required' => 'يرجى إدخال رقم التحويل أو الحساب المُرسل.',
            'receipt.required' => 'يرجى إرفاق صورة إيصال التحويل.',
            'receipt.max' => 'حجم صورة الإيصال يجب ألا يتجاوز 5 ميجابايت.',
        ]);

        $user = $request->user();
        $receiptPath = $request->file('receipt')->store('wallet-receipts/'.$user->id, 'local');

        $topupRequest = WalletTopupRequest::create([
            'user_id' => $user->id,
            'method' => $validated['method'],
            'amount_egp' => round((float) $validated['amount_egp'], 2),
            'sender_reference' => trim((string) $validated['sender_reference']),
            'receipt_path' => $receiptPath,
            'status' => 'pending',
        ]);

        return response()->json([
            'data' => ['topupRequest' => $topupRequest],
            'message' => 'تم إرسال طلب شحن المحفظة بنجاح. سيتم مراجعته واعتماده قريباً.',
        ], 201);
    }

    /**
     * Serve a private manual top-up receipt image to its owning user.
     */
    public function receipt(Request $request, WalletTopupRequest $topupRequest): StreamedResponse
    {
        if ((int) $topupRequest->user_id !== (int) $request->user()->id) {
            abort(403);
        }

        if (! Storage::disk('local')->exists($topupRequest->receipt_path)) {
            abort(404);
        }

        return Storage::disk('local')->response($topupRequest->receipt_path);
    }
}
