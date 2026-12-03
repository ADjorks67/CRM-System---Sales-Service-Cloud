<?php

namespace App\Console\Commands;

use App\Models\OrderFile;
use App\Support\Storage\TenantFilePath;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

#[Signature('relata:repair-order-file-paths')]
#[Description('Give OrderFile rows that share a storage path their own copies (safe to re-run)')]
class RelataRepairOrderFilePathsCommand extends Command
{
    public function handle(TenantFilePath $paths): int
    {
        $shared = OrderFile::withoutGlobalScopes()
            ->whereNotIn('path', ['', 'pending'])
            ->select('disk', 'path')
            ->groupBy('disk', 'path')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        if ($shared->isEmpty()) {
            $this->info('No shared order file paths found.');

            return self::SUCCESS;
        }

        $repaired = 0;

        foreach ($shared as $group) {
            $files = OrderFile::withoutGlobalScopes()
                ->where('disk', $group->disk)
                ->where('path', $group->path)
                ->orderBy('id')
                ->with(['printOrder' => fn ($query) => $query->withoutGlobalScopes()->with('tenant')])
                ->get();

            // Keep the oldest row on the shared path; every later row gets its
            // own copy so retention cleanup of one order cannot break another.
            foreach ($files->slice(1) as $file) {
                $order = $file->printOrder;
                $tenant = $order?->tenant;
                if ($order === null || $tenant === null) {
                    $this->warn("Skipped file {$file->id}: missing order or tenant.");

                    continue;
                }

                $newPath = $paths->forOrderFile($tenant, $order, $file->id)
                    .$this->extensionFor($file);

                $disk = Storage::disk($file->disk ?: 'tenant_files');
                if ($disk->exists($group->path)) {
                    $disk->copy($group->path, $newPath);
                }

                $file->forceFill(['path' => $newPath])->save();
                $repaired++;
                $this->line("Repaired file {$file->id} (order {$order->reference}).");
            }
        }

        $this->info("Repaired {$repaired} shared file path(s).");

        return self::SUCCESS;
    }

    private function extensionFor(OrderFile $file): string
    {
        $extension = pathinfo((string) $file->original_name, PATHINFO_EXTENSION)
            ?: pathinfo((string) $file->path, PATHINFO_EXTENSION);

        $extension = strtolower((string) preg_replace('/[^a-z0-9]/', '', (string) $extension));

        return $extension !== '' ? '.'.$extension : '';
    }
}
