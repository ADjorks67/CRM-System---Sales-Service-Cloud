<?php

namespace App\Http\Controllers\Payments;

use App\Contracts\PaymentGateway;
use App\Enums\PaymentMethod;
use App\Enums\PaymentRecordingStatus;
use App\Enums\PrintOrderStatus;
use App\Enums\RoleSlug;
use App\Http\Controllers\Controller;
use App\Http\Requests\Payments\RecordManualPaymentRequest;
use App\Http\Requests\Payments\ReversePaymentRequest;
use App\Models\OrderPayment;
use App\Models\OrderPaymentHistory;
use App\Models\PrintOrder;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use App\Services\Notifications\PaymentConfirmationNotifier;
use App\Services\Orders\DepositGateService;
use App\Services\Payments\OrderPaymentCalculator;
use App\Services\Payments\PaymentReversalService;
use App\Services\Receipts\OrderReceiptService;
use App\Support\SubmissionGuard;
use App\Support\Tenancy\ActiveBranch;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PaymentController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenants,
        private readonly PaymentConfirmationNotifier $paymentEmails,
        private readonly EntitlementService $entitlements,
        private readonly ActiveBranch $activeBranch,
        private readonly OrderPaymentCalculator $calculator,
        private readonly OrderReceiptService $receipts,
        private readonly DepositGateService $deposits,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $this->authorizePaymentDesk($user);

        $orderFilter = null;
        if ($request->filled('order')) {
            $orderFilter = $this->visibleOrders($user)
                ->with([
                    'customer',
                    'branch',
                    'payments.recordedBy',
                    'payments.histories.changedBy',
                ])
                ->findOrFail($request->integer('order'));
        }

        $statusGroups = [
            'pending' => [PaymentRecordingStatus::AwaitingConfirmation],
            'confirmed' => [PaymentRecordingStatus::Confirmed, PaymentRecordingStatus::Recorded],
            'rejected' => [PaymentRecordingStatus::Rejected],
        ];
        $selectedStatus = $request->query('status', 'pending');
        abort_unless(is_string($selectedStatus) && array_key_exists($selectedStatus, $statusGroups), 404);

        $counts = [];
        $payments = null;
        if ($orderFilter === null) {
            foreach ($statusGroups as $status => $recordingStatuses) {
                $counts[$status] = $this->visiblePayments($user)
                    ->whereIn('recording_status', array_map(
                        fn (PaymentRecordingStatus $recordingStatus): string => $recordingStatus->value,
                        $recordingStatuses
                    ))
                    ->count();
            }

            $payments = $this->visiblePayments($user)
                ->whereIn('recording_status', array_map(
                    fn (PaymentRecordingStatus $recordingStatus): string => $recordingStatus->value,
                    $statusGroups[$selectedStatus]
                ))
                ->with(['printOrder.customer', 'printOrder.branch'])
                ->paginate(25)
                ->withQueryString();
        }

        return view('payments.index', [
            'payments' => $payments,
            'counts' => $counts,
            'selectedStatus' => $selectedStatus,
            'orderFilter' => $orderFilter,
            'orderDepositRequired' => $orderFilter && $user->company
                ? $this->deposits->depositRequiredAmount($orderFilter, $user->company)
                : 0.0,
        ]);
    }

    public function recordOrders(Request $request): View
    {
        $user = $request->user();
        $this->authorizePaymentDesk($user);

        $orders = $this->visibleOrders($user)
            ->where('status', '!=', PrintOrderStatus::Cancelled->value)
            ->whereNotNull('quoted_amount')
            ->whereColumn('quoted_amount', '>', 'amount_paid')
            ->with(['customer', 'branch'])
            ->latest()
            ->when($request->filled('q'), function (Builder $query) use ($request): void {
                $search = $request->string('q')->toString();
                $query->where(function (Builder $orders) use ($search): void {
                    $orders->where('reference', 'ilike', "%{$search}%")
                        ->orWhereHas('customer', function (Builder $customers) use ($search): void {
                            $customers->where('name', 'ilike', "%{$search}%")
                                ->orWhere('phone', 'ilike', "%{$search}%");
                        });

                    if (ctype_digit($search)) {
                        $orders->orWhereKey((int) $search)
                            ->orWhereHas('customer', fn (Builder $customers) => $customers->whereKey((int) $search));
                    }
                });
            })
            ->paginate(25)
            ->withQueryString();

        return view('payments.orders', compact('orders'));
    }

    public function createRecord(Request $request, PrintOrder $order): View|RedirectResponse
    {
        $user = $request->user();
        $this->authorize('managePayments', $order);
        abort_unless($this->canSeeBranch($user, $order), 404);

        if ($order->isFullyPaid()) {
            return redirect()
                ->route('orders.show', $order)
                ->with('error', 'This order is already paid in full — no payment is needed.');
        }

        $order->load(['customer', 'branch']);

        return view('payments.record', [
            'order' => $order,
            'paymentMethods' => PaymentMethod::allowedForPlan(
                $this->entitlements->hasGrowth($order->tenant)
            ),
        ]);
    }

    public function storeRecord(
        RecordManualPaymentRequest $request,
        PrintOrder $order,
        PaymentGateway $gateway
    ): RedirectResponse {
        $user = $request->user();
        $this->authorize('managePayments', $order);
        abort_unless($this->canSeeBranch($user, $order), 404);

        $validated = $request->validated();

        // Overpayments need owner approval and a logged reason; everyone
        // else is asked to split the payment or contact the owner.
        $amount = round((float) $validated['amount'], 2);
        $quoted = (float) ($order->quoted_amount ?? 0);
        $balance = max(0.0, $quoted - $this->calculator->paidTotal($order));
        if ($quoted > 0 && $amount > $balance + 0.009) {
            if (! $user->isShopOwner()) {
                throw ValidationException::withMessages([
                    'amount' => 'This is more than the GH₵ '.number_format($balance, 2).' balance. Only the shop owner can record an overpayment — ask them to do it with a reason.',
                ]);
            }
            $reason = trim((string) ($validated['overpayment_reason'] ?? ''));
            if ($reason === '') {
                throw ValidationException::withMessages([
                    'overpayment_reason' => 'This payment is more than the balance. Enter a reason so the overpayment is explained in the payment notes.',
                ]);
            }
            $validated['notes'] = trim(($validated['notes'] ?? '').' Overpayment reason: '.$reason);
        }

        $duplicateKey = 'staff-payment:'.$user->id.':'.$order->id.':'.md5((string) json_encode($validated));
        if (! app(SubmissionGuard::class)->claim($duplicateKey)) {
            return redirect()
                ->route('orders.show', $order)
                ->with('error', 'This looks like a duplicate, it was already saved.');
        }

        $payment = $gateway->recordPayment($order, $validated, $user);
        $this->paymentEmails->notifyOrderPaymentConfirmed($payment);

        $destination = $this->entitlements->hasGrowth($user->company)
            ? route('orders.show', $order)
            : route('payments.show', $payment);

        return redirect($destination)->with('success', 'Payment recorded.');
    }

    public function show(Request $request, OrderPayment $payment): View
    {
        $user = $request->user();
        $this->authorizePaymentDesk($user);
        $this->authorize('view', $payment->printOrder);
        abort_unless($this->canSeeBranch($user, $payment->printOrder), 404);
        $payment->load([
            'printOrder.customer',
            'printOrder.branch',
            'recordedBy',
            'reversal.recordedBy',
            'histories' => fn ($query) => $query->with('changedBy')->oldest(),
        ]);

        return view('payments.show', compact('payment'));
    }

    public function confirm(Request $request, OrderPayment $payment): RedirectResponse
    {
        return $this->decide($request, $payment, PaymentRecordingStatus::Confirmed);
    }

    public function reject(Request $request, OrderPayment $payment): RedirectResponse
    {
        return $this->decide($request, $payment, PaymentRecordingStatus::Rejected);
    }

    public function reverse(
        ReversePaymentRequest $request,
        OrderPayment $payment,
        PaymentReversalService $reversals,
    ): RedirectResponse {
        $user = $request->user();
        abort_unless($this->canSeeBranch($user, $payment->printOrder), 404);

        $duplicateKey = 'payment-reverse:'.$user->id.':'.$payment->id;
        if (! app(SubmissionGuard::class)->claim($duplicateKey)) {
            return redirect()
                ->route('payments.show', $payment)
                ->with('error', 'This looks like a duplicate, it was already saved.');
        }

        try {
            $reversals->reverse($payment, (string) $request->validated('reason'), $user);
        } catch (ValidationException $exception) {
            return back()->with('error', collect($exception->errors())->flatten()->first());
        }

        return redirect()
            ->route('payments.show', $payment)
            ->with('success', 'Payment reversed. The order balance was updated.');
    }

    private function decide(Request $request, OrderPayment $payment, PaymentRecordingStatus $decision): RedirectResponse
    {
        $user = $request->user();
        $this->authorizePaymentDesk($user);
        $this->authorize('decidePayments', $payment->printOrder);
        abort_unless($this->canSeeBranch($user, $payment->printOrder), 404);

        $reason = $decision === PaymentRecordingStatus::Rejected
            ? $request->validate([
                'reason' => ['required', 'string', 'max:500'],
            ])['reason']
            : null;

        $duplicateKey = 'payment-decision:'.$user->id.':'.$payment->id.':'.$decision->value.':'.md5((string) $reason);
        if (! app(SubmissionGuard::class)->claim($duplicateKey)) {
            return redirect()
                ->route('payments.show', $payment)
                ->with('error', 'This looks like a duplicate, it was already saved.');
        }

        $changed = DB::transaction(function () use ($payment, $decision, $reason, $user): bool {
            $lockedPayment = OrderPayment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($lockedPayment->recording_status !== PaymentRecordingStatus::AwaitingConfirmation) {
                return false;
            }

            $lockedPayment->forceFill([
                'recording_status' => $decision,
                'recorded_by_user_id' => $user->id,
            ])->save();
            OrderPaymentHistory::query()->create([
                'tenant_id' => $lockedPayment->tenant_id,
                'order_payment_id' => $lockedPayment->id,
                'from_status' => PaymentRecordingStatus::AwaitingConfirmation->value,
                'to_status' => $decision->value,
                'changed_by_user_id' => $user->id,
                'rejection_reason' => $reason,
            ]);

            if ($decision === PaymentRecordingStatus::Confirmed) {
                $order = PrintOrder::query()->whereKey($lockedPayment->print_order_id)->lockForUpdate()->firstOrFail();
                $this->calculator->recalculate($order);
                $this->receipts->sync($order, $user);
            }

            return true;
        });

        if (! $changed) {
            return redirect()->route('payments.show', $payment)->with('error', 'This payment has already been reviewed.');
        }

        if ($decision === PaymentRecordingStatus::Confirmed) {
            $this->paymentEmails->notifyOrderPaymentConfirmed($payment->fresh());
        }

        $message = $decision === PaymentRecordingStatus::Confirmed ? 'Payment confirmed.' : 'Payment rejected.';

        return redirect()->route('payments.show', $payment)->with('success', $message);
    }

    private function visiblePayments(User $user): Builder
    {
        $tenantId = $this->tenants->check();

        return $this->activeBranch
            ->applyToPayments(
                OrderPayment::query()->where('tenant_id', $tenantId),
                $this->activeBranch->idFor($user),
                $tenantId
            )
            ->orderByRaw("CASE WHEN recording_status = 'awaiting_confirmation' THEN 0 ELSE 1 END")
            ->latest('paid_at');
    }

    private function visibleOrders(User $user): Builder
    {
        $tenantId = $this->tenants->check();

        return $this->activeBranch->applyToOrders(
            PrintOrder::query()->where('tenant_id', $tenantId),
            $this->activeBranch->idFor($user),
            $tenantId
        );
    }

    private function canSeeBranch(User $user, PrintOrder $order): bool
    {
        $branchId = $this->activeBranch->idFor($user);

        return $branchId === null || (int) $branchId === (int) $order->branch_id;
    }

    private function authorizePaymentDesk(User $user): void
    {
        $slug = RoleSlug::tryFrom((string) ($user->role?->slug ?? ''));

        // Owners and assistants are shop-wide; branch managers and cashiers
        // must belong to a branch so the desk stays branch-scoped. Works on
        // both Starter and Growth.
        $deskRole = in_array($slug, [RoleSlug::ShopOwner, RoleSlug::ShopAssistant], true)
            || (in_array($slug, [RoleSlug::BranchManager, RoleSlug::Cashier], true)
                && $user->branch_id !== null);

        abort_unless($user->company_id !== null && $deskRole, 403);
    }
}
