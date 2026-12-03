<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * The artwork question changed from a Yes/No to a three-way design
     * answer. Stored job-type field definitions, order specifications and
     * original-request snapshots are rewritten so old orders keep working.
     * Every step only touches rows that still hold the old shape, so the
     * migration is safe to run twice.
     */
    public function up(): void
    {
        $this->convertJobTypeFields();
        $this->convertOrderSpecifications();
        $this->convertOriginalRequests();
    }

    public function down(): void
    {
        // The old Yes/No wording cannot represent the three-way answer, so
        // there is no faithful rollback. New values are left in place.
    }

    private function convertJobTypeFields(): void
    {
        DB::table('job_types')->orderBy('id')->chunkById(100, function ($types): void {
            foreach ($types as $type) {
                $fields = json_decode((string) $type->fields, true);
                if (! is_array($fields)) {
                    continue;
                }

                $changed = false;
                foreach ($fields as $index => $field) {
                    if (! is_array($field) || ($field['key'] ?? null) !== 'has_artwork') {
                        continue;
                    }

                    $fields[$index] = [
                        'key' => 'has_artwork',
                        'label' => 'Do you have a design ready?',
                        'type' => 'select',
                        'options' => [
                            ['value' => 'ready', 'label' => 'Yes, I have my design ready'],
                            ['value' => 'draft', 'label' => 'I have a draft, please tidy it up'],
                            ['value' => 'design', 'label' => 'No, please design it for me'],
                        ],
                        'required' => (bool) ($field['required'] ?? true),
                        'help' => $field['help'] ?? null,
                        'show_if' => $field['show_if'] ?? null,
                    ];
                    $changed = true;
                }

                if ($changed) {
                    DB::table('job_types')->where('id', $type->id)->update([
                        'fields' => json_encode($fields),
                        'updated_at' => now(),
                    ]);
                }
            }
        });
    }

    private function convertOrderSpecifications(): void
    {
        DB::table('print_orders')->orderBy('id')->chunkById(100, function ($orders): void {
            foreach ($orders as $order) {
                $specifications = json_decode((string) $order->specifications, true);
                if (! is_array($specifications)) {
                    continue;
                }

                $converted = $this->convertArtworkValue($specifications['has_artwork'] ?? null);
                if ($converted === null) {
                    continue;
                }

                $specifications['has_artwork'] = $converted;

                DB::table('print_orders')->where('id', $order->id)->update([
                    'specifications' => json_encode($specifications),
                    'updated_at' => now(),
                ]);
            }
        });
    }

    private function convertOriginalRequests(): void
    {
        DB::table('print_orders')->orderBy('id')->chunkById(100, function ($orders): void {
            foreach ($orders as $order) {
                if ($order->original_request === null) {
                    continue;
                }

                $snapshot = json_decode((string) $order->original_request, true);
                if (! is_array($snapshot) || ! isset($snapshot['specifications']) || ! is_array($snapshot['specifications'])) {
                    continue;
                }

                $converted = $this->convertArtworkValue($snapshot['specifications']['has_artwork'] ?? null);
                if ($converted === null) {
                    continue;
                }

                $snapshot['specifications']['has_artwork'] = $converted;

                DB::table('print_orders')->where('id', $order->id)->update([
                    'original_request' => json_encode($snapshot),
                    'updated_at' => now(),
                ]);
            }
        });
    }

    private function convertArtworkValue(mixed $value): ?string
    {
        return match ($value) {
            'yes' => 'ready',
            'no' => 'design',
            default => null,
        };
    }
};
