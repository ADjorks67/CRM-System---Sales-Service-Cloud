<?php

namespace App\Http\Controllers\Public;

use App\Enums\PaymentMethod;
use App\Enums\PaymentRecordingStatus;
use App\Enums\PrintOrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\OrderPayment;
use App\Models\OrderPaymentHistory;
use App\Models\PrintOrder;
use App\Services\Entitlements\EntitlementService;
use App\Services\Notifications\StaffNotificationService;
use App\Support\SubmissionGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PublicPaymentClaimController extends Controller
{
    /**
     * Maximum unconfirmed payment claims across all of a customer's
     * orders. Stops claim spam while leaving room for genuine split
     * payments while the shop is busy.
     */
    private const MAX_PENDING_CLAIMS_PER_CUSTOMER = 5;

    public function store(Request $request, string $shop, string $token): RedirectResponse
    {
        $company = Company::query()->where('slug', $shop)->firstOrFail();

        /** @var PrintOrder $order */
        $order = PrintOrder::withoutGlobalScopes()
            ->where('tenant_id', $company->id)
            ->where('tracking_token', $token)
            ->firstOrFail();

        $allowedMethods = implode(',', array_map(
            fn (PaymentMethod $method): string => $method->value,
            PaymentMethod::allowedForPlan(app(EntitlementService::class)->hasGrowth($company)),
        ));

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999.99'],
            'method' => ['required', 'in:'.$allowedMethods],
            'reference' => ['nullable', 'string', 'max:120'],
        ]);

        $amount = round((float) $data['amount'], 2);
        $balance = (float) $order->balanceDue();

        $duplicateKey = 'public-payment-claim:'.$order->id.':'.md5($amount.'|'.$data['method'].'|'.($data['reference'] ?? ''));
        if (! app(SubmissionGuard::class)->claim($duplicateKey, 120)) {
            return back()
                ->withInput()
                ->withErrors([
                    'amount' => 'This looks like a duplicate claim and was already received. Check your messages or contact the shop before sending another.',
                ]);
        }

        if (in_array($order->status, [PrintOrderStatus::Cancelled, PrintOrderStatus::Completed], true)) {
            return back()
                ->withInput()
                ->withErrors([
                    'amount' => 'This order is closed, so payments can no longer be claimed. Please contact the shop directly.',
                ]);
        }

        if ($order->quoted_amount !== null && $balance > 0 && $amount > $balance + 0.009) {
            return back()
                ->withInput()
                ->withErrors([
                    'amount' => 'Amount cannot exceed the outstanding balance of GH₵ '.number_format($balance, 2).'.',
                ]);
        }

        $reference = isset($data['reference']) ? trim((string) $data['reference']) : null;

        try {
            DB::transaction(function () use ($company, $order, $amount, $data, $reference): void {
                // Lock the order row so concurrent claims cannot both pass
                // the duplicate-transaction check.
                PrintOrder::withoutGlobalScopes()
                    ->whereKey($order->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                // Cap unconfirmed claims across all of the customer's
                // orders so one phone number cannot flood the payments
                // desk with pending claims.
                $customerOrderIds = PrintOrder::withoutGlobalScopes()
                    ->where('tenant_id', $company->id)
                    ->where('customer_id', $order->customer_id)
                    ->pluck('id');

                $pendingClaims = OrderPayment::withoutGlobalScopes()
                    ->whereIn('print_order_id', $customerOrderIds)
                    ->where('recording_status', PaymentRecordingStatus::AwaitingConfirmation->value)
                    ->count();

                if ($pendingClaims >= self::MAX_PENDING_CLAIMS_PER_CUSTOMER) {
                    throw ValidationException::withMessages([
                        'amount' => 'Too many payments are already waiting for the shop to confirm. Please wait for a reply or contact the shop directly.',
                    ]);
                }

                if ($reference !== null && $reference !== '') {
                    $duplicatePending = OrderPayment::withoutGlobalScopes()
                        ->where('print_order_id', $order->id)
                        ->where('recording_status', PaymentRecordingStatus::AwaitingConfirmation->value)
                        ->whereRaw('LOWER(reference) = ?', [mb_strtolower($reference)])
                        ->exists();

                    if ($duplicatePending) {
                        throw ValidationException::withMessages([
                            'reference' => 'A claim with this transaction ID is already waiting for the shop to verify. Check your messages or contact the shop before sending another.',
                        ]);
                    }
                }

                $payment = OrderPayment::withoutGlobalScopes()->create([
                    'tenant_id' => $company->id,
                    'print_order_id' => $order->id,
                    'amount' => $amount,
                    'currency' => $order->currency ?: 'GHS',
                    'method' => PaymentMethod::from($data['method']),
                    'paid_at' => now(),
                    'reference' => $reference,
                    'notes' => 'Customer claimed payment via tracking page',
                    'recording_status' => PaymentRecordingStatus::AwaitingConfirmation,
                    'gateway' => 'manual',
                ]);

                OrderPaymentHistory::withoutGlobalScopes()->create([
                    'tenant_id' => $company->id,
                    'order_payment_id' => $payment->id,
                    'to_status' => PaymentRecordingStatus::AwaitingConfirmation->value,
                ]);

                app(StaffNotificationService::class)->paymentClaimed($order, $payment);
            });
        } catch (ValidationException $exception) {
            return back()->withInput()->withErrors($exception->errors());
        }

        return back()->with('success', 'Thanks — the shop will confirm when the payment is seen.');
    }
}
