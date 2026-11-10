<?php

namespace App\Http\Controllers\Orders;

use App\Http\Controllers\Controller;
use App\Http\Requests\Orders\StoreOrderArtworkRequest;
use App\Models\PrintOrder;
use App\Services\Orders\OrderArtworkService;
use Illuminate\Http\RedirectResponse;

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
        );

        return redirect()
            ->to(route('orders.show', $order).'#files')
            ->with('success', 'Artwork uploaded.');
    }
}
