<?php

namespace App\Events;

use App\Models\OrderPayment;
use App\Models\User;

/**
 * Fired after a manual payment is reversed. Receipts and other
 * downstream consumers can listen for this to mark themselves void.
 */
class OrderPaymentReversed
{
    public function __construct(
        public readonly OrderPayment $payment,
        public readonly OrderPayment $reversal,
        public readonly User $actor,
    ) {}
}
