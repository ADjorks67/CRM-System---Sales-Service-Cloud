<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\OrderProof;
use App\Models\PrintOrder;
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

        $data = $request->validate([
            'decision' => ['required', 'in:approved,changes_requested'],
            'comment' => ['nullable', 'string', 'max:2000'],
        ]);

        $proofModel->forceFill([
            'status' => $data['decision'],
            'customer_comment' => $data['comment'] ?? null,
            'responded_at' => now(),
        ])->save();

        return back()->with('success', 'Thanks — your response was saved.');
    }
}
