<?php

namespace App\Http\Controllers\Proofs;

use App\Enums\RoleSlug;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\OrderProof;
use App\Models\OrderStatusHistory;
use App\Models\PrintOrder;
use App\Services\Messaging\ControlledEmailService;
use App\Services\Orders\OrderArtworkService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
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
        ControlledEmailService $mail,
        OrderArtworkService $artwork,
    ): RedirectResponse {
        $this->authorize('update', $order);

        $data = $request->validate([
            'files' => ['nullable', 'array', 'max:10'],
            'files.*' => ['file', 'max:51200', 'extensions:pdf,jpg,jpeg,png,webp'],
            'proof' => ['nullable', 'file', 'max:51200', 'extensions:pdf,jpg,jpeg,png,webp'],
            'note' => ['nullable', 'string', 'max:2000'],
            'preview_url' => ['nullable', 'url', 'max:2048', 'starts_with:http://,https://'],
            'notify_customer' => ['sometimes', 'boolean'],
        ]);

        $uploads = collect($data['files'] ?? [])
            ->filter(fn ($file) => $file instanceof UploadedFile)
            ->values();
        if ($request->hasFile('proof')) {
            $uploads->push($request->file('proof'));
        }

        $previewUrl = filled($data['preview_url'] ?? null) ? trim((string) $data['preview_url']) : null;
        if ($uploads->isEmpty() && $previewUrl === null) {
            throw ValidationException::withMessages([
                'files' => 'Attach at least one proof file or a preview link.',
            ]);
        }

        $shop = Company::query()->findOrFail($order->tenant_id);
        $version = (int) $order->proofs()->withoutGlobalScopes()->max('version') + 1;
        $actorId = $request->user()->id;

        DB::transaction(function () use ($order, $shop, $uploads, $previewUrl, $data, $version, $artwork, $actorId): void {
            $proof = OrderProof::query()->create([
                'tenant_id' => $order->tenant_id,
                'print_order_id' => $order->id,
                'version' => $version,
                'disk' => 'tenant_files',
                'path' => 'pending',
                'original_name' => '',
                'note' => filled($data['note'] ?? null) ? trim((string) $data['note']) : null,
                'preview_url' => $previewUrl,
                'status' => 'pending',
                'sent_at' => now(),
            ]);

            $files = $uploads->isEmpty()
                ? []
                : $artwork->attachMany($shop, $order, $uploads->all(), 'shop', 'shared_with_customer', 'other');

            foreach ($files as $file) {
                $file->forceFill([
                    'order_proof_id' => $proof->id,
                    'kind' => 'proof',
                ])->save();
            }

            $first = $files[0] ?? null;
            $proof->forceFill([
                'path' => $first?->path ?: 'preview-only',
                'original_name' => $first?->original_name ?: 'Online preview',
            ])->save();

            OrderStatusHistory::query()->create([
                'tenant_id' => $order->tenant_id,
                'print_order_id' => $order->id,
                'from_status' => $order->status,
                'to_status' => $order->status,
                'changed_by_user_id' => $actorId,
                'note' => 'Proof v'.$version.' sent to customer'
                    .($previewUrl !== null ? ' (preview link)' : '')
                    .($files !== [] ? ' with '.count($files).' file'.(count($files) === 1 ? '' : 's') : ''),
            ]);
        });

        $message = 'Proof v'.$version.' sent to customer.';
        if ($request->boolean('notify_customer')) {
            try {
                $order->loadMissing('customer');
                $emailed = $mail->sendProofReady($order, 'proof-ready:'.$order->id.':v'.$version);
                if ($emailed) {
                    OrderStatusHistory::query()->create([
                        'tenant_id' => $order->tenant_id,
                        'print_order_id' => $order->id,
                        'from_status' => $order->status,
                        'to_status' => $order->status,
                        'changed_by_user_id' => $request->user()->id,
                        'note' => 'Proof ready email sent for v'.$version,
                    ]);
                    $message .= ' Customer email sent.';
                }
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
            ->to(route('orders.show', $order).'#review')
            ->with('success', 'Proof response recorded on behalf of the customer.');
    }
}
