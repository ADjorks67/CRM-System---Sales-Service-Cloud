<?php

namespace App\Services\Orders;

use App\Models\OrderFile;
use App\Models\PrintOrder;
use App\Support\Storage\TenantFilePath;
use Illuminate\Support\Facades\Storage;

/**
 * Copies an order's files onto brand-new storage paths owned by the target
 * order. Reorders must never share a path with the source order: retention
 * cleanup deletes files by path, so a shared path would break the copy.
 */
class OrderFileCloner
{
    public function __construct(private readonly TenantFilePath $paths) {}

    public function cloneInto(PrintOrder $source, PrintOrder $target): void
    {
        $tenant = $target->tenant ?? $source->tenant;
        abort_if($tenant === null, 500);

        foreach ($source->files()->get() as $file) {
            /** @var OrderFile $file */
            $clone = $target->files()->create([
                'tenant_id' => $target->tenant_id,
                'disk' => $file->disk,
                'path' => 'pending',
                'original_name' => $file->original_name,
                'mime_type' => $file->mime_type,
                'size_bytes' => $file->size_bytes,
                'kind' => $file->kind,
                'source' => $file->source,
                'visibility' => $file->visibility,
                'customer_label' => $file->customer_label,
                'order_proof_id' => null,
            ]);

            $newPath = $this->paths->forOrderFile($tenant, $target, $clone->id)
                .$this->extensionFor($file);

            $sourceDisk = Storage::disk($file->disk ?: 'tenant_files');
            if ($file->path !== '' && $file->path !== 'pending' && $sourceDisk->exists($file->path)) {
                $sourceDisk->copy($file->path, $newPath);
                $clone->forceFill(['path' => $newPath])->save();
            }
        }
    }

    private function extensionFor(OrderFile $file): string
    {
        $extension = pathinfo((string) $file->original_name, PATHINFO_EXTENSION)
            ?: pathinfo((string) $file->path, PATHINFO_EXTENSION);

        $extension = strtolower((string) preg_replace('/[^a-z0-9]/', '', (string) $extension));

        return $extension !== '' ? '.'.$extension : '';
    }
}
