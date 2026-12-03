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
                PrintOrderStatus::Production,
                PrintOrderStatus::UnderReview,
                PrintOrderStatus::Cancelled,
            ],
            PrintOrderStatus::Confirmed => [
                PrintOrderStatus::AwaitingApproval,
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
        bool $collectionConfirmed = false,
        ?string $overrideReason = null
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

        if ($to === PrintOrderStatus::Confirmed && in_array($from, [PrintOrderStatus::NewRequest, PrintOrderStatus::UnderReview, PrintOrderStatus::NeedsInformation], true)) {
            throw ValidationException::withMessages([
                'status' => 'Accept this order through the price and pickup confirmation panel.',
            ]);
        }

        $skippedSteps = $this->isSkippedStep($order, $from, $to);
        if ($skippedSteps) {
            $canSkip = $actor->isShopOwner() || $actor->hasRole(RoleSlug::SystemAdministrator);
            if (! $canSkip) {
                throw ValidationException::withMessages([
                    'status' => 'Only an owner or admin can skip workflow steps.',
                ]);
            }
            if (blank($overrideReason)) {
                throw ValidationException::withMessages([
                    'override_reason' => 'Give a reason for skipping workflow steps.',
                ]);
            }
        }

        $proofOverride = false;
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

            if ($order->requiresDesignProof() && ! $this->hasApprovedProof($order)) {
                $canOverride = $actor->isShopOwner() || $actor->hasRole(RoleSlug::SystemAdministrator);
                if (! $canOverride || blank($overrideReason)) {
                    throw ValidationException::withMessages([
                        'status' => 'This job needs an approved customer proof before production.',
                    ]);
                }
                $proofOverride = true;
            }
        }

        $order->forceFill([
            'status' => $to,
            'next_action' => $this->defaultNextAction($to),
        ])->save();

        $historyNote = $to === PrintOrderStatus::Completed
            ? trim(($note ? $note.' · ' : '').'Customer collection confirmed')
            : $note;
        if ($skippedSteps && filled($overrideReason)) {
            $historyNote = trim(($historyNote ? $historyNote.' · ' : '').'Skipped steps. Reason: '.$overrideReason);
        }
        if ($proofOverride) {
            $historyNote = trim(($historyNote ? $historyNote.' · ' : '').'Started production without an approved proof. Reason: '.$overrideReason);
        }

        OrderStatusHistory::query()->create([
            'tenant_id' => $order->tenant_id,
            'print_order_id' => $order->id,
            'from_status' => $from,
            'to_status' => $to,
            'changed_by_user_id' => $actor->id,
            'note' => $historyNote,
        ]);

        return $order->refresh();
    }

    /**
     * Position on the forward pipeline used to detect skipped stages.
     */
    private function stageRank(PrintOrderStatus $status): int
    {
        return match ($status) {
            PrintOrderStatus::Confirmed => 1,
            PrintOrderStatus::AwaitingApproval => 2,
            PrintOrderStatus::Production => 3,
            PrintOrderStatus::ReadyForCollection => 4,
            PrintOrderStatus::Completed => 5,
            PrintOrderStatus::OnHold, PrintOrderStatus::Cancelled => -1,
            default => 0,
        };
    }

    /**
     * The stage staff are expected to move to next for this order.
     */
    private function expectedNext(PrintOrder $order, PrintOrderStatus $from): ?PrintOrderStatus
    {
        return match ($from) {
            PrintOrderStatus::NewRequest, PrintOrderStatus::UnderReview => PrintOrderStatus::Confirmed,
            PrintOrderStatus::NeedsInformation => PrintOrderStatus::UnderReview,
            PrintOrderStatus::Confirmed => $order->requiresDesignProof() && ! $this->hasApprovedProof($order)
                ? PrintOrderStatus::AwaitingApproval
                : PrintOrderStatus::Production,
            PrintOrderStatus::AwaitingApproval => PrintOrderStatus::Production,
            PrintOrderStatus::Production => PrintOrderStatus::ReadyForCollection,
            PrintOrderStatus::ReadyForCollection => PrintOrderStatus::Completed,
            PrintOrderStatus::OnHold => PrintOrderStatus::UnderReview,
            default => null,
        };
    }

    /**
     * A forward move that jumps over at least one pipeline stage without
     * being the expected next step (e.g. Accepted straight to Ready for
     * collection, or into production while a design proof is still owed).
     */
    private function isSkippedStep(PrintOrder $order, PrintOrderStatus $from, PrintOrderStatus $to): bool
    {
        $fromRank = $this->stageRank($from);
        $toRank = $this->stageRank($to);

        if ($toRank <= $fromRank || $toRank - $fromRank < 2) {
            return false;
        }

        return $to !== $this->expectedNext($order, $from);
    }

    private function hasApprovedProof(PrintOrder $order): bool
    {
        $latest = $order->latestProof();

        return $latest !== null && $latest->status === 'approved';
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
            $hasPayments = $order->hasPaymentLock();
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
            $hasPayments = $order->hasPaymentLock();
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
     * @return array{title: string, description: string, primary_status: ?string, primary_label: string, primary_anchor: ?string, primary_href: ?string, balance_due: ?string}
     */
    public function nextStepPanel(PrintOrder $order): array
    {
        $status = $order->status instanceof PrintOrderStatus
            ? $order->status
            : PrintOrderStatus::from((string) $order->status);

        $panel = function (string $title, string $description, ?PrintOrderStatus $primary, string $label, array $extra = []): array {
            return $extra + [
                'title' => $title,
                'description' => $description,
                'primary_status' => $primary?->value,
                'primary_label' => $label,
                'primary_anchor' => null,
                'primary_href' => null,
                'balance_due' => null,
            ];
        };

        if (in_array($status, [PrintOrderStatus::NewRequest, PrintOrderStatus::UnderReview], true)) {
            return $panel(
                'Review and accept order',
                'Check the specification, then confirm the price and pickup in the panel above to accept. Or ask the customer for more information.',
                null,
                'Accept order',
                ['primary_anchor' => '#accept-order-heading'],
            );
        }

        if ($status === PrintOrderStatus::NeedsInformation) {
            return $panel(
                'Waiting for customer',
                'Mark the information as received to resume the review.',
                PrintOrderStatus::UnderReview,
                'Mark information received',
            );
        }

        if ($status === PrintOrderStatus::Confirmed) {
            if ($order->quoted_amount === null) {
                return $panel(
                    'Confirm price',
                    'A confirmed price is required before this order can move forward.',
                    null,
                    'Confirm price',
                );
            }

            $proofApproved = $order->latestProof()?->status === 'approved';
            if ($order->requiresDesignProof() && ! $proofApproved) {
                return $panel(
                    'Design and proof needed',
                    'This job needs a design proof approved by the customer before production.',
                    PrintOrderStatus::AwaitingApproval,
                    'Start design and proof',
                );
            }

            $shop = Company::query()->find($order->tenant_id);
            $depositDue = $shop ? $this->deposits->depositRequiredAmount($order, $shop) : 0.0;
            if ($depositDue > 0 && (float) $order->amount_paid + 0.009 < $depositDue) {
                return $panel(
                    'Deposit needed',
                    'Collect the deposit before starting production.',
                    null,
                    'Record payment',
                    ['primary_href' => route('payments.record.order', $order)],
                );
            }

            return $panel(
                'Start production',
                'Price and payment look ready. Move this job into production.',
                PrintOrderStatus::Production,
                'Start production',
            );
        }

        if ($status === PrintOrderStatus::AwaitingApproval) {
            $latestProof = $order->latestProof();
            $proofState = $latestProof?->status;

            if ($proofState === 'approved') {
                return $panel(
                    'Proof approved',
                    'The customer approved the latest proof. Start production when ready.',
                    PrintOrderStatus::Production,
                    'Start production',
                );
            }

            if ($proofState === 'pending') {
                return $panel(
                    'Waiting for proof approval',
                    'Proof v'.$latestProof->version.' was sent to the customer. They can approve it or request changes from the tracking link.',
                    null,
                    'View proof',
                    ['primary_anchor' => '#review'],
                );
            }

            return $panel(
                'Send proof to customer',
                'Upload the design proof and send it to the customer for approval before production.',
                null,
                'Send proof',
                ['primary_anchor' => '#review'],
            );
        }

        if ($status === PrintOrderStatus::OnHold) {
            return $panel(
                'Resolve the hold',
                'Resume the order review after the hold reason is resolved.',
                PrintOrderStatus::UnderReview,
                'Resume order',
            );
        }

        if ($status === PrintOrderStatus::Production) {
            return $panel(
                'Finish the job',
                'When printing is done, mark the order ready for collection.',
                PrintOrderStatus::ReadyForCollection,
                'Mark ready for collection',
            );
        }

        if ($status === PrintOrderStatus::ReadyForCollection) {
            $balance = (float) $order->balanceDue();

            return $panel(
                'Hand over to customer',
                $balance > 0
                    ? 'Balance due GH₵ '.number_format($balance, 2).'. Record the payment, then mark the order completed once the customer collects.'
                    : 'When the customer collects, mark the order completed.',
                PrintOrderStatus::Completed,
                'Complete order',
                ['balance_due' => $balance > 0 ? number_format($balance, 2) : null],
            );
        }

        return $panel(
            $this->defaultNextAction($status),
            'Use the controls below to update status, pickup time, or price.',
            null,
            'Update below',
        );
    }
}
