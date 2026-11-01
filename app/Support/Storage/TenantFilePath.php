<?php

namespace App\Support\Storage;

use App\Models\Company;
use App\Models\PrintOrder;
use Illuminate\Support\Str;

class TenantFilePath
{
    /**
     * Build a non-sensitive private object path.
     * Authorization must be enforced separately — the hash is not an access token.
     */
    public function forOrderFile(Company $tenant, PrintOrder $order, int|string $fileId): string
    {
        $tenantHash = $tenant->storage_hash ?: hash('sha256', 'tenant-'.$tenant->id);
        $orderToken = $order->tracking_token;

        return sprintf(
            'tenants/%s/orders/%s/files/%s',
            $tenantHash,
            $orderToken,
            (string) $fileId
        );
    }

    public function temporaryUploadKey(Company $tenant): string
    {
        $tenantHash = $tenant->storage_hash ?: hash('sha256', 'tenant-'.$tenant->id);

        return sprintf('tenants/%s/tmp/%s', $tenantHash, (string) Str::uuid());
    }
}
