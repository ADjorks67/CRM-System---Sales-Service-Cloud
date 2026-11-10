<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'tenant_id',
    'user_id',
    'branch_id',
    'role_id',
    'is_active',
    'activated_at',
    'deactivated_at',
    'deactivated_by_user_id',
])]
class StaffBranchAssignment extends Model
{
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'activated_at' => 'datetime',
            'deactivated_at' => 'datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'tenant_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function deactivate(?User $actor = null): void
    {
        $this->forceFill([
            'is_active' => false,
            'deactivated_at' => now(),
            'deactivated_by_user_id' => $actor?->id,
        ])->save();
    }

    public function activate(): void
    {
        $this->forceFill([
            'is_active' => true,
            'activated_at' => $this->activated_at ?? now(),
            'deactivated_at' => null,
            'deactivated_by_user_id' => null,
        ])->save();
    }
}
