<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'event_key',
    'event_type',
    'reference',
    'processing_status',
    'subscription_checkout_id',
    'tenant_id',
    'payload_summary',
    'processed_at',
])]
class PaystackWebhookEvent extends Model
{
    protected function casts(): array
    {
        return [
            'payload_summary' => 'array',
            'processed_at' => 'datetime',
        ];
    }

    public function checkout(): BelongsTo
    {
        return $this->belongsTo(SubscriptionCheckout::class, 'subscription_checkout_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'tenant_id');
    }
}
