<?php

namespace App\Support\Tenancy;

use App\Models\Company;
use RuntimeException;

class TenantContext
{
    private ?int $tenantId = null;

    private bool $bypass = false;

    public function id(): ?int
    {
        return $this->tenantId;
    }

    public function check(): int
    {
        if ($this->tenantId === null) {
            throw new RuntimeException('No active tenant context.');
        }

        return $this->tenantId;
    }

    public function set(?int $tenantId): void
    {
        $this->tenantId = $tenantId;
        $this->bypass = false;
    }

    public function setFromCompany(Company $company): void
    {
        $this->set($company->id);
    }

    public function clear(): void
    {
        $this->tenantId = null;
        $this->bypass = false;
    }

    public function isBypassed(): bool
    {
        return $this->bypass;
    }

    /**
     * Run a callback without the tenant scope. Use only for audited platform admin work.
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public function runWithoutTenant(callable $callback): mixed
    {
        $previousId = $this->tenantId;
        $previousBypass = $this->bypass;

        $this->bypass = true;
        $this->tenantId = null;

        try {
            return $callback();
        } finally {
            $this->tenantId = $previousId;
            $this->bypass = $previousBypass;
        }
    }

    /**
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public function runAs(int $tenantId, callable $callback): mixed
    {
        $previousId = $this->tenantId;
        $previousBypass = $this->bypass;

        $this->set($tenantId);

        try {
            return $callback();
        } finally {
            $this->tenantId = $previousId;
            $this->bypass = $previousBypass;
        }
    }
}
