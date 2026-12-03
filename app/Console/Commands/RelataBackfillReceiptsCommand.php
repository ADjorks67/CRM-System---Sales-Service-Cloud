<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\PrintOrder;
use App\Services\Payments\OrderPaymentCalculator;
use App\Services\Receipts\OrderReceiptService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('relata:backfill-receipts')]
#[Description('Issue receipts for orders that are already fully paid. Safe to re-run.')]
class RelataBackfillReceiptsCommand extends Command
{
    public function handle(OrderReceiptService $receipts, OrderPaymentCalculator $calculator, TenantContext $tenants): int
    {
        $issued = 0;
        $skipped = 0;

        Company::query()->select('id')->orderBy('id')->chunkById(100, function ($companies) use (&$issued, &$skipped, $receipts, $calculator, $tenants): void {
            foreach ($companies as $company) {
                $tenants->runAs((int) $company->id, function () use (&$issued, &$skipped, $receipts, $calculator, $company): void {
                    PrintOrder::withoutGlobalScopes()
                        ->where('tenant_id', $company->id)
                        ->where('payment_status', 'paid')
                        ->orderBy('id')
                        ->chunkById(100, function ($orders) use (&$issued, &$skipped, $receipts, $calculator): void {
                            foreach ($orders as $order) {
                                // Only issue when the counted payments really
                                // cover the total; stored flags can drift.
                                $quoted = (float) ($order->quoted_amount ?? 0);
                                if ($quoted <= 0 || $calculator->paidTotal($order) + 0.009 < $quoted) {
                                    $skipped++;

                                    continue;
                                }

                                DB::transaction(function () use ($order, $receipts, &$issued): void {
                                    if ($receipts->sync($order) !== null) {
                                        $issued++;
                                    }
                                });
                            }
                        });
                });
            }
        });

        $this->info("Receipts issued: {$issued}. Skipped: {$skipped}.");

        return self::SUCCESS;
    }
}
