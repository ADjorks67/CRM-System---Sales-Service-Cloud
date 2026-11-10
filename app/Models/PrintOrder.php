<?php

namespace App\Models;

use App\Enums\PrintOrderStatus;
use App\Models\Concerns\BelongsToTenant;
use Database\Factories\PrintOrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'tenant_id',
    'branch_id',
    'assigned_to_user_id',
    'customer_id',
    'reference',
    'tracking_token',
    'status',
    'job_type',
    'quantity',
    'specifications',
    'instructions',
    'fulfillment_preference',
    'requested_deadline_at',
    'confirmed_deadline_at',
    'quoted_amount',
    'deposit_override_percent',
    'amount_paid',
    'currency',
    'payment_status',
    'next_action',
    'consent_at',
    'consent_text',
])]
class PrintOrder extends Model
{
    /** @use HasFactory<PrintOrderFactory> */
    use BelongsToTenant, HasFactory;

    protected function casts(): array
    {
        return [
            'status' => PrintOrderStatus::class,
            'specifications' => 'array',
            'requested_deadline_at' => 'datetime',
            'confirmed_deadline_at' => 'datetime',
            'quoted_amount' => 'decimal:2',
            'deposit_override_percent' => 'decimal:2',
            'amount_paid' => 'decimal:2',
            'consent_at' => 'datetime',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to_user_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function files(): HasMany
    {
        return $this->hasMany(OrderFile::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(OrderPayment::class);
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class);
    }

    public function proofs(): HasMany
    {
        return $this->hasMany(OrderProof::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'tenant_id');
    }

    public function balanceDue(): string
    {
        $quoted = (float) ($this->quoted_amount ?? 0);
        $paid = (float) $this->amount_paid;

        return number_format(max(0, $quoted - $paid), 2, '.', '');
    }

    public function amountPaidFormatted(): string
    {
        return number_format((float) $this->amount_paid, 2, '.', '');
    }

    public function isFullyPaid(): bool
    {
        $quoted = (float) ($this->quoted_amount ?? 0);
        $paid = (float) $this->amount_paid;

        return $quoted > 0 && $paid + 0.009 >= $quoted;
    }
}
