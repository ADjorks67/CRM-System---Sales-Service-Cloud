<?php

namespace App\Services\Pricing;

use App\Models\Company;
use App\Models\PriceListItem;

class PriceEstimateService
{
    /**
     * @return array{amount: float, label: string, provisional: true}|null
     */
    public function estimate(Company $shop, string $jobType, int $quantity): ?array
    {
        $item = PriceListItem::withoutGlobalScopes()
            ->where('tenant_id', $shop->id)
            ->where('job_type', $jobType)
            ->where('is_active', true)
            ->orderBy('id')
            ->first();

        if ($item === null) {
            return null;
        }

        return [
            'amount' => round((float) $item->unit_price * max(1, $quantity), 2),
            'label' => $item->label,
            'provisional' => true,
        ];
    }
}
