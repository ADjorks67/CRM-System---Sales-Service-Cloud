<?php

namespace App\Models;

use App\Enums\PrintOrderStatus;
use App\Models\Concerns\BelongsToTenant;
use Database\Factories\OrderStatusHistoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'tenant_id',
    'print_order_id',
    'from_status',
    'to_status',
    'changed_by_user_id',
    'note',
])]
class OrderStatusHistory extends Model
{
    /** @use HasFactory<OrderStatusHistoryFactory> */
    use BelongsToTenant, HasFactory;

    protected function casts(): array
    {
        return [
            'from_status' => PrintOrderStatus::class,
            'to_status' => PrintOrderStatus::class,
        ];
    }

    public function printOrder(): BelongsTo
    {
        return $this->belongsTo(PrintOrder::class);
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by_user_id');
    }
}
