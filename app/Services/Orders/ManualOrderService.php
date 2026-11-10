<?php

namespace App\Services\Orders;

use App\Enums\PrintOrderStatus;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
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
