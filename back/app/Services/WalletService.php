<?php

namespace App\Services;

use App\Exceptions\InsufficientWalletBalanceException;
use App\Models\Business;
use App\Models\BusinessAiSetting;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\WalletTransaction;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Single source of truth for owner wallet credits, debits, and immutable ledger logging.
 */
class WalletService
{
    /**
     * Atomically credit the owner's wallet balance and record an immutable ledger entry.
     *
     * @param  array<string, mixed>  $meta
     */
    public function credit(
        User|int $owner,
        float $amountEgp,
        string $type,
        ?string $description = null,
        ?string $referenceType = null,
        ?int $referenceId = null,
        array $meta = []
    ): WalletTransaction {
        if ($amountEgp <= 0) {
            throw new InvalidArgumentException('Credit amount must be greater than zero.');
        }

        if (! in_array($type, WalletTransaction::TYPES, true)) {
            throw new InvalidArgumentException("Invalid wallet transaction type: {$type}");
        }

        return DB::transaction(function () use ($owner, $amountEgp, $type, $description, $referenceType, $referenceId, $meta): WalletTransaction {
            $ownerId = $owner instanceof User ? (int) $owner->id : (int) $owner;
            $lockedUser = User::whereKey($ownerId)->lockForUpdate()->firstOrFail();

            $before = round((float) $lockedUser->wallet_balance, 4);
            $delta = round($amountEgp, 4);
            $after = round($before + $delta, 4);

            $lockedUser->update(['wallet_balance' => $after]);

            $transaction = WalletTransaction::create([
                'user_id' => $lockedUser->id,
                'type' => $type,
                'direction' => 'credit',
                'amount_egp' => $delta,
                'balance_before' => $before,
                'balance_after' => $after,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'description' => $description,
                'meta' => $meta !== [] ? $meta : null,
            ]);

            if (round($after + (float) $lockedUser->free_ai_balance, 4) > 0) {
                $businessIds = Business::withoutGlobalScopes()
                    ->where('user_id', $lockedUser->id)
                    ->pluck('id');

                if ($businessIds->isNotEmpty()) {
                    BusinessAiSetting::withoutGlobalScopes()
                        ->whereIn('business_id', $businessIds)
                        ->where('ai_paused_for_billing', true)
                        ->update([
                            'ai_paused_for_billing' => false,
                            'ai_pause_reason' => null,
                        ]);
                }
            }

            return $transaction;
        });
    }

    /**
     * Atomically debit the owner's wallet balance and record an immutable ledger entry.
     * Never allows wallet_balance to go negative.
     *
     * @param  array<string, mixed>  $meta
     *
     * @throws InsufficientWalletBalanceException
     */
    public function debit(
        User|int $owner,
        float $amountEgp,
        string $type,
        ?string $description = null,
        ?string $referenceType = null,
        ?int $referenceId = null,
        array $meta = [],
        bool $allowPartialFloorAtZero = false
    ): WalletTransaction {
        if ($amountEgp <= 0) {
            throw new InvalidArgumentException('Debit amount must be greater than zero.');
        }

        if (! in_array($type, WalletTransaction::TYPES, true)) {
            throw new InvalidArgumentException("Invalid wallet transaction type: {$type}");
        }

        return DB::transaction(function () use ($owner, $amountEgp, $type, $description, $referenceType, $referenceId, $meta, $allowPartialFloorAtZero): WalletTransaction {
            $ownerId = $owner instanceof User ? (int) $owner->id : (int) $owner;
            $lockedUser = User::whereKey($ownerId)->lockForUpdate()->firstOrFail();

            $before = round((float) $lockedUser->wallet_balance, 4);
            $requested = round($amountEgp, 4);

            if (! $allowPartialFloorAtZero && ($before + 0.00001) < $requested) {
                $rawShortfall = max(0.0001, $requested - $before);
                $shortfall = round(max(0.01, ceil($rawShortfall * 100) / 100), 2);

                throw new InsufficientWalletBalanceException($requested, $before, $shortfall);
            }

            $actualDebit = $allowPartialFloorAtZero ? round(min($before, $requested), 4) : $requested;
            $after = round(max(0.0, $before - $actualDebit), 4);

            $lockedUser->update(['wallet_balance' => $after]);

            return WalletTransaction::create([
                'user_id' => $lockedUser->id,
                'type' => $type,
                'direction' => 'debit',
                'amount_egp' => $actualDebit,
                'balance_before' => $before,
                'balance_after' => $after,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'description' => $description,
                'meta' => $meta !== [] ? $meta : null,
            ]);
        });
    }

    /**
     * Return global manual gateway settings (InstaPay & Vodafone Cash).
     *
     * @return array{instapay_address: string, instapay_name: string, vodafone_cash_number: string}
     */
    public function getManualGatewaySettings(): array
    {
        return [
            'instapay_address' => (string) SystemSetting::get('instapay_address', ''),
            'instapay_name' => (string) SystemSetting::get('instapay_name', ''),
            'vodafone_cash_number' => (string) SystemSetting::get('vodafone_cash_number', ''),
        ];
    }
}
