<?php

namespace App\Notifications;

use App\Models\StaffInvitation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class StaffInvitationNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $plainToken) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        /** @var StaffInvitation $notifiable */
        $shopName = $notifiable->tenant?->name ?? 'your Relata shop';
        $roleName = $notifiable->role?->name ?? 'staff';
        $url = route('invitations.accept', ['token' => $this->plainToken]);

        return (new MailMessage)
            ->subject("You're invited to join {$shopName} on Relata")
            ->markdown('mail.staff-invitation', [
                'invitation' => $notifiable,
                'shopName' => $shopName,
                'roleName' => $roleName,
                'url' => $url,
                'expiresAt' => $notifiable->expires_at,
            ]);
    }
}
