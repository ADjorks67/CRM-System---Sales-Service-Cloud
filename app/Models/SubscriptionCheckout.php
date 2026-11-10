<?php

namespace App\Models;

use Database\Factories\SubscriptionCheckoutFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'tenant_id',
    'plan_id',
    'initiated_by_user_id',
    'reference',
    'status',
    'amount',
    'currency',
    'billing_interval',
    'paystack_access_code',
    'authorization_url',
    'paid_at',
    'confirmation_email_sent_at',
    'failed_at',
    'abandoned_at',
    'failure_reason',
    'metadata',
])]
class SubscriptionCheckout extends Model
{
    /** @use HasFactory<SubscriptionCheckoutFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'paid_at' => 'datetime',
            'confirmation_email_sent_at' => 'datetime',
            'failed_at' => 'datetime',
            'abandoned_at' => 'datetime',
            'metadata' => 'array',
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

    public function initiatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'initiated_by_user_id');
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function isPaid(): bool
    {
        return $this->status === 'paid';
    }
}
