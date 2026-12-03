<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Database\Factories\OrderReceiptFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'tenant_id',
    'print_order_id',
    'receipt_number',
    'status',
    'issued_at',
    'issued_by_user_id',
    'signed_by_user_id',
    'signature_path',
    'voided_at',
    'voided_by_user_id',
    'void_reason',
    'supersedes_receipt_id',
])]
class OrderReceipt extends Model
{
    /** @use HasFactory<OrderReceiptFactory> */
    use BelongsToTenant, HasFactory;

    protected function casts(): array
    {
        return [
            'issued_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    public function printOrder(): BelongsTo
    {
        return $this->belongsTo(PrintOrder::class);
    }

    public function issuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by_user_id');
    }

    public function signedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_by_user_id');
    }

    public function voidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by_user_id');
    }

    public function supersedes(): BelongsTo
    {
        return $this->belongsTo(OrderReceipt::class, 'supersedes_receipt_id');
    }

    public function isVoided(): bool
    {
        return $this->status === 'void';
    }
}
