<?php

namespace App\Console\Commands;

use App\Models\OrderFile;
use App\Models\PrintOrder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

#[Signature('relata:retention-cleanup {--days=30 : Days after collection/completion before artwork purge}')]
#[Description('Purge Relata tmp uploads and artwork past retention (RL-FIL-003)')]
class RelataRetentionCleanupCommand extends Command
{
    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $disk = Storage::disk('tenant_files');

        // Temporary uploads under tmp/ older than 24 hours.
        foreach ($disk->allFiles('tmp') as $path) {
            $lastModified = $disk->lastModified($path);
            if ($lastModified !== false && $lastModified < now()->subDay()->getTimestamp()) {
                $disk->delete($path);
                $this->line("Deleted tmp: {$path}");
            }
        }

        $cutoff = now()->subDays($days);
        $orders = PrintOrder::withoutGlobalScopes()
            ->whereIn('status', ['completed', 'cancelled'])
            ->where('updated_at', '<', $cutoff)
            ->with(['files' => fn ($query) => $query->withoutGlobalScopes()])
            ->limit(500)
            ->get();

        foreach ($orders as $order) {
            foreach ($order->files as $file) {
                /** @var OrderFile $file */
                if ($file->kind !== 'artwork') {
                    continue;
                }

                // Never delete a storage path still referenced by another row
                // (legacy reorders used to share paths between orders).
                $stillReferenced = OrderFile::withoutGlobalScopes()
                    ->where('disk', $file->disk)
                    ->where('path', $file->path)
                    ->whereKeyNot($file->id)
                    ->exists();

                if (! $stillReferenced && $disk->exists($file->path)) {
                    $disk->delete($file->path);
                }

                $file->delete();
                $this->line("Purged artwork for order {$order->reference}");
            }
        }

        return self::SUCCESS;
    }
}
