<?php

namespace App\Http\Controllers\PriceList;

use App\Http\Controllers\Controller;
use App\Models\PriceListItem;
use App\Services\JobTypes\JobTypeCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PriceListController extends Controller
{
    public function edit(JobTypeCatalog $catalog): View
    {
        $tenantId = (int) auth()->user()->company_id;

        return view('price-list.edit', [
            'items' => PriceListItem::query()->orderBy('job_type')->get(),
            'jobTypes' => $catalog->typesForTenant($tenantId)->pluck('name', 'key'),
        ]);
    }

    public function store(Request $request, JobTypeCatalog $catalog): RedirectResponse
    {
        $tenantId = (int) auth()->user()->company_id;

        $data = $request->validate([
            'job_type' => ['required', 'string', 'max:60', Rule::in(
                $catalog->typesForTenant($tenantId)->pluck('key')->all()
            )],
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
