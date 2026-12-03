<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\OrderProof;
use App\Models\OrderStatusHistory;
use App\Models\PrintOrder;
use App\Services\Notifications\StaffNotificationService;
use App\Support\SubmissionGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PublicProofResponseController extends Controller
{
    public function store(Request $request, string $shop, string $token, int $proof): RedirectResponse
    {
        $company = Company::query()->where('slug', $shop)->firstOrFail();
        $order = PrintOrder::withoutGlobalScopes()
            ->where('tenant_id', $company->id)
            ->where('tracking_token', $token)
            ->firstOrFail();

        $proofModel = OrderProof::withoutGlobalScopes()
            ->where('tenant_id', $company->id)
            ->whereKey($proof)
            ->firstOrFail();

        abort_unless((int) $proofModel->print_order_id === (int) $order->id, 404);

        if ($proofModel->status !== 'pending') {
            return back()->with('success', 'This proof was already reviewed.');
        }

        $data = $request->validate([
            'decision' => ['required', 'in:approved,changes_requested'],
            'comment' => ['nullable', 'string', 'max:2000'],
        ]);

        $duplicateKey = 'public-proof-response:'.$proofModel->id.':'.md5($data['decision'].'|'.($data['comment'] ?? ''));
        if (! app(SubmissionGuard::class)->claim($duplicateKey, 120)) {
            return back()->with('success', 'This response was already received.');
        }

        $proofModel->forceFill([
            'status' => $data['decision'],
            'customer_comment' => $data['comment'] ?? null,
            'responded_at' => now(),
        ])->save();

        OrderStatusHistory::withoutGlobalScopes()->create([
            'tenant_id' => $company->id,
            'print_order_id' => $order->id,
            'from_status' => $order->status,
            'to_status' => $order->status,
            'changed_by_user_id' => null,
            'note' => 'Customer '.$data['decision'].' proof v'.$proofModel->version.' via tracking link'
                .(filled($data['comment'] ?? null) ? ': '.$data['comment'] : ''),
        ]);

        $notifications = app(StaffNotificationService::class);
        if ($data['decision'] === 'approved') {
            $notifications->proofApproved($order, (int) $proofModel->version);
        } else {
            $notifications->proofChangesRequested($order, (int) $proofModel->version, $data['comment'] ?? null);
        }

        return back()->with('success', 'Thanks — your response was saved.');
    }
}
