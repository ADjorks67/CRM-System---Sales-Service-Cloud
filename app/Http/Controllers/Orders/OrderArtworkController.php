<?php

namespace App\Http\Controllers\Orders;

use App\Http\Controllers\Controller;
use App\Http\Requests\Orders\StoreOrderArtworkRequest;
use App\Http\Requests\Orders\UpdateOrderFileVisibilityRequest;
use App\Models\OrderFile;
use App\Models\OrderStatusHistory;
use App\Models\PrintOrder;
use App\Services\Orders\OrderArtworkService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OrderArtworkController extends Controller
{
    public function store(
        StoreOrderArtworkRequest $request,
        PrintOrder $order,
        OrderArtworkService $artwork,
    ): RedirectResponse {
        $shop = $request->user()?->company;
        abort_unless($shop !== null, 403);

        $artwork->attachMany(
            $shop,
            $order,
            $request->file('files', []) ?? [],
            'shop',
            $request->boolean('share_with_customer') ? 'shared_with_customer' : 'internal',
            $request->string('customer_label')->toString(),
        );

        return redirect()
            ->to(route('orders.show', $order).'#files')
            ->with('success', 'Artwork uploaded.');
    }

    public function updateVoiceNoteSummary(
        Request $request,
        PrintOrder $order,
        OrderFile $file,
    ): RedirectResponse {
        abort_unless((int) $file->print_order_id === (int) $order->id, 404);
        abort_unless((int) $file->tenant_id === (int) $order->tenant_id, 404);
        abort_unless($file->kind === 'voice_note', 404);
        $this->authorize('accessVoiceNote', $order);

        $data = $request->validate([
            'voice_note_summary' => ['nullable', 'string', 'max:2000'],
        ]);

        DB::transaction(function () use ($request, $order, $data): void {
            $order->forceFill([
                'voice_note_summary' => $data['voice_note_summary'] ?? null,
            ])->save();

            OrderStatusHistory::query()->create([
                'tenant_id' => $order->tenant_id,
                'print_order_id' => $order->id,
                'from_status' => $order->status,
                'to_status' => $order->status,
                'changed_by_user_id' => $request->user()->id,
                'note' => 'Voice note summary updated',
            ]);
        });

        return redirect()
            ->to(route('orders.show', $order).'#files')
            ->with('success', 'Voice note summary saved.');
    }

    public function updateVisibility(
        UpdateOrderFileVisibilityRequest $request,
        PrintOrder $order,
        OrderFile $file,
    ): RedirectResponse {
        $wasShared = $file->visibility === 'shared_with_customer';
        $isShared = $request->boolean('share_with_customer');

        DB::transaction(function () use ($request, $order, $file, $wasShared, $isShared): void {
            $file->forceFill([
                'visibility' => $isShared ? 'shared_with_customer' : 'internal',
                'customer_label' => $request->string('customer_label')->toString(),
            ])->save();

            if ($wasShared !== $isShared) {
                OrderStatusHistory::query()->create([
                    'tenant_id' => $order->tenant_id,
                    'print_order_id' => $order->id,
                    'from_status' => $order->status,
                    'to_status' => $order->status,
                    'changed_by_user_id' => $request->user()->id,
                    'note' => $isShared ? 'File shared with customer' : 'File hidden from customer',
                ]);
            }
        });

        return redirect()
            ->to(route('orders.show', $order).'#files')
            ->with('success', $isShared ? 'File shared with customer.' : 'File saved as internal.');
    }
}
