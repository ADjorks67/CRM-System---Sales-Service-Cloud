<?php

namespace App\Services\Notifications;

use App\Enums\RoleSlug;
use App\Models\OrderPayment;
use App\Models\PrintOrder;
use App\Models\User;
use App\Notifications\OrderPaymentConfirmedNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class PaymentConfirmationNotifier
{
    /**
     * Send once per order payment after staff confirm or recorded payment.
     * Customer claim alone must not call this.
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
                ->with('customer')
                ->find($locked->print_order_id);

            if ($order === null) {
                return;
            }

            $locked->forceFill(['confirmation_email_sent_at' => now()])->save();

            $shopRecipients = User::query()
                ->with('role')
                ->where('company_id', $order->tenant_id)
                ->where('is_active', true)
                ->get()
                ->filter(function (User $user): bool {
                    $slug = RoleSlug::tryFrom((string) ($user->role?->slug ?? ''));

                    return $slug !== null && $slug->canManagePayments();
                });

            foreach ($shopRecipients as $recipient) {
                $recipient->notify(new OrderPaymentConfirmedNotification($locked, $order, 'shop'));
            }

            $customerEmail = $order->customer?->email;
            if (filled($customerEmail)) {
                Notification::route('mail', $customerEmail)
                    ->notify(new OrderPaymentConfirmedNotification($locked, $order, 'customer'));
            }
        });
    }
}
