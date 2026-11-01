<?php

namespace App\Services\Orders;

use App\Enums\PrintOrderStatus;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\OrderFile;
use App\Models\OrderStatusHistory;
use App\Models\PrintOrder;
use App\Support\Phone;
use App\Support\Storage\TenantFilePath;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class PublicOrderService
{
    public function __construct(
        private readonly TenantContext $tenants,
        private readonly TenantFilePath $paths,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, UploadedFile>  $files
     */
    public function submit(Company $shop, array $data, array $files = []): PrintOrder
    {
        return $this->tenants->runAs((int) $shop->id, function () use ($shop, $data, $files): PrintOrder {
            return DB::transaction(function () use ($shop, $data, $files): PrintOrder {
                $branch = $this->resolveBranch($shop, $data['branch_id'] ?? null);
                $phoneNormalized = Phone::normalizeGhana((string) $data['phone']);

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

                $order = PrintOrder::query()->create([
                    'tenant_id' => $shop->id,
                    'branch_id' => $branch->id,
                    'customer_id' => $customer->id,
                    'reference' => $this->uniqueReference($shop->id),
                    'tracking_token' => Str::random(48),
                    'status' => PrintOrderStatus::NewRequest,
                    'job_type' => $data['job_type'],
                    'quantity' => (int) ($data['quantity'] ?? 1),
                    'specifications' => $data['specifications'] ?? null,
                    'instructions' => $data['instructions'] ?? null,
                    'requested_deadline_at' => $data['requested_deadline_at'] ?? null,
                    'currency' => 'GHS',
                    'payment_status' => 'unpaid',
                    'consent_at' => now(),
                    'consent_text' => $data['consent_text'] ?? 'Customer consented to order processing.',
                ]);

                OrderStatusHistory::query()->create([
                    'tenant_id' => $shop->id,
                    'print_order_id' => $order->id,
                    'from_status' => null,
                    'to_status' => PrintOrderStatus::NewRequest,
                    'note' => 'Public order submitted',
                ]);

                foreach ($files as $upload) {
                    if (! $upload instanceof UploadedFile) {
                        continue;
                    }

                    $file = OrderFile::query()->create([
                        'tenant_id' => $shop->id,
                        'print_order_id' => $order->id,
                        'disk' => 'tenant_files',
                        'path' => 'pending',
                        'original_name' => $upload->getClientOriginalName(),
                        'mime_type' => $upload->getClientMimeType(),
                        'size_bytes' => $upload->getSize() ?: 0,
                        'kind' => 'artwork',
                    ]);

                    $path = $this->paths->forOrderFile($shop, $order, $file->id);
                    $extension = $upload->getClientOriginalExtension();
                    $stored = $path.($extension ? '.'.$extension : '');

                    Storage::disk('tenant_files')->putFileAs(
                        dirname($stored),
                        $upload,
                        basename($stored),
                    );

                    $file->forceFill(['path' => $stored])->save();
                }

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
