<?php

namespace App\Services\Messaging;

use App\Models\PrintOrder;

class WhatsAppLinkBuilder
{
    public function forOrder(PrintOrder $order, string $shopPhone): string
    {
        $to = $this->recipient($order, $shopPhone);
        $message = rawurlencode(
            "Hello {$order->customer?->name}, your Relata order {$order->reference} update: {$order->status?->label()}. Tracking: ".
            route('public.orders.track', [
                'shop' => $order->tenant?->slug ?? $order->company?->slug ?? 'shop',
                'token' => $order->tracking_token,
            ])
        );

        return 'https://wa.me/'.$to.'?text='.$message;
    }

    public function proofReadyForOrder(PrintOrder $order, string $shopPhone): string
    {
        $to = $this->recipient($order, $shopPhone);
        $trackingUrl = route('public.orders.track', [
            'shop' => $order->tenant?->slug ?? $order->company?->slug ?? 'shop',
            'token' => $order->tracking_token,
        ]);
        $message = rawurlencode(
            "Hello {$order->customer?->name}, your design proof for Relata order {$order->reference} is ready for review. ".$trackingUrl
        );

        return 'https://wa.me/'.$to.'?text='.$message;
    }

    public function receiptReadyForOrder(PrintOrder $order, string $shopPhone): string
    {
        $to = $this->recipient($order, $shopPhone);
        $trackingUrl = route('public.orders.track', [
            'shop' => $order->tenant?->slug ?? $order->company?->slug ?? 'shop',
            'token' => $order->tracking_token,
        ]);
        $message = rawurlencode(
            "Hello {$order->customer?->name}, your receipt for Relata order {$order->reference} is ready. ".$trackingUrl
        );

        return 'https://wa.me/'.$to.'?text='.$message;
    }

    /**
     * wa.me link to a customer's phone (or the shop phone as fallback)
     * with an arbitrary message — used for quotations and invoices.
     */
    public function forCustomerMessage(?string $customerPhone, ?string $shopPhone, string $message): string
    {
        $to = $this->normalizePhone($customerPhone)
            ?: $this->normalizePhone($shopPhone)
            ?: '';

        return 'https://wa.me/'.$to.'?text='.rawurlencode($message);
    }

    /**
     * Chat with the customer when their phone is known; the shop phone is
     * the fallback destination.
     */
    private function recipient(PrintOrder $order, string $shopPhone): string
    {
        $customerPhone = preg_replace('/\D+/', '', (string) ($order->customer?->phone_normalized ?: $order->customer?->phone)) ?: '';

        return $customerPhone !== '' ? $customerPhone : ($this->normalizePhone($shopPhone) ?? '');
    }

    private function normalizePhone(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';

        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '0')) {
            $digits = '233'.substr($digits, 1);
        }

        return $digits;
    }
}
