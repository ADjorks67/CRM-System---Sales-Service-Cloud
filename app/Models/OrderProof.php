<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Database\Factories\OrderProofFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'tenant_id',
    'print_order_id',
    'version',
    'disk',
    'path',
    'original_name',
    'status',
    'customer_comment',
    'responded_at',
])]
class OrderProof extends Model
{
    /** @use HasFactory<OrderProofFactory> */
    use BelongsToTenant, HasFactory;

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'responded_at' => 'datetime',
        ];
    }

    public function printOrder(): BelongsTo
    {
        return $this->belongsTo(PrintOrder::class);
    }
}
