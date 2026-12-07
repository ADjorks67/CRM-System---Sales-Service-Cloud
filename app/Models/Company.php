<?php

namespace App\Models;

use Database\Factories\CompanyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

#[Fillable([
    'name',
    'slug',
    'storage_hash',
    'phone',
    'setup_completed',
    'orders_paused',
    'settings',
    'accepted_terms_version',
    'accepted_terms_at',
    'growth_interest_at',
])]
class Company extends Model
{
    /** @use HasFactory<CompanyFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'setup_completed' => 'boolean',
            'orders_paused' => 'boolean',
            'settings' => 'array',
            'accepted_terms_at' => 'datetime',
            'growth_interest_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Company $company): void {
            if (blank($company->slug)) {
                $company->slug = static::uniqueSlugFromName($company->name);
            }

            if (blank($company->storage_hash)) {
                $company->storage_hash = hash('sha256', (string) Str::uuid());
            }
        });
    }

    public static function uniqueSlugFromName(string $name): string
    {
        $base = Str::slug(Str::limit($name, 60, '')) ?: 'shop';
        $slug = $base;
        $i = 1;

        while (static::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i;
            $i++;
        }

        return $slug;
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class, 'tenant_id');
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class, 'tenant_id');
    }

    public function printOrders(): HasMany
    {
        return $this->hasMany(PrintOrder::class, 'tenant_id');
    }

    public function subscription(): HasOne
    {
        return $this->hasOne(Subscription::class, 'tenant_id');
    }

    public function primaryBranch(): ?Branch
    {
        return $this->branches()->where('is_primary', true)->first()
            ?? $this->branches()->orderBy('id')->first();
    }
}
