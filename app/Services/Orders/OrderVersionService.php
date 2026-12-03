<?php

namespace App\Services\Orders;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Lightweight change token for an order. Polling endpoints use this instead
 * of loading the order and its relations; the result is cached briefly so
 * many viewers of the same order share one set of reads.
 */
class OrderVersionService
{
    private const TTL_SECONDS = 15;

    /**
     * @return array{version: string, status: string}|null
     */
    public function forOrder(int $tenantId, int $orderId): ?array
    {
        return Cache::remember(
            "order-version:{$tenantId}:{$orderId}",
            self::TTL_SECONDS,
            fn (): ?array => $this->compute($tenantId, $orderId),
        );
    }

    /**
     * @return array{version: string, status: string}|null
     */
    private function compute(int $tenantId, int $orderId): ?array
    {
        $order = DB::table('print_orders')
            ->where('tenant_id', $tenantId)
            ->where('id', $orderId)
            ->first(['updated_at', 'status']);

        if ($order === null) {
            return null;
        }

        $parts = [
            'u' => (string) $order->updated_at,
            's' => (string) DB::table('order_status_histories')
                ->where('tenant_id', $tenantId)
                ->where('print_order_id', $orderId)
                ->max('id'),
            'p' => (string) DB::table('order_proofs')
                ->where('tenant_id', $tenantId)
                ->where('print_order_id', $orderId)
                ->max('id'),
            'm' => (string) DB::table('order_payments')
                ->where('tenant_id', $tenantId)
                ->where('print_order_id', $orderId)
                ->max('id'),
            'f' => (string) DB::table('order_files')
                ->where('tenant_id', $tenantId)
                ->where('print_order_id', $orderId)
                ->max('id'),
        ];

        return [
            'version' => implode('|', $parts),
            'status' => (string) $order->status,
        ];
    }
}
