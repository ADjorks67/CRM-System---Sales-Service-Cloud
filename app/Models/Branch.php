<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Database\Factories\BranchFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'tenant_id',
    'name',
    'slug',
    'is_primary',
    'status',
    'activated_at',
    'phone',
    'address_line',
    'city',
    'settings',
])]
class Branch extends Model
{
    /** @use HasFactory<BranchFactory> */
    use BelongsToTenant, HasFactory;

    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
            'settings' => 'array',
            'activated_at' => 'datetime',
        ];
    }

    public function printOrders(): HasMany
    {
        return $this->hasMany(PrintOrder::class);
    }

    public function isLive(): bool
    {
        return ($this->status ?? 'live') === 'live';
    }

    public function isPending(): bool
    {
        return ($this->status ?? 'live') === 'pending';
    }

    public function isInactive(): bool
    {
        return ($this->status ?? 'live') === 'inactive';
    }
}
