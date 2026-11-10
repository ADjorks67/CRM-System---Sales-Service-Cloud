<?php

namespace App\Notifications;

use App\Models\Subscription;
use App\Models\SubscriptionCheckout;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SubscriptionActivatedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public Subscription $subscription,
        public SubscriptionCheckout $checkout,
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
        $plan = $this->subscription->plan;

        return (new MailMessage)
            ->subject('Relata subscription activated — '.($plan?->name ?? 'plan'))
            ->markdown('mail.subscription-activated', [
                'notifiable' => $notifiable,
                'subscription' => $this->subscription,
                'checkout' => $this->checkout,
                'plan' => $plan,
            ]);
    }
}
