<?php

namespace App\Services;

use App\Models\AddonPack;
use App\Models\PaymentTransaction;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\WalletTransaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class FawryService
{
    /**
     * Get Fawry configuration from SystemSetting or config.
     *
     * @return array{merchant_code: string, security_key: ?string, merchant_wallet: string, mode: string}
     */
    public function getConfig(): array
    {
        $envRawMode = config('services.fawry.env_mode');
        $configMode = config('services.fawry.mode');
        $settingMode = SystemSetting::get('fawry_mode');
        $defaultMode = app()->environment('production') ? 'live' : 'sandbox';

        if ($envRawMode) {
            $mode = (string) $envRawMode;
        } elseif ($settingMode) {
            $mode = (string) $settingMode;
        } else {
            $mode = (string) ($configMode ?: $defaultMode);
        }

        if ($configMode === 'live') {
            $mode = 'live';
        }

        if (app()->environment('production') && $envRawMode !== 'sandbox') {
            $mode = 'live';
        }

        return [
            'merchant_code' => (string) SystemSetting::get('fawry_merchant_code', config('services.fawry.merchant_code', '1014316')),
            'security_key' => SystemSetting::get('fawry_security_key', config('services.fawry.security_key')),
            'merchant_wallet' => (string) SystemSetting::get('fawry_merchant_wallet', config('services.fawry.merchant_wallet', '')),
            'mode' => $mode,
        ];
    }

    /**
     * Get Fawry base API URL.
     */
    public function getBaseUrl(): string
    {
        $config = $this->getConfig();

        return $config['mode'] === 'live'
            ? 'https://www.atfawry.com'
            : 'https://atfawry.fawrystag.com';
    }

    /**
     * Create payment charge for a plan subscription.
     *
     * @return array<string, mixed>
     *
     * @throws RuntimeException
     */
    public function createSubscriptionCharge(User $user, Plan $plan, string $billingCycle = 'monthly'): array
    {
        $config = $this->getConfig();
        $merchantCode = $config['merchant_code'];
        $securityKey = (string) ($config['security_key'] ?? '');

        $amount = $billingCycle === 'yearly' ? (float) $plan->price_yearly : (float) $plan->price_monthly;
        $merchantRefNum = 'SUB_'.$user->id.'_'.$plan->id.'_'.time().'_'.random_int(100, 999);
        $returnUrl = url('/subscription/callback?ref='.$merchantRefNum);

        $transaction = PaymentTransaction::create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'reference_number' => $merchantRefNum,
            'type' => 'subscription',
            'billing_cycle' => $billingCycle,
            'amount' => $amount,
            'currency' => 'EGP',
            'status' => 'pending',
            'payment_method' => 'fawry',
            'payment_data' => [
                'plan_name' => $plan->name,
                'billing_cycle' => $billingCycle,
                'user_email' => $user->email,
            ],
        ]);

        $itemCode = 'PLAN_'.$plan->id;
        $quantity = 1;
        $formattedPrice = number_format($amount, 2, '.', '');

        $signatureString = $merchantCode.$merchantRefNum.$user->id.$returnUrl.$itemCode.$quantity.$formattedPrice.$securityKey;
        $signature = hash('sha256', $signatureString);

        $chargePayload = [
            'merchantCode' => $merchantCode,
            'merchantRefNum' => $merchantRefNum,
            'customerProfileId' => (string) $user->id,
            'customerName' => $user->name,
            'customerEmail' => $user->email,
            'customerMobile' => '',
            'paymentMethod' => 'ALL',
            'amount' => $amount,
            'currencyCode' => 'EGP',
            'description' => "اشتراك باقة {$plan->name} ({$billingCycle})",
            'chargeItems' => [
                [
                    'itemId' => $itemCode,
                    'description' => "باقة {$plan->name}",
                    'price' => $amount,
                    'quantity' => 1,
                ],
            ],
            'returnUrl' => $returnUrl,
            'signature' => $signature,
        ];

        $fawryRefNumber = null;
        $checkoutUrl = null;
        $failureReason = null;

        try {
            $apiUrl = $this->getBaseUrl().'/ECommerceWeb/Fawry/payments/charge';
            $response = Http::timeout(8)->post($apiUrl, $chargePayload);

            if ($response->successful()) {
                $resData = $response->json();
                $fawryRefNumber = $resData['fawryRefNumber'] ?? null;
                $checkoutUrl = $resData['checkoutUrl'] ?? null;

                if ($fawryRefNumber) {
                    $transaction->update(['fawry_reference_number' => $fawryRefNumber]);
                } else {
                    $failureReason = 'Fawry API response did not include fawryRefNumber.';
                }
            } else {
                $failureReason = 'Fawry API returned HTTP '.$response->status();
                Log::warning('Fawry API charge non-successful response', [
                    'status' => $response->status(),
                    'reference_number' => $merchantRefNum,
                    'mode' => $config['mode'],
                ]);
            }
        } catch (\Throwable $e) {
            $failureReason = $e->getMessage();
            Log::warning('Fawry API charge connection error: '.$e->getMessage(), [
                'reference_number' => $merchantRefNum,
                'mode' => $config['mode'],
            ]);
        }

        if (! $fawryRefNumber) {
            $allowSandboxMock = $config['mode'] === 'sandbox' && app()->environment('local', 'testing');

            if (! $allowSandboxMock) {
                $transaction->update([
                    'status' => 'failed',
                    'payment_data' => array_merge($transaction->payment_data ?? [], [
                        'error' => $failureReason ?? 'Fawry charge initialization failed.',
                    ]),
                ]);

                throw new RuntimeException($failureReason ?? 'Fawry charge initialization failed.');
            }

            $fawryRefNumber = '98'.random_int(10000000, 99999999);
            $transaction->update(['fawry_reference_number' => $fawryRefNumber]);
        }

        return [
            'transaction_id' => $transaction->id,
            'reference_number' => $merchantRefNum,
            'fawry_reference_number' => $fawryRefNumber,
            'amount' => $amount,
            'currency' => 'EGP',
            'checkout_url' => $checkoutUrl,
            'plan' => [
                'id' => $plan->id,
                'name' => $plan->name,
                'billing_cycle' => $billingCycle,
            ],
            'fawry_mode' => $config['mode'],
            'merchant_code' => $merchantCode,
        ];
    }

    /**
     * Create payment charge for a hybrid top-up / add-on pack.
     *
     * @return array<string, mixed>
     *
     * @throws RuntimeException
     */
    public function createAddonCharge(User $user, AddonPack $pack): array
    {
        $config = $this->getConfig();
        $merchantCode = $config['merchant_code'];
        $securityKey = (string) ($config['security_key'] ?? '');

        $amount = (float) $pack->price;
        $merchantRefNum = 'ADDON_'.$user->id.'_'.$pack->id.'_'.time().'_'.random_int(100, 999);
        $returnUrl = url('/subscription/callback?ref='.$merchantRefNum);

        $transaction = PaymentTransaction::create([
            'user_id' => $user->id,
            'plan_id' => null,
            'reference_number' => $merchantRefNum,
            'type' => 'addon',
            'billing_cycle' => null,
            'amount' => $amount,
            'currency' => 'EGP',
            'status' => 'pending',
            'payment_method' => 'fawry',
            'payment_data' => [
                'addon_pack_id' => $pack->id,
                'addon_name' => $pack->name,
                'addon_type' => $pack->type,
                'addon_quantity' => $pack->quantity,
                'user_email' => $user->email,
            ],
        ]);

        $itemCode = 'ADDON_'.$pack->id;
        $quantity = 1;
        $formattedPrice = number_format($amount, 2, '.', '');

        $signatureString = $merchantCode.$merchantRefNum.$user->id.$returnUrl.$itemCode.$quantity.$formattedPrice.$securityKey;
        $signature = hash('sha256', $signatureString);

        $chargePayload = [
            'merchantCode' => $merchantCode,
            'merchantRefNum' => $merchantRefNum,
            'customerProfileId' => (string) $user->id,
            'customerName' => $user->name,
            'customerEmail' => $user->email,
            'customerMobile' => '',
            'paymentMethod' => 'ALL',
            'amount' => $amount,
            'currencyCode' => 'EGP',
            'description' => "إضافة فورية: {$pack->name}",
            'chargeItems' => [
                [
                    'itemId' => $itemCode,
                    'description' => $pack->name,
                    'price' => $amount,
                    'quantity' => 1,
                ],
            ],
            'returnUrl' => $returnUrl,
            'signature' => $signature,
        ];

        $fawryRefNumber = null;
        $checkoutUrl = null;
        $failureReason = null;

        try {
            $apiUrl = $this->getBaseUrl().'/ECommerceWeb/Fawry/payments/charge';
            $response = Http::timeout(8)->post($apiUrl, $chargePayload);

            if ($response->successful()) {
                $resData = $response->json();
                $fawryRefNumber = $resData['fawryRefNumber'] ?? null;
                $checkoutUrl = $resData['checkoutUrl'] ?? null;

                if ($fawryRefNumber) {
                    $transaction->update(['fawry_reference_number' => $fawryRefNumber]);
                } else {
                    $failureReason = 'Fawry API response did not include fawryRefNumber.';
                }
            } else {
                $failureReason = 'Fawry API returned HTTP '.$response->status();
                Log::warning('Fawry API addon charge non-successful response', [
                    'status' => $response->status(),
                    'reference_number' => $merchantRefNum,
                    'mode' => $config['mode'],
                ]);
            }
        } catch (\Throwable $e) {
            $failureReason = $e->getMessage();
            Log::warning('Fawry API addon charge connection error: '.$e->getMessage(), [
                'reference_number' => $merchantRefNum,
                'mode' => $config['mode'],
            ]);
        }

        if (! $fawryRefNumber) {
            $allowSandboxMock = $config['mode'] === 'sandbox' && app()->environment('local', 'testing');

            if (! $allowSandboxMock) {
                $transaction->update([
                    'status' => 'failed',
                    'payment_data' => array_merge($transaction->payment_data ?? [], [
                        'error' => $failureReason ?? 'Fawry charge initialization failed.',
                    ]),
                ]);

                throw new RuntimeException($failureReason ?? 'Fawry charge initialization failed.');
            }

            $fawryRefNumber = '99'.random_int(10000000, 99999999);
            $transaction->update(['fawry_reference_number' => $fawryRefNumber]);
        }

        return [
            'transaction_id' => $transaction->id,
            'type' => 'addon',
            'reference_number' => $merchantRefNum,
            'fawry_reference_number' => $fawryRefNumber,
            'amount' => $amount,
            'currency' => 'EGP',
            'checkout_url' => $checkoutUrl,
            'addon_pack' => [
                'id' => $pack->id,
                'name' => $pack->name,
                'type' => $pack->type,
                'quantity' => $pack->quantity,
            ],
            'fawry_mode' => $config['mode'],
            'merchant_code' => $merchantCode,
        ];
    }

    /**
     * Create payment charge for a unified Owner Wallet top-up via Fawry.
     *
     * @return array<string, mixed>
     *
     * @throws RuntimeException
     */
    public function createWalletTopupCharge(User $user, float $amount): array
    {
        $config = $this->getConfig();
        $merchantCode = $config['merchant_code'];
        $securityKey = (string) ($config['security_key'] ?? '');

        $cleanAmount = round(max(1.0, $amount), 2);
        $merchantRefNum = 'WALLET_'.$user->id.'_'.time().'_'.random_int(100, 999);
        $returnUrl = url('/subscription/callback?ref='.$merchantRefNum);

        $transaction = PaymentTransaction::create([
            'user_id' => $user->id,
            'plan_id' => null,
            'reference_number' => $merchantRefNum,
            'type' => 'wallet_topup',
            'billing_cycle' => null,
            'amount' => $cleanAmount,
            'currency' => 'EGP',
            'status' => 'pending',
            'payment_method' => 'fawry',
            'payment_data' => [
                'purpose' => 'wallet_topup',
                'user_email' => $user->email,
            ],
        ]);

        $itemCode = 'WALLET_TOPUP';
        $quantity = 1;
        $formattedPrice = number_format($cleanAmount, 2, '.', '');

        $signatureString = $merchantCode.$merchantRefNum.$user->id.$returnUrl.$itemCode.$quantity.$formattedPrice.$securityKey;
        $signature = hash('sha256', $signatureString);

        $chargePayload = [
            'merchantCode' => $merchantCode,
            'merchantRefNum' => $merchantRefNum,
            'customerProfileId' => (string) $user->id,
            'customerName' => $user->name,
            'customerEmail' => $user->email,
            'customerMobile' => '',
            'paymentMethod' => 'ALL',
            'amount' => $cleanAmount,
            'currencyCode' => 'EGP',
            'description' => "شحن محفظة Vertex ({$cleanAmount} ج.م)",
            'chargeItems' => [
                [
                    'itemId' => $itemCode,
                    'description' => 'شحن رصيد محفظة Vertex',
                    'price' => $cleanAmount,
                    'quantity' => 1,
                ],
            ],
            'returnUrl' => $returnUrl,
            'signature' => $signature,
        ];

        $fawryRefNumber = null;
        $checkoutUrl = null;
        $failureReason = null;

        try {
            $apiUrl = $this->getBaseUrl().'/ECommerceWeb/Fawry/payments/charge';
            $response = Http::timeout(8)->post($apiUrl, $chargePayload);

            if ($response->successful()) {
                $resData = $response->json();
                $fawryRefNumber = $resData['fawryRefNumber'] ?? null;
                $checkoutUrl = $resData['checkoutUrl'] ?? null;

                if ($fawryRefNumber) {
                    $transaction->update(['fawry_reference_number' => $fawryRefNumber]);
                } else {
                    $failureReason = 'Fawry API response did not include fawryRefNumber.';
                }
            } else {
                $failureReason = 'Fawry API returned HTTP '.$response->status();
                Log::warning('Fawry API wallet top-up non-successful response', [
                    'status' => $response->status(),
                    'reference_number' => $merchantRefNum,
                    'mode' => $config['mode'],
                ]);
            }
        } catch (\Throwable $e) {
            $failureReason = $e->getMessage();
            Log::warning('Fawry API wallet top-up connection error: '.$e->getMessage(), [
                'reference_number' => $merchantRefNum,
                'mode' => $config['mode'],
            ]);
        }

        if (! $fawryRefNumber) {
            $allowSandboxMock = $config['mode'] === 'sandbox' && app()->environment('local', 'testing');

            if (! $allowSandboxMock) {
                $transaction->update([
                    'status' => 'failed',
                    'payment_data' => array_merge($transaction->payment_data ?? [], [
                        'error' => $failureReason ?? 'Fawry charge initialization failed.',
                    ]),
                ]);

                throw new RuntimeException($failureReason ?? 'Fawry charge initialization failed.');
            }

            $fawryRefNumber = '97'.random_int(10000000, 99999999);
            $transaction->update(['fawry_reference_number' => $fawryRefNumber]);
        }

        return [
            'transaction_id' => $transaction->id,
            'type' => 'wallet_topup',
            'reference_number' => $merchantRefNum,
            'fawry_reference_number' => $fawryRefNumber,
            'amount' => $cleanAmount,
            'currency' => 'EGP',
            'checkout_url' => $checkoutUrl,
            'fawry_mode' => $config['mode'],
            'merchant_code' => $merchantCode,
        ];
    }

    /**
     * Verify incoming Fawry IPN webhook signature.
     *
     * @param  array<string, mixed>  $payload
     */
    public function verifyWebhookSignature(array $payload): bool
    {
        $config = $this->getConfig();
        $securityKey = (string) ($config['security_key'] ?? '');

        $merchantCode = (string) ($payload['merchantCode'] ?? $config['merchant_code']);
        $merchantRefNum = (string) ($payload['merchantRefNum'] ?? ($payload['orderNumber'] ?? ''));
        $fawryRefNumber = (string) ($payload['fawryRefNumber'] ?? '');
        $paymentAmount = isset($payload['paymentAmount']) ? number_format((float) $payload['paymentAmount'], 2, '.', '') : '';
        $orderStatus = (string) ($payload['orderStatus'] ?? '');
        $receivedSignature = (string) ($payload['messageSignature'] ?? '');

        if ($securityKey === '' || $receivedSignature === '') {
            return false;
        }

        $expectedString = $merchantCode.$merchantRefNum.$fawryRefNumber.$paymentAmount.$orderStatus.$securityKey;
        $expectedSignature = hash('sha256', $expectedString);

        return hash_equals(strtolower($expectedSignature), strtolower($receivedSignature));
    }

    /**
     * Process successful payment transaction atomically and activate the new subscription.
     */
    public function handleSuccessfulPayment(PaymentTransaction $transaction, ?string $fawryRefNumber = null): bool
    {
        return DB::transaction(function () use ($transaction, $fawryRefNumber): bool {
            $lockedTransaction = PaymentTransaction::where('id', $transaction->id)
                ->lockForUpdate()
                ->first();

            if (! $lockedTransaction || $lockedTransaction->status === 'paid') {
                return true;
            }

            $lockedTransaction->update([
                'status' => 'paid',
                'fawry_reference_number' => $fawryRefNumber ?: $lockedTransaction->fawry_reference_number,
                'paid_at' => now(),
            ]);

            if ($lockedTransaction->type === 'wallet_topup') {
                $alreadyCredited = WalletTransaction::where('reference_type', PaymentTransaction::class)
                    ->where('reference_id', $lockedTransaction->id)
                    ->exists();

                if (! $alreadyCredited) {
                    app(WalletService::class)->credit(
                        (int) $lockedTransaction->user_id,
                        (float) $lockedTransaction->amount,
                        'topup',
                        "شحن المحفظة عبر فوري ({$lockedTransaction->reference_number})",
                        PaymentTransaction::class,
                        (int) $lockedTransaction->id,
                        [
                            'method' => 'fawry',
                            'fawry_reference_number' => $lockedTransaction->fawry_reference_number,
                        ]
                    );

                    $owner = User::find((int) $lockedTransaction->user_id);
                    if ($owner) {
                        app(PushNotificationService::class)->notifyBillingEvent(
                            $owner,
                            'تم شحن محفظتك عبر فوري',
                            "تم إضافة {$lockedTransaction->amount} ج.م إلى رصيد محفظتك بنجاح."
                        );
                    }
                }
            } elseif ($lockedTransaction->type === 'subscription' && $lockedTransaction->plan_id) {
                $user = $lockedTransaction->user;
                $plan = $lockedTransaction->plan;

                if ($user && $plan) {
                    $user->subscriptions()
                        ->whereIn('status', ['active', 'trial'])
                        ->update(['status' => 'cancelled']);

                    $duration = $lockedTransaction->billing_cycle === 'yearly' ? now()->addYear() : now()->addMonth();

                    $user->subscriptions()->create([
                        'plan_id' => $plan->id,
                        'status' => 'active',
                        'messages_limit' => $plan->monthly_message_quota,
                        'messages_used' => 0,
                        'ai_messages_limit' => $plan->monthly_ai_quota,
                        'ai_messages_used' => 0,
                        'quota_resets_at' => now()->addMonth(),
                        'starts_at' => now(),
                        'ends_at' => $duration,
                    ]);
                }
            } elseif ($lockedTransaction->type === 'addon') {
                $addonPackId = $lockedTransaction->payment_data['addon_pack_id'] ?? null;
                $pack = $addonPackId ? AddonPack::find((int) $addonPackId) : null;

                if ($pack) {
                    if ($pack->type === 'ai_wallet') {
                        app(WalletService::class)->credit(
                            (int) $lockedTransaction->user_id,
                            (float) $pack->quantity,
                            'addon',
                            "شحن المحفظة عبر إضافة: {$pack->name}",
                            PaymentTransaction::class,
                            (int) $lockedTransaction->id
                        );
                    } else {
                        $subscription = Subscription::where('user_id', $lockedTransaction->user_id)
                            ->whereIn('status', ['active', 'trial'])
                            ->where(function ($query): void {
                                $query->whereNull('ends_at')->orWhere('ends_at', '>', now());
                            })
                            ->latest('id')
                            ->lockForUpdate()
                            ->first();

                        if ($subscription) {
                            if ($pack->type === 'ai_quota' && $subscription->ai_messages_limit !== null) {
                                $subscription->increment('ai_messages_limit', $pack->quantity);
                            } elseif ($pack->type === 'message_quota' && $subscription->messages_limit !== null) {
                                $subscription->increment('messages_limit', $pack->quantity);
                            } elseif ($pack->type === 'extra_business') {
                                $subscription->increment('extra_businesses_limit', $pack->quantity);
                            }
                        }
                    }
                }
            }

            $transaction->refresh();

            return true;
        });
    }
}
