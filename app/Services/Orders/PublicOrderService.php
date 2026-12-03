<?php

namespace App\Services\Orders;

use App\Enums\PrintOrderStatus;
use App\Models\BlockedPhone;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\OrderStatusHistory;
use App\Models\PrintOrder;
use App\Services\Notifications\StaffNotificationService;
use App\Support\Phone;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PublicOrderService
{
    public function __construct(
        private readonly TenantContext $tenants,
        private readonly OrderArtworkService $artwork,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, UploadedFile>  $files
     */
    public function submit(Company $shop, array $data, array $files = [], ?UploadedFile $voiceNote = null): PrintOrder
    {
        return $this->tenants->runAs((int) $shop->id, function () use ($shop, $data, $files, $voiceNote): PrintOrder {
            return DB::transaction(function () use ($shop, $data, $files, $voiceNote): PrintOrder {
                $branch = $this->resolveBranch($shop, $data['branch_id'] ?? null);
                $phoneNormalized = Phone::normalizeGhana((string) $data['phone']);

                if (BlockedPhone::query()
                    ->where('tenant_id', $shop->id)
                    ->where('phone_normalized', $phoneNormalized)
                    ->exists()) {
                    throw ValidationException::withMessages([
                        'phone' => 'This phone number cannot place orders with this shop.',
                    ]);
                }

                $customer = Customer::query()->firstOrCreate(
                    [
                        'tenant_id' => $shop->id,
                        'phone_normalized' => $phoneNormalized,
                    ],
                    [
                        'name' => $data['name'],
                        'phone' => $data['phone'],
                        'email' => $data['email'] ?? null,
                    ],
                );

                $customer->fill([
                    'name' => $data['name'],
                    'phone' => $data['phone'],
                    'email' => $data['email'] ?? $customer->email,
                ])->save();

                $specifications = $data['specifications'] ?? null;
                $specFiles = $data['spec_files'] ?? [];

                if (filled($data['delivery_address'] ?? null)) {
                    $specifications = array_merge($specifications ?? [], [
                        'delivery_address' => $data['delivery_address'],
                    ]);
                }

                $order = PrintOrder::query()->create([
                    'tenant_id' => $shop->id,
                    'branch_id' => $branch->id,
                    'customer_id' => $customer->id,
                    'reference' => $this->uniqueReference($shop->id),
                    'tracking_token' => Str::random(48),
                    'status' => PrintOrderStatus::NewRequest,
                    'job_type' => $data['job_type'],
                    'quantity' => (int) ($data['quantity'] ?? 1),
                    'specifications' => $specifications,
                    'instructions' => $data['instructions'] ?? null,
                    'fulfillment_preference' => $data['fulfillment_preference'] ?? 'collect',
                    'requested_deadline_at' => $data['requested_deadline_at'] ?? null,
                    'currency' => 'GHS',
                    'payment_status' => 'unpaid',
                    'consent_at' => now(),
                    'consent_text' => $data['consent_text'] ?? 'Customer consented to order processing.',
                ]);

                // Field-level file uploads become part of the agreed details.
                $specFileNames = [];
                foreach ($specFiles as $fieldKey => $upload) {
                    if (! $upload instanceof UploadedFile) {
                        continue;
                    }

                    $stored = $this->artwork->attachOne($shop, $order, $upload, 'customer');
                    $specFileNames[(string) $fieldKey] = $stored->original_name;
                }

                if ($specFileNames !== []) {
                    $specifications = array_merge($specifications ?? [], $specFileNames);
                    $order->forceFill(['specifications' => $specifications])->save();
                }

                $voiceNoteFile = null;
                if ($voiceNote instanceof UploadedFile) {
                    $voiceNoteFile = $this->artwork->attachOne($shop, $order, $voiceNote, 'customer');
                    $extension = pathinfo((string) $voiceNoteFile->original_name, PATHINFO_EXTENSION);
                    $voiceNoteFile->forceFill([
                        'original_name' => 'Voice note'.($extension !== '' ? '.'.$extension : ''),
                    ])->save();
                }

                // Snapshot the customer's original submission; staff edits never touch it.
                $order->forceFill([
                    'original_request' => [
                        'job_type' => $data['job_type'],
                        'quantity' => (int) ($data['quantity'] ?? 1),
                        'specifications' => $specifications,
                        'instructions' => $data['instructions'] ?? null,
                        'fulfillment_preference' => $data['fulfillment_preference'] ?? 'collect',
                        'requested_deadline_at' => $data['requested_deadline_at'] ?? null,
                        'delivery_address' => $data['delivery_address'] ?? null,
                        'voice_note' => $voiceNoteFile?->original_name,
                        'source' => 'public',
                    ],
                ])->save();

                OrderStatusHistory::query()->create([
                    'tenant_id' => $shop->id,
                    'print_order_id' => $order->id,
                    'from_status' => null,
                    'to_status' => PrintOrderStatus::NewRequest,
                    'note' => 'Public order submitted',
                ]);

                $this->artwork->attachMany($shop, $order, $files, 'customer');

                app(StaffNotificationService::class)->orderSubmitted($order);

                return $order->fresh(['customer', 'branch', 'files']) ?? $order;
            });
        });
    }

    private function resolveBranch(Company $shop, mixed $branchId): Branch
    {
        if ($branchId) {
            $branch = Branch::query()
                ->where('tenant_id', $shop->id)
                ->whereKey($branchId)
                ->first();

            if ($branch) {
                return $branch;
            }
        }

        $primary = $shop->primaryBranch();

        if ($primary === null) {
            return Branch::query()->create([
                'tenant_id' => $shop->id,
                'name' => 'Main',
                'slug' => 'main',
                'is_primary' => true,
            ]);
        }

        return $primary;
    }

    private function uniqueReference(int $tenantId): string
    {
        do {
            $reference = 'RL-'.Str::upper(Str::random(4));
        } while (
            PrintOrder::query()
                ->where('tenant_id', $tenantId)
                ->where('reference', $reference)
                ->exists()
        );

        return $reference;
    }
}
