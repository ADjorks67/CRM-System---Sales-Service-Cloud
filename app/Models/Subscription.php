<?php

namespace App\Models;

use App\Enums\SubscriptionStatus;
use Database\Factories\SubscriptionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'tenant_id',
    'plan_id',
    'status',
    'starts_at',
    'ends_at',
    'cancelled_at',
    'renews_at',
    'extra_branches',
    'paystack_customer_code',
    'last_payment_reference',
])]
class Subscription extends Model
{
    /** @use HasFactory<SubscriptionFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'renews_at' => 'datetime',
            'extra_branches' => 'integer',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'tenant_id');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function branchAllowance(): int
    {
        $included = (int) ($this->plan?->branch_limit ?? 0);
        $extraCap = (int) config('relata.starter_extra_branch_limit', 2);
        $tier = $this->plan?->tier ?? $this->plan?->code;

        if ($tier === 'growth') {
            // Included Growth branches + paid extras only (extras increment after verified Paystack).
            return $included + (int) $this->extra_branches;
        }

        // Starter capacity is 1 included + up to N extras (RL-BRN-012), including pending.
        return $included + $extraCap;
    }

    public function isActive(): bool
    {
        return $this->status === SubscriptionStatus::Active->value
            && ($this->ends_at === null || $this->ends_at->isFuture());
    }

    public function statusEnum(): ?SubscriptionStatus
    {
        return SubscriptionStatus::tryFrom((string) $this->status);
    }
}
