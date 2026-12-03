<?php

namespace App\Console\Commands;

use App\Services\Messaging\DailySummaryService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

#[Signature('relata:daily-summaries {--at= : Override "now" (Y-m-d H:i) interpreted in the shop timezone}')]
#[Description('Queue end-of-day summaries for Growth shops past their closing time')]
class RelataDailySummaryCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(DailySummaryService $summaries): int
    {
        $at = $this->option('at');
        $now = is_string($at) && $at !== ''
            ? Carbon::parse($at, DailySummaryService::TIMEZONE)
            : null;

        $sent = $summaries->sendDueSummaries($now);

        $this->info("Queued {$sent} daily summary email(s).");

        return self::SUCCESS;
    }
}
