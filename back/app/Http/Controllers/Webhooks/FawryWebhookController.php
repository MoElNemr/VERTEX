<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\PaymentTransaction;
use App\Services\FawryService;
use App\Services\OAuthHandoffService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class FawryWebhookController extends Controller
{
    public function __construct(
        protected FawryService $fawryService,
        protected OAuthHandoffService $handoffService
    ) {}

    /**
     * Handle incoming Fawry IPN Webhook callback.
     */
    public function handle(Request $request): JsonResponse
    {
        $payload = $request->all();

        $merchantRefNum = $payload['merchantRefNum'] ?? ($payload['orderNumber'] ?? null);
        $orderStatus = strtoupper((string) ($payload['orderStatus'] ?? ''));
        $fawryRefNumber = isset($payload['fawryRefNumber']) ? (string) $payload['fawryRefNumber'] : null;

        // 1. Validate required payload fields first
        if (empty($merchantRefNum) || $orderStatus === '') {
            return response()->json(['error' => 'Missing required webhook fields'], 400);
        }

        // 2. Verify signature BEFORE querying DB (Fail Fast)
        if (! $this->fawryService->verifyWebhookSignature($payload)) {
            Log::warning('Fawry Webhook invalid signature', [
                'reference_number' => $merchantRefNum,
            ]);

            return response()->json(['error' => 'Invalid signature'], 403);
        }

        Log::info('Fawry IPN Webhook verified', [
            'reference_number' => $merchantRefNum,
            'order_status' => $orderStatus,
        ]);

        // 3. Process atomically inside DB transaction with row lock
        $result = DB::transaction(function () use ($merchantRefNum, $orderStatus, $fawryRefNumber, $payload): array {
            $transaction = PaymentTransaction::where('reference_number', (string) $merchantRefNum)
                ->lockForUpdate()
                ->first();

            if (! $transaction) {
                return ['code' => 404, 'body' => ['error' => 'Transaction not found']];
            }

            if ($transaction->status === 'paid') {
                return ['code' => 200, 'body' => ['status' => 'success', 'message' => 'Payment already processed']];
            }

            if (in_array($orderStatus, ['PAID', 'SUCCESS'], true)) {
                if (! isset($payload['paymentAmount']) || ! is_numeric($payload['paymentAmount'])) {
                    return ['code' => 400, 'body' => ['error' => 'Missing or invalid paymentAmount']];
                }

                $paidAmount = (float) $payload['paymentAmount'];
                $expectedAmount = (float) $transaction->amount;

                if ($paidAmount + 0.01 < $expectedAmount) {
                    Log::warning('Fawry Webhook amount mismatch', [
                        'reference_number' => $merchantRefNum,
                        'expected' => $expectedAmount,
                        'received' => $paidAmount,
                    ]);

                    return ['code' => 400, 'body' => ['error' => 'Payment amount mismatch']];
                }

                $this->fawryService->handleSuccessfulPayment($transaction, $fawryRefNumber);

                return ['code' => 200, 'body' => ['status' => 'success', 'message' => 'Payment processed']];
            }

            if (in_array($orderStatus, ['FAILED', 'CANCELLED', 'EXPIRED'], true)) {
                $transaction->update(['status' => strtolower($orderStatus)]);

                return ['code' => 200, 'body' => ['status' => 'updated', 'message' => 'Status set to '.$orderStatus]];
            }

            return ['code' => 200, 'body' => ['status' => 'acknowledged']];
        });

        return response()->json($result['body'], $result['code']);
    }

    /**
     * User return URL after Fawry payment redirect.
     */
    public function callback(Request $request): RedirectResponse
    {
        $merchantRefNum = $request->query('ref');
        $client = $request->query('client');
        $message = 'تم تسجيل طلب الدفع عبر فوري بنجاح. سيتم تفعيل الباقة فور اكتمال السداد.';
        $status = 'pending';

        if ($merchantRefNum) {
            $transaction = PaymentTransaction::where('reference_number', $merchantRefNum)->first();
            if ($transaction && $transaction->status === 'paid') {
                $status = 'paid';
                $message = 'تم تأكيد دفع الاشتراك وتفعيل باقتك بنجاح!';
            }
        }

        if ($client === 'mobile' || $client === 'web') {
            $code = $this->handoffService->createHandoff([
                'flow' => 'fawry',
                'status' => 'success',
                'payment_status' => $status,
                'ref' => $merchantRefNum,
                'message' => $message,
            ]);

            return redirect()->away($this->handoffService->buildRedirectUrl((string) $client, $code));
        }

        return redirect()->route('dashboard')->with('success', $message);
    }
}
