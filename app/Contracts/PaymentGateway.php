<?php

namespace App\Contracts;

use App\Models\OrderPayment;
use App\Models\PrintOrder;
use App\Models\User;

interface PaymentGateway
{
    /**
     * Record a payment against an order. Starter uses manual methods only.
     *
     * @param  array{
     *     amount: float|string,
     *     currency?: string,
     *     method: string,
     *     paid_at?: string|\DateTimeInterface|null,
     *     reference?: string|null,
     *     notes?: string|null,
     * }  $payload
     */
    public function recordPayment(PrintOrder $order, array $payload, ?User $recordedBy = null): OrderPayment;
}
