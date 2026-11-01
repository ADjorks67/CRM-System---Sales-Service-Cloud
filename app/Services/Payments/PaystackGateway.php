<?php

namespace App\Services\Payments;

use App\Contracts\PaymentGateway;
use App\Models\OrderPayment;
use App\Models\PrintOrder;
use App\Models\User;
use RuntimeException;

/**
 * Growth integration point only.
 * Do not call Paystack APIs or mark payments verified without webhook confirmation.
 */
class PaystackGateway implements PaymentGateway
{
    public function recordPayment(PrintOrder $order, array $payload, ?User $recordedBy = null): OrderPayment
    {
        throw new RuntimeException(
            'PaystackGateway is not implemented in Starter. Use ManualPaymentGateway.'
        );
    }
}
