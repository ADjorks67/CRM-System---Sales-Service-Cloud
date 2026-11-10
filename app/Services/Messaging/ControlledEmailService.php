<?php

namespace App\Services\Messaging;

use App\Mail\RelataShopMail;
use App\Models\Company;
use App\Models\PrintOrder;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

/**
 * Growth: send transactional email only when the shop has opted in and mail is configured.
 * Starter must use WhatsAppLinkBuilder prepared links instead.
 *
 * Relata never emails private artwork attachments.
 */
class ControlledEmailService
{
    public function canSend(Company $shop): bool
    {
        $settings = $shop->settings ?? [];

        return (bool) ($settings['email_notifications_enabled'] ?? false)
            && filled(config('mail.default'))
            && config('mail.default') !== 'array';
    }

    public function sendOrderUpdate(PrintOrder $order, string $subject, string $body): void
    {
        $shop = $order->tenant ?? Company::query()->find($order->tenant_id);

        if ($shop === null || ! $this->canSend($shop)) {
            throw new RuntimeException('Controlled email is disabled for this shop.');
        }

        $email = $order->customer?->email;
        if (! filled($email)) {
            throw new RuntimeException('Customer has no email address.');
        }

        $tracking = filled($order->tracking_token) && filled($shop->slug)
            ? route('public.orders.track', ['shop' => $shop->slug, 'token' => $order->tracking_token])
            : null;

        $html = $body.($tracking ? "\n\nTrack your order: ".$tracking : '');

        Mail::to($email)->send(new RelataShopMail($subject, $html, $shop->name));
    }

    public function sendProofReady(PrintOrder $order): void
    {
        $this->sendOrderUpdate(
            $order,
            'Proof ready for '.$order->reference,
            'A proof is ready for your review on order '.$order->reference.'. Open your tracking link to approve or request changes.'
        );
    }

    public function sendReadyForCollection(PrintOrder $order): void
    {
        $this->sendOrderUpdate(
            $order,
            'Ready for collection: '.$order->reference,
            'Your order '.$order->reference.' is ready for collection.'
        );
    }

    public function sendNeedsInformation(PrintOrder $order, string $note = ''): void
    {
        $extra = filled($note) ? "\n\n".$note : '';
        $this->sendOrderUpdate(
            $order,
            'We need more information: '.$order->reference,
            'Your shop needs more information about order '.$order->reference.'.'.$extra
        );
    }

    public function sendPaymentReceipt(PrintOrder $order, string $amountLabel): void
    {
        $this->sendOrderUpdate(
            $order,
            'Payment recorded for '.$order->reference,
            'The shop recorded a payment of '.$amountLabel.' for order '.$order->reference.'.'
        );
    }

    public function sendTest(Company $shop, string $toEmail): void
    {
        if (! $this->canSend($shop)) {
            throw new RuntimeException('Enable email notifications and configure a real mailer first.');
        }

        Mail::to($toEmail)->send(new RelataShopMail(
            'Relata test email from '.$shop->name,
            'This is a test controlled email from Relata. Artwork is never attached.',
            $shop->name,
        ));
    }
}
