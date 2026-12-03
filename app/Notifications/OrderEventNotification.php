<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class OrderEventNotification extends Notification
{
    public function __construct(
        public readonly string $kind,
        public readonly string $message,
        public readonly string $reference,
        public readonly string $url,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'kind' => $this->kind,
            'message' => $this->message,
            'reference' => $this->reference,
            'url' => $this->url,
        ];
    }
}
