<?php

namespace App\Http\Controllers\Proofs;

use App\Enums\RoleSlug;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\OrderProof;
use App\Models\OrderStatusHistory;
use App\Models\PrintOrder;
use App\Services\Entitlements\EntitlementService;
use App\Services\Messaging\ControlledEmailService;
use App\Support\Storage\TenantFilePath;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class OrderProofController extends Controller
{
    public function download(Request $request, PrintOrder $order, OrderProof $proof): StreamedResponse
    {
        $user = $request->user();
        $this->authorize('view', $order);
        abort_unless((int) $proof->print_order_id === (int) $order->id, 404);
        abort_unless((int) $proof->tenant_id === (int) $order->tenant_id, 404);
        abort_if($user->hasRole(RoleSlug::Cashier), 403);
        if ($user->hasRole(RoleSlug::Production)) {
            abort_unless($proof->status === 'approved', 403);
        }

        $disk = Storage::disk($proof->disk ?: 'tenant_files');
        abort_unless($disk->exists($proof->path), 404);

        return $disk->download($proof->path, basename($proof->original_name));
    }

    public function store(
        Request $request,
        PrintOrder $order,
        TenantFilePath $paths,
        ControlledEmailService $mail,
        EntitlementService $entitlements,
    ): RedirectResponse {
        $this->authorize('update', $order);

        $data = $request->validate([
            'proof' => ['required', 'file', 'max:102400', 'extensions:pdf,jpg,jpeg,png,webp'],
            'notify_customer' => ['sometimes', 'boolean'],
        ]);

        $version = (int) $order->proofs()->max('version') + 1;
        $upload = $data['proof'];

        $proof = OrderProof::query()->create([
            'tenant_id' => $order->tenant_id,
            'print_order_id' => $order->id,
            'version' => $version,
            'disk' => 'tenant_files',
            'path' => 'pending',
            'original_name' => $upload->getClientOriginalName(),
            'status' => 'pending',
        ]);

        $tenant = Company::query()->findOrFail($order->tenant_id);
        $path = $paths->forOrderFile($tenant, $order, 'proof-'.$proof->id);
        $stored = $path.'.'.$upload->getClientOriginalExtension();
        Storage::disk('tenant_files')->putFileAs(dirname($stored), $upload, basename($stored));
        $proof->forceFill(['path' => $stored])->save();

        $message = 'Proof v'.$version.' uploaded.';
        if ($request->boolean('notify_customer') && $entitlements->hasGrowth($tenant) && $mail->canSend($tenant)) {
            try {
                $order->loadMissing('customer');
                $mail->sendProofReady($order);
                OrderStatusHistory::query()->create([
                    'tenant_id' => $order->tenant_id,
                    'print_order_id' => $order->id,
                    'from_status' => $order->status,
                    'to_status' => $order->status,
                    'changed_by_user_id' => $request->user()->id,
                    'note' => 'Proof ready email sent for v'.$version,
                ]);
                $message .= ' Customer email sent.';
            } catch (Throwable) {
                $message .= ' Email could not be sent.';
            }
        }

        return back()->with('success', $message);
    }

    public function respond(Request $request, PrintOrder $order, OrderProof $proof): RedirectResponse
    {
        $this->authorize('update', $order);
        abort_unless((int) $proof->print_order_id === (int) $order->id, 404);

        $data = $request->validate([
            'decision' => ['required', 'in:approved,changes_requested'],
            'comment' => ['nullable', 'string', 'max:2000'],
        ]);

        $proof->forceFill([
            'status' => $data['decision'],
            'customer_comment' => $data['comment'] ?? null,
            'responded_at' => now(),
        ])->save();

        OrderStatusHistory::query()->create([
            'tenant_id' => $order->tenant_id,
            'print_order_id' => $order->id,
            'from_status' => $order->status,
            'to_status' => $order->status,
            'changed_by_user_id' => $request->user()->id,
            'note' => 'Staff recorded proof v'.$proof->version.' as '.$data['decision']
                .(filled($data['comment'] ?? null) ? ': '.$data['comment'] : ''),
        ]);

        return redirect()
            ->to(route('orders.show', $order).'#proofs')
            ->with('success', 'Proof response recorded on behalf of the customer.');
    }
}
