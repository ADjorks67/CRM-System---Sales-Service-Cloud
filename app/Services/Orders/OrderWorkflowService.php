<?php

namespace App\Services\Orders;

use App\Enums\PrintOrderStatus;
use App\Models\Branch;
use App\Models\Company;
use App\Models\OrderStatusHistory;
use App\Models\PrintOrder;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class OrderWorkflowService
{
    public function __construct(private readonly DepositGateService $deposits) {}

    /**
     * @return list<PrintOrderStatus>
     */
    public function allowedTransitions(PrintOrderStatus $from): array
    {
        return match ($from) {
            PrintOrderStatus::NewRequest => [
                PrintOrderStatus::UnderReview,
                PrintOrderStatus::NeedsInformation,
                PrintOrderStatus::Confirmed,
                PrintOrderStatus::Cancelled,
            ],
            PrintOrderStatus::UnderReview => [
                PrintOrderStatus::NeedsInformation,
                PrintOrderStatus::AwaitingApproval,
                PrintOrderStatus::Confirmed,
                PrintOrderStatus::OnHold,
                PrintOrderStatus::Cancelled,
            ],
            PrintOrderStatus::NeedsInformation => [
                PrintOrderStatus::UnderReview,
                PrintOrderStatus::Confirmed,
                PrintOrderStatus::Cancelled,
            ],
            PrintOrderStatus::AwaitingApproval => [
                PrintOrderStatus::Confirmed,
                PrintOrderStatus::UnderReview,
                PrintOrderStatus::Cancelled,
            ],
            PrintOrderStatus::Confirmed => [
                PrintOrderStatus::Production,
                PrintOrderStatus::ReadyForCollection,
                PrintOrderStatus::OnHold,
                PrintOrderStatus::Cancelled,
            ],
            PrintOrderStatus::Production => [
                PrintOrderStatus::ReadyForCollection,
                PrintOrderStatus::AwaitingApproval,
                PrintOrderStatus::OnHold,
                PrintOrderStatus::Cancelled,
            ],
            PrintOrderStatus::ReadyForCollection => [
                PrintOrderStatus::Completed,
                PrintOrderStatus::OnHold,
            ],
            PrintOrderStatus::OnHold => [
                PrintOrderStatus::UnderReview,
                PrintOrderStatus::Confirmed,
                PrintOrderStatus::Production,
                PrintOrderStatus::Cancelled,
            ],
            PrintOrderStatus::Completed, PrintOrderStatus::Cancelled => [],
        };
    }

    public function transition(PrintOrder $order, PrintOrderStatus $to, User $actor, ?string $note = null): PrintOrder
    {
        $from = $order->status instanceof PrintOrderStatus
            ? $order->status
            : PrintOrderStatus::from((string) $order->status);

        if (! in_array($to, $this->allowedTransitions($from), true)) {
            throw ValidationException::withMessages([
                'status' => "Cannot move from {$from->label()} to {$to->label()}.",
            ]);
        }

        if ($to === PrintOrderStatus::Production) {
            $shop = Company::query()->find($order->tenant_id);
            if ($shop) {
                $this->deposits->assertCanEnterProduction($order, $shop);
            }
        }

        $order->forceFill([
            'status' => $to,
            'next_action' => $this->defaultNextAction($to),
        ])->save();

        OrderStatusHistory::query()->create([
            'tenant_id' => $order->tenant_id,
            'print_order_id' => $order->id,
            'from_status' => $from,
            'to_status' => $to,
            'changed_by_user_id' => $actor->id,
            'note' => $note,
        ]);

        return $order->refresh();
    }

    public function confirmDeadline(PrintOrder $order, Carbon $when, User $actor): PrintOrder
    {
        $order->forceFill([
            'confirmed_deadline_at' => $when,
            'next_action' => $order->next_action ?: 'Prepare for confirmed pickup',
        ])->save();

        OrderStatusHistory::query()->create([
            'tenant_id' => $order->tenant_id,
            'print_order_id' => $order->id,
            'from_status' => $order->status,
            'to_status' => $order->status,
            'changed_by_user_id' => $actor->id,
            'note' => 'Confirmed pickup: '.$when->timezone('Africa/Accra')->toDateTimeString(),
        ]);

        return $order->refresh();
    }

    public function confirmPrice(PrintOrder $order, float $amount, User $actor): PrintOrder
    {
        if ($amount < 0) {
            throw ValidationException::withMessages([
                'quoted_amount' => 'Price cannot be negative.',
            ]);
        }

        $order->forceFill([
            'quoted_amount' => round($amount, 2),
            'next_action' => $order->next_action ?: 'Collect deposit or start production',
        ])->save();

        OrderStatusHistory::query()->create([
            'tenant_id' => $order->tenant_id,
            'print_order_id' => $order->id,
            'from_status' => $order->status,
            'to_status' => $order->status,
            'changed_by_user_id' => $actor->id,
            'note' => 'Confirmed price: GH₵ '.number_format($amount, 2),
        ]);

        return $order->refresh();
    }

    /**
     * Move an order to another live branch in the same shop (RL-BRN-002).
     */
    public function transferBranch(PrintOrder $order, Branch $toBranch, User $actor): PrintOrder
    {
        if ((int) $toBranch->tenant_id !== (int) $order->tenant_id) {
            throw ValidationException::withMessages([
                'branch_id' => 'That branch does not belong to this shop.',
            ]);
        }

        if (! $toBranch->isLive()) {
            throw ValidationException::withMessages([
                'branch_id' => 'Orders can only move to a live branch.',
            ]);
        }

        if ((int) $order->branch_id === (int) $toBranch->id) {
            throw ValidationException::withMessages([
                'branch_id' => 'The order is already at that branch.',
            ]);
        }

        $from = Branch::query()->find($order->branch_id);
        $fromName = $from?->name ?? 'previous branch';
        $toName = $toBranch->name;

        $order->forceFill(['branch_id' => $toBranch->id])->save();

        OrderStatusHistory::query()->create([
            'tenant_id' => $order->tenant_id,
            'print_order_id' => $order->id,
            'from_status' => $order->status,
            'to_status' => $order->status,
            'changed_by_user_id' => $actor->id,
            'note' => "Transferred from {$fromName} to {$toName}",
        ]);

        return $order->refresh();
    }

    public function defaultNextAction(PrintOrderStatus $status): string
    {
        return match ($status) {
            PrintOrderStatus::NewRequest => 'Review request and confirm price',
            PrintOrderStatus::UnderReview => 'Confirm price and pickup time',
            PrintOrderStatus::NeedsInformation => 'Wait for customer reply',
            PrintOrderStatus::AwaitingApproval => 'Wait for proof approval',
            PrintOrderStatus::Confirmed => 'Start production',
            PrintOrderStatus::Production => 'Finish and quality-check',
            PrintOrderStatus::ReadyForCollection => 'Notify customer for collection',
            PrintOrderStatus::Completed => 'None',
            PrintOrderStatus::OnHold => 'Resolve hold reason',
            PrintOrderStatus::Cancelled => 'None',
        };
    }

    /**
     * Primary next-step CTA for the staff order page (RL-ORD-012).
     *
     * @return array{title: string, description: string, primary_status: ?string, primary_label: string}
     */
    public function nextStepPanel(PrintOrder $order): array
    {
        $status = $order->status instanceof PrintOrderStatus
            ? $order->status
            : PrintOrderStatus::from((string) $order->status);

        $paidEnough = in_array($order->payment_status, ['paid', 'partial'], true)
            || ((float) $order->amount_paid > 0);

        if ($status === PrintOrderStatus::NewRequest) {
            return [
                'title' => 'Review and confirm',
                'description' => 'Check the specification, confirm the pickup time and price, then move the order forward.',
                'primary_status' => PrintOrderStatus::UnderReview->value,
                'primary_label' => 'Start review',
            ];
        }

        if ($status === PrintOrderStatus::Confirmed && $paidEnough) {
            return [
                'title' => 'Start production',
                'description' => 'Price and payment look ready. Move this job into production.',
                'primary_status' => PrintOrderStatus::Production->value,
                'primary_label' => 'Start production',
            ];
        }

        if ($status === PrintOrderStatus::Confirmed && $order->quoted_amount === null) {
            return [
                'title' => 'Confirm price',
                'description' => 'Set the quoted price before production.',
                'primary_status' => null,
                'primary_label' => 'Confirm price below',
            ];
        }

        if ($status === PrintOrderStatus::Production) {
            return [
                'title' => 'Finish the job',
                'description' => 'When printing is done, mark the order ready for collection.',
                'primary_status' => PrintOrderStatus::ReadyForCollection->value,
                'primary_label' => 'Mark ready for collection',
            ];
        }

        if ($status === PrintOrderStatus::ReadyForCollection) {
            return [
                'title' => 'Hand over to customer',
                'description' => 'When the customer collects, mark the order completed.',
                'primary_status' => PrintOrderStatus::Completed->value,
                'primary_label' => 'Mark completed',
            ];
        }

        return [
            'title' => $this->defaultNextAction($status),
            'description' => 'Use the controls below to update status, pickup time, or price.',
            'primary_status' => null,
            'primary_label' => 'Update below',
        ];
    }
}
