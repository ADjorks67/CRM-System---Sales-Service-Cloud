<?php

namespace App\Services\Notifications;

use App\Models\OrderPayment;
use App\Models\PrintOrder;
use App\Notifications\OrderPaymentConfirmedNotification;
use App\Services\Messaging\ControlledEmailService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class PaymentConfirmationNotifier
{
    public function __construct(private readonly ControlledEmailService $email) {}

    /**
     * Staff rely on in-app notifications; the only email left is the
     * optional Growth customer "payment confirmed" message. Customer
     * sends require the shop opt-in, respect the daily cap and are
     * deduped by confirmation_email_sent_at plus the email service key.
     */
    public function notifyOrderPaymentConfirmed(OrderPayment $payment): void
    {
        DB::transaction(function () use ($payment): void {
            /** @var OrderPayment $locked */
            $locked = OrderPayment::query()
                ->whereKey($payment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->confirmation_email_sent_at !== null) {
                return;
            }

            $order = PrintOrder::withoutGlobalScopes()
                ->with(['customer', 'tenant'])
                ->find($locked->print_order_id);

            if ($order === null) {
                return;
            }

            $locked->forceFill(['confirmation_email_sent_at' => now()])->save();

            app(StaffNotificationService::class)->paymentConfirmed($order, $locked);

            $shop = $order->tenant;
            $customerEmail = $order->customer?->email;

            if ($shop !== null
                && filled($customerEmail)
                && $this->email->reserveCustomerSend($shop, 'payment-confirmed:'.$locked->id)) {
                Notification::route('mail', $customerEmail)
                    ->notify(new OrderPaymentConfirmedNotification($locked, $order, 'customer'));
            }
        });
    }
}
