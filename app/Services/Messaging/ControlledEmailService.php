<?php

namespace App\Services\Messaging;

use App\Mail\RelataShopMail;
use App\Models\Company;
use App\Models\PrintOrder;
use App\Services\Entitlements\EntitlementService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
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
    public function __construct(private readonly EntitlementService $entitlements) {}

    public function canSend(Company $shop): bool
    {
        $settings = $shop->settings ?? [];

        return $this->entitlements->hasGrowth($shop)
            && (bool) ($settings['email_notifications_enabled'] ?? false)
            && filled(config('mail.default'))
            && config('mail.default') !== 'array';
    }

    /**
     * Claim one customer email send for a shop: Growth plan, opt-in
     * setting, per-shop daily cap and retry dedupe. Every skipped send
     * is logged so the audit trail shows why nothing went out.
     */
    public function reserveCustomerSend(Company $shop, string $dedupeKey): bool
    {
        if (! $this->canSend($shop)) {
            Log::info('Customer email skipped: controlled email unavailable for shop', [
                'company_id' => $shop->id,
                'dedupe_key' => $dedupeKey,
            ]);

            return false;
        }

        $dedupeCacheKey = 'customer-email:'.$shop->id.':'.$dedupeKey;
        if (! Cache::add($dedupeCacheKey, 1, now()->addDays(30))) {
            Log::info('Customer email skipped: duplicate send', [
                'company_id' => $shop->id,
                'dedupe_key' => $dedupeKey,
            ]);

            return false;
        }

        $cap = max(0, (int) config('relata.customer_emails.daily_cap', 200));
        $dayKey = 'customer-emails:'.$shop->id.':'.Carbon::now('Africa/Accra')->toDateString();
        $sentToday = (int) Cache::get($dayKey, 0);

        if ($sentToday >= $cap) {
            Cache::forget($dedupeCacheKey);
            Log::info('Customer email skipped: daily cap reached', [
                'company_id' => $shop->id,
                'dedupe_key' => $dedupeKey,
                'daily_cap' => $cap,
            ]);

            return false;
        }

        Cache::put($dayKey, $sentToday + 1, now()->addDay());

        return true;
    }

    public function sendOrderUpdate(PrintOrder $order, string $subject, string $body, ?string $dedupeKey = null): bool
    {
        $shop = $order->tenant ?? Company::query()->find($order->tenant_id);

        if ($shop === null) {
            return false;
        }

        $email = $order->customer?->email;
        if (! filled($email)) {
            Log::info('Customer email skipped: customer has no email address', [
                'company_id' => $shop->id,
                'print_order_id' => $order->id,
            ]);

            return false;
        }

        $key = $dedupeKey ?? 'order-update:'.$order->id.':'.md5($subject.'|'.$body);
        if (! $this->reserveCustomerSend($shop, $key)) {
            return false;
        }

        $tracking = filled($order->tracking_token) && filled($shop->slug)
            ? route('public.orders.track', ['shop' => $shop->slug, 'token' => $order->tracking_token])
            : null;

        $html = $body.($tracking ? "\n\nTrack your order: ".$tracking : '');

        Mail::to($email)->queue(new RelataShopMail($subject, $html, $shop->name));

        return true;
    }

    public function sendProofReady(PrintOrder $order, ?string $dedupeKey = null): bool
    {
        return $this->sendOrderUpdate(
            $order,
            'Proof ready for '.$order->reference,
            'A proof is ready for your review on order '.$order->reference.'. Open your tracking link to approve or request changes.',
            $dedupeKey,
        );
    }

    public function sendReadyForCollection(PrintOrder $order, ?string $dedupeKey = null): bool
    {
        return $this->sendOrderUpdate(
            $order,
            'Ready for collection: '.$order->reference,
            'Your order '.$order->reference.' is ready for collection.',
            $dedupeKey,
        );
    }

    public function sendNeedsInformation(PrintOrder $order, string $note = '', ?string $dedupeKey = null): bool
    {
        $extra = filled($note) ? "\n\n".$note : '';

        return $this->sendOrderUpdate(
            $order,
            'We need more information: '.$order->reference,
            'Your shop needs more information about order '.$order->reference.'.'.$extra,
            $dedupeKey,
        );
    }

    public function sendPaymentReceipt(PrintOrder $order, string $amountLabel, ?string $dedupeKey = null): bool
    {
        return $this->sendOrderUpdate(
            $order,
            'Payment recorded for '.$order->reference,
            'The shop recorded a payment of '.$amountLabel.' for order '.$order->reference.'.',
            $dedupeKey,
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
