<?php

namespace App\Notifications;

use App\Services\EmailVerificationCodeService;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class EmailVerificationCodeNotification extends Notification
{
    public function __construct(public string $code) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your email verification code')
            ->markdown('mail.email-verification-code', [
                'code' => $this->code,
                'notifiable' => $notifiable,
                'expiresMinutes' => EmailVerificationCodeService::CODE_TTL_MINUTES,
            ]);
    }
}
