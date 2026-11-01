<?php

namespace App\Http\Controllers\Api;

use App\Enums\PrintOrderStatus;
use App\Http\Controllers\Controller;
use App\Models\PrintOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TodayDashboardPollController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $since = $request->date('since') ?? now()->subMinutes(2);

        $newOrders = PrintOrder::query()
            ->with('customer:id,name,phone')
            ->where('created_at', '>=', $since)
            ->orderByDesc('created_at')
            ->limit(20)
            ->get(['id', 'reference', 'status', 'customer_id', 'created_at', 'job_type']);

        return response()->json([
            'generated_at' => now()->toIso8601String(),
            'new_request_count' => PrintOrder::query()->where('status', PrintOrderStatus::NewRequest)->count(),
            'new_orders' => $newOrders->map(fn (PrintOrder $order): array => [
                'id' => $order->id,
                'reference' => $order->reference,
                'status' => $order->status?->value ?? $order->status,
                'job_type' => $order->job_type,
                'customer' => $order->customer?->name,
                'created_at' => $order->created_at?->toIso8601String(),
            ]),
        ]);
    }
}
