<?php

namespace App\Models;

use Database\Factories\PlanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'code',
    'tier',
    'name',
    'branch_limit',
    'storage_limit_gb',
    'monthly_order_limit',
    'staff_limit',
    'price_ghs',
    'currency',
    'billing_interval',
    'is_active',
    'checkout_enabled',
    'features',
])]
class Plan extends Model
{
    /** @use HasFactory<PlanFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'branch_limit' => 'integer',
            'storage_limit_gb' => 'integer',
            'monthly_order_limit' => 'integer',
            'staff_limit' => 'integer',
            'price_ghs' => 'decimal:2',
            'is_active' => 'boolean',
            'checkout_enabled' => 'boolean',
            'features' => 'array',
        ];
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function isGrowth(): bool
    {
        return $this->tier === 'growth' || $this->code === 'growth';
    }

    public function formattedPrice(): ?string
    {
        if ((float) $this->price_ghs <= 0) {
            return null;
        }

        return 'GH₵ '.number_format((float) $this->price_ghs, 2);
    }
}
