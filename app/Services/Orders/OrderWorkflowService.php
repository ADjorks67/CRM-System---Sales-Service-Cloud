<?php

namespace App\Services\Orders;

use App\Enums\PrintOrderStatus;
use App\Enums\RoleSlug;
use App\Models\Branch;
use App\Models\Company;
use App\Models\OrderStatusHistory;
use App\Models\PrintOrder;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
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

    public function transition(
        PrintOrder $order,
        PrintOrderStatus $to,
        User $actor,
        ?string $note = null,
        bool $collectionConfirmed = false
    ): PrintOrder {
        $from = $order->status instanceof PrintOrderStatus
            ? $order->status
            : PrintOrderStatus::from((string) $order->status);

        if (! in_array($to, $this->allowedTransitions($from), true)) {
            throw ValidationException::withMessages([
                'status' => "Cannot move from {$from->label()} to {$to->label()}.",
            ]);
        }

        if ($to === PrintOrderStatus::Completed && ! $collectionConfirmed) {
            throw ValidationException::withMessages([
                'collection_confirmed' => 'Confirm that the customer collected the order before completing it.',
            ]);
        }

        if ($to === PrintOrderStatus::Confirmed && in_array($from, [PrintOrderStatus::NewRequest, PrintOrderStatus::UnderReview], true)) {
            throw ValidationException::withMessages([
                'status' => 'Accept this order through the price and pickup confirmation panel.',
            ]);
        }

        if ($to === PrintOrderStatus::Production) {
            $shop = Company::query()->find($order->tenant_id);
            if ($shop) {
                if ($order->quoted_amount === null) {
                    throw ValidationException::withMessages([
                        'status' => 'Confirm the quoted price before starting production.',
                    ]);
                }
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
            'note' => $to === PrintOrderStatus::Completed
                ? trim(($note ? $note.' · ' : '').'Customer collection confirmed')
                : $note,
        ]);

        return $order->refresh();
    }

    public function accept(
        PrintOrder $order,
        float $amount,
        ?Carbon $confirmedDeadlineAt,
        ?string $customerNote,
        ?string $changeReason,
        User $actor,
    ): PrintOrder {
        return DB::transaction(function () use ($order, $amount, $confirmedDeadlineAt, $customerNote, $changeReason, $actor): PrintOrder {
            $from = $order->status instanceof PrintOrderStatus
                ? $order->status
                : PrintOrderStatus::from((string) $order->status);

            if (! in_array(PrintOrderStatus::Confirmed, $this->allowedTransitions($from), true)) {
                throw ValidationException::withMessages(['status' => "Cannot accept an order from {$from->label()}."]);
            }

            if ($amount < 0) {
                throw ValidationException::withMessages(['quoted_amount' => 'Price cannot be negative.']);
            }

            $previousAmount = $order->quoted_amount === null ? null : round((float) $order->quoted_amount, 2);
            $nextAmount = round($amount, 2);
            $amountChanged = $previousAmount !== $nextAmount;
            $hasPayments = $order->payments()->exists();
            $isOwnerOrAdministrator = $actor->isShopOwner() || $actor->hasRole(RoleSlug::SystemAdministrator);

            if ($hasPayments && $amountChanged && ! $isOwnerOrAdministrator) {
                throw ValidationException::withMessages(['quoted_amount' => 'Only an owner or administrator can change the price after a payment is recorded.']);
            }

            if ($previousAmount !== null && $amountChanged && blank($changeReason)) {
                throw ValidationException::withMessages(['change_reason' => 'Give a reason for changing the confirmed price.']);
            }

            $requestedDeadlineAt = $order->requested_deadline_at;
            $nextDeadlineAt = $confirmedDeadlineAt ?? $requestedDeadlineAt;
            $previousDeadlineAt = $order->confirmed_deadline_at ?? $requestedDeadlineAt;

            $order->forceFill([
                'quoted_amount' => $nextAmount,
                'confirmed_deadline_at' => $nextDeadlineAt,
                'customer_note' => filled($customerNote) ? trim((string) $customerNote) : null,
                'status' => PrintOrderStatus::Confirmed,
                'next_action' => $this->defaultNextAction(PrintOrderStatus::Confirmed),
            ])->save();

            if ($amountChanged) {
                $priceNote = $previousAmount === null
                    ? 'Confirmed price: GH₵ '.number_format($nextAmount, 2)
                    : 'Price changed from GH₵ '.number_format($previousAmount, 2).' to GH₵ '.number_format($nextAmount, 2).'. Reason: '.trim((string) $changeReason);
                $this->recordActivity($order, $from, $from, $actor, $priceNote);
            }

            if ($requestedDeadlineAt !== null && $nextDeadlineAt !== null && ! $requestedDeadlineAt->equalTo($nextDeadlineAt)) {
                $this->recordActivity(
                    $order,
                    $from,
                    $from,
                    $actor,
                    'Pickup time changed from '.$this->pickupTimestamp($requestedDeadlineAt).' to '.$this->pickupTimestamp($nextDeadlineAt),
                );
            } elseif ($previousDeadlineAt === null && $nextDeadlineAt !== null) {
                $this->recordActivity($order, $from, $from, $actor, 'Pickup time confirmed: '.$this->pickupTimestamp($nextDeadlineAt));
            }

            $this->recordActivity($order, $from, PrintOrderStatus::Confirmed, $actor, 'Order accepted');

            return $order->refresh();
        });
    }

    public function reopen(PrintOrder $order, User $actor, ?string $note = null): PrintOrder
    {
        $from = $order->status instanceof PrintOrderStatus
            ? $order->status
            : PrintOrderStatus::from((string) $order->status);

        if (! in_array($from, [PrintOrderStatus::Completed, PrintOrderStatus::Cancelled], true)) {
            throw ValidationException::withMessages(['status' => 'Only completed or cancelled orders can be reopened.']);
        }

        $order->forceFill([
            'status' => PrintOrderStatus::NewRequest,
            'next_action' => $this->defaultNextAction(PrintOrderStatus::NewRequest),
        ])->save();

        OrderStatusHistory::query()->create([
            'tenant_id' => $order->tenant_id,
            'print_order_id' => $order->id,
            'from_status' => $from,
            'to_status' => PrintOrderStatus::NewRequest,
            'changed_by_user_id' => $actor->id,
            'note' => trim('Reopened by '.$actor->name.($note ? ': '.$note : '.')),
        ]);

        return $order->refresh();
    }

    public function confirmDeadline(PrintOrder $order, ?Carbon $when, User $actor): PrintOrder
    {
        return DB::transaction(function () use ($order, $when, $actor): PrintOrder {
            $previous = $order->confirmed_deadline_at ?? $order->requested_deadline_at;
            $order->forceFill([
                'confirmed_deadline_at' => $when,
                'next_action' => $order->next_action ?: 'Prepare for confirmed pickup',
            ])->save();

            if ($previous?->equalTo($when)) {
                return $order->refresh();
            }

            $note = $previous !== null && $when !== null
                ? 'Pickup time changed from '.$this->pickupTimestamp($previous).' to '.$this->pickupTimestamp($when)
                : ($when !== null
                    ? 'Pickup time confirmed: '.$this->pickupTimestamp($when)
                    : 'Pickup time cleared');
            $this->recordActivity($order, $order->status, $order->status, $actor, $note);

            return $order->refresh();
        });
    }

    public function confirmPrice(PrintOrder $order, float $amount, User $actor, ?string $reason = null): PrintOrder
    {
        if ($amount < 0) {
            throw ValidationException::withMessages([
                'quoted_amount' => 'Price cannot be negative.',
            ]);
        }

        return DB::transaction(function () use ($order, $amount, $actor, $reason): PrintOrder {
            $previousAmount = $order->quoted_amount === null ? null : round((float) $order->quoted_amount, 2);
            $nextAmount = round($amount, 2);
            $amountChanged = $previousAmount !== $nextAmount;
            $hasPayments = $order->payments()->exists();
            $isOwnerOrAdministrator = $actor->isShopOwner() || $actor->hasRole(RoleSlug::SystemAdministrator);

            if ($hasPayments && $amountChanged && ! $isOwnerOrAdministrator) {
                throw ValidationException::withMessages(['quoted_amount' => 'Only an owner or administrator can change the price after a payment is recorded.']);
            }

            if ($previousAmount !== null && $amountChanged && blank($reason)) {
                throw ValidationException::withMessages(['change_reason' => 'Give a reason for changing the confirmed price.']);
            }

            $order->forceFill([
                'quoted_amount' => $nextAmount,
                'next_action' => $order->next_action ?: 'Collect deposit or start production',
            ])->save();

            if ($amountChanged) {
                $note = $previousAmount === null
                    ? 'Confirmed price: GH₵ '.number_format($nextAmount, 2)
                    : 'Price changed from GH₵ '.number_format($previousAmount, 2).' to GH₵ '.number_format($nextAmount, 2).'. Reason: '.trim((string) $reason);
                $this->recordActivity($order, $order->status, $order->status, $actor, $note);
            }

            return $order->refresh();
        });
    }

    private function recordActivity(
        PrintOrder $order,
        PrintOrderStatus $from,
        PrintOrderStatus $to,
        User $actor,
        string $note,
    ): void {
        OrderStatusHistory::query()->create([
            'tenant_id' => $order->tenant_id,
            'print_order_id' => $order->id,
            'from_status' => $from,
            'to_status' => $to,
            'changed_by_user_id' => $actor->id,
            'note' => $note,
        ]);
    }

    private function pickupTimestamp(Carbon $pickup): string
    {
        return $pickup->copy()->timezone('Africa/Accra')->format('Y-m-d H:i');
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
            PrintOrderStatus::NewRequest => 'Review and accept order',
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
                'primary_status' => PrintOrderStatus::Confirmed->value,
                'primary_label' => 'Accept order',
            ];
        }

        if ($status === PrintOrderStatus::UnderReview) {
            return [
                'title' => 'Confirm details and accept',
                'description' => 'Confirm the price and pickup time, then accept this order.',
                'primary_status' => PrintOrderStatus::Confirmed->value,
                'primary_label' => 'Accept order',
            ];
        }

        if ($status === PrintOrderStatus::NeedsInformation) {
            return [
                'title' => 'Waiting for customer',
                'description' => 'Resume the review when the customer has provided the requested details.',
                'primary_status' => PrintOrderStatus::UnderReview->value,
                'primary_label' => 'Resume review',
            ];
        }

        if ($status === PrintOrderStatus::AwaitingApproval) {
            return [
                'title' => 'Waiting for proof approval',
                'description' => 'Move the approved proof into the accepted stage before production.',
                'primary_status' => PrintOrderStatus::Confirmed->value,
                'primary_label' => 'Accept approved proof',
            ];
        }

        if ($status === PrintOrderStatus::OnHold) {
            return [
                'title' => 'Resolve the hold',
                'description' => 'Resume the order review after the hold reason is resolved.',
                'primary_status' => PrintOrderStatus::UnderReview->value,
                'primary_label' => 'Resume order',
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
                'description' => 'A confirmed price is required before this order can start production.',
                'primary_status' => null,
                'primary_label' => 'Confirm price',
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
