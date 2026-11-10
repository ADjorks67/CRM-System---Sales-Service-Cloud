<?php

namespace App\Notifications;

use App\Models\OrderPayment;
use App\Models\PrintOrder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OrderPaymentConfirmedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public OrderPayment $payment,
        public PrintOrder $order,
        public string $audience = 'shop',
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $subject = $this->audience === 'customer'
            ? 'Payment confirmed for order '.$this->order->reference
            : 'Order payment confirmed — '.$this->order->reference;

        return (new MailMessage)
            ->subject($subject)
            ->markdown('mail.order-payment-confirmed', [
                'notifiable' => $notifiable,
                'payment' => $this->payment,
                'order' => $this->order,
                'audience' => $this->audience,
            ]);
    }
}
