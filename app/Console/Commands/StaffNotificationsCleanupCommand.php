<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('relata:notifications-cleanup {--days=30 : Delete staff notifications older than this many days}')]
#[Description('Delete staff notification events older than the retention window')]
class StaffNotificationsCleanupCommand extends Command
{
    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $deleted = DB::table('notifications')
            ->where('created_at', '<', now()->subDays($days))
            ->delete();

        $this->info("Deleted {$deleted} notification(s) older than {$days} days.");

        return self::SUCCESS;
    }
}
