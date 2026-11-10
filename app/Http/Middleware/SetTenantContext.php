<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class SetTenantContext
{
    public function __construct(private readonly TenantContext $tenants) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->company_id !== null) {
            $this->tenants->set((int) $user->company_id);
            $this->setDatabaseTenant((int) $user->company_id);
        }

        try {
            return $next($request);
        } finally {
            $this->tenants->clear();
            $this->clearDatabaseTenant();
        }
    }

    private function setDatabaseTenant(int $tenantId): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        try {
            DB::statement("select set_config('app.current_tenant_id', ?, true)", [(string) $tenantId]);
        } catch (Throwable) {
            // Helper / RLS role may not be provisioned yet — app TenantScope remains authoritative.
        }
    }

    private function clearDatabaseTenant(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        try {
            DB::statement("select set_config('app.current_tenant_id', '', true)");
        } catch (Throwable) {
            // ignore
        }
    }
}
