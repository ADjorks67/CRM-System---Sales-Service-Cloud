<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Database\Factories\QuotationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'tenant_id',
    'print_order_id',
    'customer_id',
    'reference',
    'status',
    'subtotal',
    'total',
    'currency',
    'line_items',
    'valid_until',
    'sent_at',
])]
class Quotation extends Model
{
    /** @use HasFactory<QuotationFactory> */
    use BelongsToTenant, HasFactory;

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'total' => 'decimal:2',
            'line_items' => 'array',
            'valid_until' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }

    public function printOrder(): BelongsTo
    {
        return $this->belongsTo(PrintOrder::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
