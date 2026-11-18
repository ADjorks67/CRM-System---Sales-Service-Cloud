<?php

namespace App\Http\Controllers\Growth;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\PrintOrder;
use App\Models\Quotation;
use App\Services\Entitlements\EntitlementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class InvoiceController extends Controller
{
    public function __construct(private readonly EntitlementService $entitlements) {}

    public function index(Request $request): View
    {
        $this->assertOwner($request);

        return view('invoices.index', [
            'invoices' => Invoice::query()->with('customer')->latest()->paginate(25),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $company = $request->user()->company;
        $this->assertOwner($request);

        $data = $request->validate([
            'print_order_id' => ['nullable', 'integer', 'exists:print_orders,id'],
            'quotation_id' => ['nullable', 'integer', 'exists:quotations,id'],
            'total' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $order = isset($data['print_order_id'])
            ? PrintOrder::query()->find($data['print_order_id'])
            : null;
        $quotation = isset($data['quotation_id'])
            ? Quotation::query()->find($data['quotation_id'])
            : null;

        $tenantId = (int) $company->id;
        $seq = Invoice::withoutGlobalScopes()->where('tenant_id', $tenantId)->count() + 1;

        $invoice = Invoice::query()->create([
            'tenant_id' => $tenantId,
            'print_order_id' => $order?->id ?? $quotation?->print_order_id,
            'customer_id' => $order?->customer_id ?? $quotation?->customer_id,
            'quotation_id' => $quotation?->id,
            'reference' => sprintf('INV-%d-%04d', $tenantId, $seq),
            'status' => 'issued',
            'subtotal' => $data['total'],
            'total' => $data['total'],
            'currency' => 'GHS',
            'line_items' => $quotation?->line_items ?? [
                ['description' => 'Print services', 'qty' => 1, 'unit_price' => $data['total']],
            ],
            'notes' => $data['notes'] ?? null,
            'issued_at' => now(),
            'due_at' => now()->addDays(7),
        ]);

        return redirect()->route('invoices.show', $invoice)->with('success', 'Invoice created.');
    }

    public function show(Request $request, Invoice $invoice): View
    {
        $this->assertOwner($request);
        $invoice->load(['customer', 'printOrder', 'quotation']);

        return view('invoices.show', compact('invoice'));
    }

    public function print(Request $request, Invoice $invoice): View
    {
        $this->assertOwner($request);
        $invoice->load(['customer', 'printOrder']);

        return view('invoices.print', [
            'invoice' => $invoice,
            'shop' => $request->user()->company,
        ]);
    }

    private function assertOwner(Request $request): void
    {
        $this->entitlements->assertGrowth($request->user()->company);
        abort_unless($request->user()->isShopOwner(), 403);
    }
}
