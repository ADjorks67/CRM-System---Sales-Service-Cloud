<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Database\Factories\OrderFileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'tenant_id',
    'print_order_id',
    'order_proof_id',
    'disk',
    'path',
    'original_name',
    'mime_type',
    'size_bytes',
    'kind',
    'source',
    'visibility',
    'customer_label',
])]
class OrderFile extends Model
{
    /** @use HasFactory<OrderFileFactory> */
    use BelongsToTenant, HasFactory;

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
        ];
    }

    public function printOrder(): BelongsTo
    {
        return $this->belongsTo(PrintOrder::class);
    }

    public function proof(): BelongsTo
    {
        return $this->belongsTo(OrderProof::class, 'order_proof_id');
    }
}
