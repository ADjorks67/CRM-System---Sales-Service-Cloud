<?php

namespace App\Http\Controllers\Payments;

use App\Contracts\PaymentGateway;
use App\Enums\PaymentRecordingStatus;
use App\Enums\PrintOrderStatus;
use App\Enums\RoleSlug;
use App\Http\Controllers\Controller;
use App\Http\Requests\Payments\RecordManualPaymentRequest;
use App\Models\OrderPayment;
use App\Models\OrderPaymentHistory;
use App\Models\PrintOrder;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use App\Services\Notifications\PaymentConfirmationNotifier;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class PaymentController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenants,
        private readonly PaymentConfirmationNotifier $paymentEmails,
        private readonly EntitlementService $entitlements,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $this->authorizePaymentDesk($user);

        $statusGroups = [
            'pending' => [PaymentRecordingStatus::AwaitingConfirmation],
            'confirmed' => [PaymentRecordingStatus::Confirmed, PaymentRecordingStatus::Recorded],
            'rejected' => [PaymentRecordingStatus::Rejected],
        ];
        $selectedStatus = $request->query('status', 'pending');
        abort_unless(is_string($selectedStatus) && array_key_exists($selectedStatus, $statusGroups), 404);

        $counts = [];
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

        return view('payments.index', [
            'payments' => $payments,
            'counts' => $counts,
            'selectedStatus' => $selectedStatus,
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

    public function createRecord(Request $request, PrintOrder $order): View
    {
        $user = $request->user();
        $this->authorize('managePayments', $order);
        abort_unless($this->canSeeBranch($user, $order), 404);
        $order->load(['customer', 'branch']);

        return view('payments.record', compact('order'));
    }

    public function storeRecord(
        RecordManualPaymentRequest $request,
        PrintOrder $order,
        PaymentGateway $gateway
    ): RedirectResponse {
        $user = $request->user();
        $this->authorize('managePayments', $order);
        abort_unless($this->canSeeBranch($user, $order), 404);

        $payment = $gateway->recordPayment($order, $request->validated(), $user);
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

    private function decide(Request $request, OrderPayment $payment, PaymentRecordingStatus $decision): RedirectResponse
    {
        $user = $request->user();
        $this->authorizePaymentDesk($user);
        $this->authorize('managePayments', $payment->printOrder);
        abort_unless($this->canSeeBranch($user, $payment->printOrder), 404);

        $reason = $decision === PaymentRecordingStatus::Rejected
            ? $request->validate([
                'reason' => ['required', 'string', 'max:500'],
            ])['reason']
            : null;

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
                $this->recalculateOrderPayments($order);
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

    private function recalculateOrderPayments(PrintOrder $order): void
    {
        $paid = (float) $order->payments()->whereIn('recording_status', [
            PaymentRecordingStatus::Recorded->value,
            PaymentRecordingStatus::Confirmed->value,
        ])->sum('amount');
        $quoted = (float) ($order->quoted_amount ?? 0);
        $status = $paid > 0 && $quoted > 0 && $paid + 0.009 >= $quoted
            ? 'paid'
            : ($paid > 0 ? 'partial' : 'unpaid');

        $order->forceFill(['amount_paid' => $paid, 'payment_status' => $status])->save();
    }

    private function visiblePayments(User $user): Builder
    {
        return OrderPayment::query()
            ->where('tenant_id', $this->tenants->check())
            ->whereHas('printOrder', function (Builder $orders) use ($user): void {
                if ($user->branch_id !== null && ! $user->isShopOwner()) {
                    $orders->where('branch_id', $user->branch_id);
                }

                if ($branchId = session('relata.active_branch_id')) {
                    $orders->where('branch_id', (int) $branchId);
                }
            })
            ->orderByRaw("CASE WHEN recording_status = 'awaiting_confirmation' THEN 0 ELSE 1 END")
            ->latest('paid_at');
    }

    private function visibleOrders(User $user): Builder
    {
        return PrintOrder::query()
            ->where('tenant_id', $this->tenants->check())
            ->when($user->branch_id !== null && ! $user->isShopOwner(), fn (Builder $query) => $query->where('branch_id', $user->branch_id))
            ->when(
                session('relata.active_branch_id'),
                fn (Builder $query, $branchId) => $query->where('branch_id', (int) $branchId)
            );
    }

    private function canSeeBranch(User $user, PrintOrder $order): bool
    {
        if ($user->branch_id !== null && ! $user->isShopOwner()) {
            return (int) $user->branch_id === (int) $order->branch_id;
        }

        $activeBranch = session('relata.active_branch_id');

        return $activeBranch === null || (int) $activeBranch === (int) $order->branch_id;
    }

    private function authorizePaymentDesk(User $user): void
    {
        $slug = RoleSlug::tryFrom((string) ($user->role?->slug ?? ''));
        abort_unless(
            $user->company_id !== null
                && ! $this->entitlements->hasGrowth($user->company)
                && in_array($slug, [RoleSlug::ShopOwner, RoleSlug::ShopAssistant], true),
            403
        );
    }
}
