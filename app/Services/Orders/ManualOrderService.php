<?php

namespace App\Services\Orders;

use App\Enums\PrintOrderStatus;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\OrderFile;
use App\Models\OrderStatusHistory;
use App\Models\PrintOrder;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ManualOrderService
{
    public function __construct(private readonly OrderWorkflowService $workflow) {}

    /**
     * @param  array{name: string, phone: string, what_they_want: string, branch_id?: int|null}  $data
     */
    public function create(Company $shop, User $actor, array $data): PrintOrder
    {
        return DB::transaction(function () use ($shop, $actor, $data): PrintOrder {
            $phoneNormalized = Phone::normalizeGhana($data['phone']);

            $customer = Customer::query()->firstOrCreate(
                [
                    'tenant_id' => $shop->id,
                    'phone_normalized' => $phoneNormalized,
                ],
                [
                    'name' => $data['name'],
                    'phone' => $data['phone'],
                ],
            );

            $customer->fill([
                'name' => $data['name'],
                'phone' => $data['phone'],
            ])->save();

            $branch = $this->resolveBranch($shop, $data['branch_id'] ?? null);

            $order = PrintOrder::query()->create([
                'tenant_id' => $shop->id,
                'branch_id' => $branch->id,
                'customer_id' => $customer->id,
                'reference' => $this->uniqueReference((int) $shop->id),
                'tracking_token' => Str::random(48),
                'status' => PrintOrderStatus::NewRequest,
                'job_type' => 'other',
                'quantity' => 1,
                'instructions' => $data['what_they_want'],
                'currency' => 'GHS',
                'payment_status' => 'unpaid',
                'next_action' => $this->workflow->defaultNextAction(PrintOrderStatus::NewRequest),
                'consent_at' => now(),
                'consent_text' => 'Walk-in / WhatsApp order entered by shop staff.',
                'original_request' => [
                    'job_type' => 'other',
                    'quantity' => 1,
                    'specifications' => null,
                    'instructions' => $data['what_they_want'],
                    'fulfillment_preference' => null,
                    'requested_deadline_at' => null,
                    'source' => 'staff',
                ],
            ]);

            OrderStatusHistory::query()->create([
                'tenant_id' => $shop->id,
                'print_order_id' => $order->id,
                'from_status' => null,
                'to_status' => PrintOrderStatus::NewRequest,
                'changed_by_user_id' => $actor->id,
                'note' => 'Manual order entry',
            ]);

            return $order;
        });
    }

    public function reorder(PrintOrder $previous, User $actor): PrintOrder
    {
        abort_unless($previous->status === PrintOrderStatus::Completed, 404);
        abort_unless((int) $previous->tenant_id === (int) $actor->company_id, 404);

        return DB::transaction(function () use ($previous, $actor): PrintOrder {
            $shop = Company::query()->findOrFail($previous->tenant_id);
            $order = PrintOrder::query()->create([
                'tenant_id' => $previous->tenant_id,
                'branch_id' => (Branch::query()->whereKey($previous->branch_id)->where('tenant_id', $shop->id)->first()
                    ?? $this->resolveBranch($shop, null))->id,
                'customer_id' => $previous->customer_id,
                'reference' => $this->uniqueReference((int) $previous->tenant_id),
                'tracking_token' => Str::random(48),
                'status' => PrintOrderStatus::NewRequest,
                'job_type' => $previous->job_type,
                'quantity' => $previous->quantity,
                'specifications' => $previous->specifications,
                'original_request' => $previous->original_request,
                'instructions' => $previous->instructions,
                'fulfillment_preference' => $previous->fulfillment_preference,
                'currency' => $previous->currency ?: 'GHS',
                'payment_status' => 'unpaid',
                'amount_paid' => 0,
                'next_action' => $this->workflow->defaultNextAction(PrintOrderStatus::NewRequest),
                'consent_at' => now(),
                'consent_text' => 'Reordered from '.$previous->reference,
            ]);

            OrderStatusHistory::query()->create([
                'tenant_id' => $order->tenant_id,
                'print_order_id' => $order->id,
                'from_status' => null,
                'to_status' => PrintOrderStatus::NewRequest,
                'changed_by_user_id' => $actor->id,
                'note' => 'Reordered from '.$previous->reference,
            ]);

            $previous->files()->get()->each(function (OrderFile $file) use ($order): void {
                $order->files()->create([
                    'tenant_id' => $order->tenant_id,
                    'disk' => $file->disk,
                    'path' => $file->path,
                    'original_name' => $file->original_name,
                    'mime_type' => $file->mime_type,
                    'size_bytes' => $file->size_bytes,
                    'kind' => $file->kind,
                    'source' => $file->source,
                    'visibility' => $file->visibility,
                    'customer_label' => $file->customer_label,
                ]);
            });

            return $order;
        });
    }

    private function resolveBranch(Company $shop, mixed $branchId): Branch
    {
        if ($branchId) {
            $branch = Branch::query()->whereKey($branchId)->first();
            if ($branch) {
                return $branch;
            }
        }

        return $shop->primaryBranch() ?? Branch::query()->create([
            'tenant_id' => $shop->id,
            'name' => 'Main',
            'slug' => 'main',
            'is_primary' => true,
        ]);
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
