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
    'public_token',
    'status',
    'subtotal',
    'total',
    'discount',
    'currency',
    'line_items',
    'valid_until',
    'notes',
    'sent_at',
    'issued_by_user_id',
    'signature_path',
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
            'discount' => 'decimal:2',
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

    public function issuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by_user_id');
    }

    /**
     * Mark accepted and push the total onto the linked order's price.
     * Shared by the staff action and the public accept link.
     */
    public function markAccepted(?int $actorId, string $note): void
    {
        $this->forceFill(['status' => 'accepted'])->save();

        if ($this->print_order_id) {
            $order = PrintOrder::query()->find($this->print_order_id);
            if ($order) {
                $order->forceFill(['quoted_amount' => $this->total])->save();
                OrderStatusHistory::query()->create([
                    'tenant_id' => $order->tenant_id,
                    'print_order_id' => $order->id,
                    'from_status' => $order->status,
                    'to_status' => $order->status,
                    'changed_by_user_id' => $actorId,
                    'note' => $note.' — price set from quotation '.$this->reference,
                ]);
            }
        }
    }
}
