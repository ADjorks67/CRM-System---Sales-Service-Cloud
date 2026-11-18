<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class UserAccountCreatedNotification extends Notification
{
    public function __construct(
        public string $token,
        public string $temporaryPassword,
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
        $url = url(route('password.reset', [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ], false));

        return (new MailMessage)
            ->subject('Your Relata account is ready')
            ->markdown('mail.user-account-created', [
                'notifiable' => $notifiable,
                'url' => $url,
                'loginUrl' => route('login'),
                'temporaryPassword' => $this->temporaryPassword,
            ]);
    }
}
