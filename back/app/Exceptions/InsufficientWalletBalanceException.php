<?php

namespace App\Exceptions;

use RuntimeException;

class InsufficientWalletBalanceException extends RuntimeException
{
    public function __construct(
        public float $requiredAmount,
        public float $currentBalance,
        public float $shortfallEgp,
        string $message = 'رصيد المحفظة غير كافٍ.'
    ) {
        parent::__construct($message);
    }
}
