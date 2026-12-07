<?php

namespace App\Services\Entitlements;

use App\Enums\PlanTier;
use App\Models\Plan;
use Illuminate\Support\Collection;

class PlanCatalog
{
    /**
     * Sync configured plans into the database without deleting history.
     */
    public function syncFromConfig(): void
    {
        foreach (config('relata.plans', []) as $code => $definition) {
            $price = $definition['price_ghs'] ?? null;
            $priceValue = is_numeric($price) ? (float) $price : 0.0;
            $checkoutEnabled = (bool) ($definition['checkout_enabled'] ?? false)
                && $priceValue > 0;

            Plan::query()->updateOrCreate(
                ['code' => (string) $code],
                [
                    'name' => (string) ($definition['name'] ?? ucfirst((string) $code)),
                    'tier' => (string) ($definition['tier'] ?? $code),
                    'branch_limit' => (int) ($definition['branch_limit'] ?? 1),
                    'storage_limit_gb' => (int) ($definition['storage_limit_gb'] ?? 5),
                    // 0 = unlimited; the column is kept for plan history but no longer enforced.
                    'monthly_order_limit' => (int) ($definition['monthly_order_limit'] ?? 0),
                    'staff_limit' => (int) ($definition['staff_limit'] ?? (($code === 'growth') ? 25 : 2)),
                    'price_ghs' => $priceValue,
                    'currency' => (string) ($definition['currency'] ?? 'GHS'),
                    'billing_interval' => (string) ($definition['billing_interval'] ?? 'monthly'),
                    'is_active' => true,
                    'checkout_enabled' => $checkoutEnabled,
                    'features' => $definition['features'] ?? [],
                ],
            );
        }
    }

    public function findByCode(string $code): ?Plan
    {
        $this->syncFromConfig();

        return Plan::query()->where('code', $code)->where('is_active', true)->first();
    }

    /**
     * @return Collection<int, Plan>
     */
    public function purchasablePlans(): Collection
    {
        $this->syncFromConfig();

        return Plan::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->get();
    }

    public function isCheckoutAvailable(Plan $plan): bool
    {
        return $plan->is_active
            && $plan->checkout_enabled
            && (float) $plan->price_ghs > 0;
    }

    public function growthAvailable(): bool
    {
        $growth = $this->findByCode(PlanTier::Growth->value);

        return (bool) config('relata.growth_enabled', false)
            && $growth !== null
            && $this->isCheckoutAvailable($growth);
    }
}
