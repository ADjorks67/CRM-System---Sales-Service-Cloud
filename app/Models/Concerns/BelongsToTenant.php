<?php

namespace App\Models\Concerns;

use App\Models\Company;
use App\Scopes\TenantScope;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(function (Model $model): void {
            if ($model->getAttribute('tenant_id') !== null) {
                return;
            }

            $model->setAttribute('tenant_id', app(TenantContext::class)->check());
        });
    }

    /**
     * Route model binding runs before route middleware, so hydrate TenantContext from the
     * session user when needed (otherwise TenantScope returns zero rows → 404).
     */
    public function resolveRouteBinding($value, $field = null): ?Model
    {
        $this->ensureTenantContextFromAuth();

        return $this->resolveRouteBindingQuery($this, $value, $field)->first();
    }

    protected function ensureTenantContextFromAuth(): void
    {
        $context = app(TenantContext::class);

        if ($context->id() !== null || $context->isBypassed()) {
            return;
        }

        $user = auth()->user();

        if ($user?->company_id) {
            $context->set((int) $user->company_id);
        }
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'tenant_id');
    }

    public function company(): BelongsTo
    {
        return $this->tenant();
    }
}
