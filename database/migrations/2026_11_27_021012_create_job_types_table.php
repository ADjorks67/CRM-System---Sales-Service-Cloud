<?php

use App\Services\JobTypes\JobTypeCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('companies')->cascadeOnDelete();
            $table->string('key', 60);
            $table->string('name', 120);
            $table->unsignedSmallInteger('sort_order')->default(100);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_system')->default(false);
            $table->boolean('uses_pickup')->default(true);
            $table->boolean('uses_quantity')->default(true);
            $table->string('delivery_label', 60)->nullable();
            $table->boolean('needs_design_review')->default(true);
            $table->json('status_labels')->nullable();
            $table->json('fields');
            $table->timestamps();

            $table->unique(['tenant_id', 'key']);
            $table->index(['tenant_id', 'is_active']);
        });

        Schema::table('print_orders', function (Blueprint $table) {
            $table->json('original_request')->nullable()->after('specifications');
        });

        // Seed built-in job types for every existing shop.
        $catalog = app(JobTypeCatalog::class);
        foreach (DB::table('companies')->pluck('id') as $tenantId) {
            $catalog->ensureDefaults((int) $tenantId);
        }

        // Preserve each existing order's submission as its original request.
        // specifications stays the agreed-details store; nothing is lost.
        DB::table('print_orders')
            ->whereNull('original_request')
            ->orderBy('id')
            ->chunkById(200, function ($orders): void {
                foreach ($orders as $order) {
                    DB::table('print_orders')
                        ->where('id', $order->id)
                        ->update([
                            'original_request' => json_encode([
                                'job_type' => $order->job_type,
                                'quantity' => $order->quantity,
                                'specifications' => $order->specifications === null
                                    ? null
                                    : json_decode($order->specifications, true),
                                'instructions' => $order->instructions,
                                'fulfillment_preference' => $order->fulfillment_preference,
                                'requested_deadline_at' => $order->requested_deadline_at,
                                'source' => 'legacy',
                            ]),
                        ]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('print_orders', function (Blueprint $table) {
            $table->dropColumn('original_request');
        });

        Schema::dropIfExists('job_types');
    }
};
