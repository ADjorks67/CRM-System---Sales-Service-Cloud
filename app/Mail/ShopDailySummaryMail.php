<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ShopDailySummaryMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /**
     * @param  array{orders_received: int, orders_completed: int, payments_confirmed: int, money_collected: float, outstanding_balance: float, branches: list<array{name: string, orders_received: int, money_collected: float}>|null}  $stats
     */
    public function __construct(
        public string $shopName,
        public string $date,
        public array $stats,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Daily summary — '.$this->shopName.' — '.$this->date,
        );
    }

    public function content(): Content
    {
        return new Content(
            text: 'mail.daily-summary',
            with: [
                'shopName' => $this->shopName,
                'date' => $this->date,
                'stats' => $this->stats,
            ],
        );
    }
}
