<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Drop the legacy enterprise CRM tables. Relata only ships the
     * printing-shop workflow (orders, customers, payments, history,
     * insights, settings), so leads/accounts/contacts/opportunities,
     * cases, tasks, calendar events, dashboards, report builders,
     * imports attachments, API tokens and CRM search/share tables
     * are removed.
     */
    public function up(): void
    {
        $tables = [
            'attachments',
            'report_subscriptions',
            'dashboard_widgets',
            'dashboards',
            'saved_reports',
            'saved_searches',
            'record_shares',
            'recent_records',
            'recent_searches',
            'ownership_histories',
            'tasks',
            'events',
            'cases',
            'leads',
            'opportunity_stage_histories',
            'opportunities',
            'contacts',
            'api_tokens',
            'assistant_dismissals',
            'sharing_defaults',
            'picklists',
            'accounts',
        ];

        foreach ($tables as $table) {
            Schema::dropIfExists($table);
        }
    }

    public function down(): void
    {
        // CRM tables are intentionally not recreated.
    }
};
