<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Enums\PaymentRecordingStatus;
use App\Models\Concerns\BelongsToTenant;
use Database\Factories\OrderPaymentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'tenant_id',
    'print_order_id',
    'amount',
    'currency',
    'method',
    'paid_at',
    'recorded_by_user_id',
    'reference',
    'notes',
    'recording_status',
    'entry_type',
    'reverses_payment_id',
    'confirmation_email_sent_at',
    'gateway',
    'provider',
    'provider_reference',
    'provider_payload',
])]
class OrderPayment extends Model
{
    /** @use HasFactory<OrderPaymentFactory> */
    use BelongsToTenant, HasFactory;

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'paid_at' => 'datetime',
            'method' => PaymentMethod::class,
            'recording_status' => PaymentRecordingStatus::class,
            'confirmation_email_sent_at' => 'datetime',
            'provider_payload' => 'array',
        ];
    }

    public function printOrder(): BelongsTo
    {
        return $this->belongsTo(PrintOrder::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_user_id');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(OrderPaymentHistory::class);
    }

    public function reversedPayment(): BelongsTo
    {
        return $this->belongsTo(OrderPayment::class, 'reverses_payment_id');
    }

    public function reversal(): HasMany
    {
        return $this->hasMany(OrderPayment::class, 'reverses_payment_id');
    }

    /**
     * Payments that count toward the order's paid totals: real payment
     * entries in a money-counting state. Reversal rows and reversed,
     * rejected or pending claims never count.
     */
    public function scopeCounted(Builder $query): Builder
    {
        return $query
            ->where('entry_type', 'payment')
            ->whereIn('recording_status', [
                PaymentRecordingStatus::Recorded->value,
                PaymentRecordingStatus::Confirmed->value,
            ]);
    }
}
