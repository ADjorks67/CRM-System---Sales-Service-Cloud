<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'tenant_id',
    'subscription_id',
    'branch_id',
    'staff_branch_assignment_id',
    'initiated_by_user_id',
    'type',
    'role_slug',
    'quantity',
    'unit_price_ghs',
    'amount_ghs',
    'currency',
    'reference',
    'idempotency_key',
    'status',
    'paystack_access_code',
    'authorization_url',
    'paid_at',
    'failed_at',
    'failure_reason',
    'metadata',
])]
class SubscriptionAddOnCharge extends Model
{
    public const TYPE_EXTRA_BRANCH = 'extra_branch';

    public const TYPE_EXTRA_DESIGNER = 'extra_designer';

    public const TYPE_EXTRA_PRODUCTION = 'extra_production';

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'unit_price_ghs' => 'decimal:2',
            'amount_ghs' => 'decimal:2',
            'paid_at' => 'datetime',
            'failed_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'tenant_id');
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(StaffBranchAssignment::class, 'staff_branch_assignment_id');
    }

    public function isPaid(): bool
    {
        return $this->status === 'paid';
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }
}
