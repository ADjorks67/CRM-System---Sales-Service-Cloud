<?php

namespace App\Services\Messaging;

use App\Models\PrintOrder;

class WhatsAppLinkBuilder
{
    public function forOrder(PrintOrder $order, string $shopPhone): string
    {
        $digits = preg_replace('/\D+/', '', $shopPhone) ?? '';
        if (str_starts_with($digits, '0')) {
            $digits = '233'.substr($digits, 1);
        }

        $customerPhone = $order->customer?->phone_normalized ?? $order->customer?->phone ?? '';
        $message = rawurlencode(
            "Hello {$order->customer?->name}, your Relata order {$order->reference} update: {$order->status?->label()}. Tracking: ".
            route('public.orders.track', [
                'shop' => $order->tenant?->slug ?? $order->company?->slug ?? 'shop',
                'token' => $order->tracking_token,
            ])
        );

        // Opens chat with the customer when possible; shopPhone used as fallback destination.
        $to = preg_replace('/\D+/', '', $customerPhone) ?: $digits;

        return 'https://wa.me/'.$to.'?text='.$message;
    }
}
