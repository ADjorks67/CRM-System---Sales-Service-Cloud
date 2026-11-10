<?php

namespace App\Http\Controllers\PriceList;

use App\Http\Controllers\Controller;
use App\Models\PriceListItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PriceListController extends Controller
{
    public function edit(): View
    {
        return view('price-list.edit', [
            'items' => PriceListItem::query()->orderBy('job_type')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'job_type' => ['required', 'string', Rule::in([
                'document_printing',
                'photocopy',
                'business_cards',
                'flyers',
                'banner',
                'tshirt',
                'invitations',
                'design',
                'other',
            ])],
            'label' => ['required', 'string', 'max:120'],
            'unit_price' => ['required', 'numeric', 'min:0'],
            'unit' => ['nullable', 'string', 'max:40'],
        ]);

        PriceListItem::query()->create([
            'tenant_id' => auth()->user()->company_id,
            ...$data,
            'unit' => $data['unit'] ?? 'each',
            'is_active' => true,
        ]);

        return back()->with('success', 'Price item added.');
    }

    public function destroy(PriceListItem $item): RedirectResponse
    {
        $item->delete();

        return back()->with('success', 'Price item removed.');
    }
}
