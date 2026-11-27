<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'tenant_id',
    'key',
    'name',
    'sort_order',
    'is_active',
    'is_system',
    'uses_pickup',
    'uses_quantity',
    'delivery_label',
    'needs_design_review',
    'status_labels',
    'fields',
])]
class JobType extends Model
{
    use BelongsToTenant;

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_system' => 'boolean',
            'uses_pickup' => 'boolean',
            'uses_quantity' => 'boolean',
            'needs_design_review' => 'boolean',
            'status_labels' => 'array',
            'fields' => 'array',
        ];
    }

    public function hasOrders(): bool
    {
        return PrintOrder::withoutGlobalScopes()
            ->where('tenant_id', $this->tenant_id)
            ->where('job_type', $this->key)
            ->exists();
    }

    /**
     * Display label for an order status, when the job type overrides it.
     */
    public function statusLabel(string $status): ?string
    {
        $labels = $this->status_labels ?? [];
        $label = $labels[$status] ?? null;

        return is_string($label) && trim($label) !== '' ? $label : null;
    }
}
