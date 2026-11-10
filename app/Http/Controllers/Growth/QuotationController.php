<?php

namespace App\Http\Controllers\Growth;

use App\Http\Controllers\Controller;
use App\Models\OrderStatusHistory;
use App\Models\PrintOrder;
use App\Models\Quotation;
use App\Services\Entitlements\EntitlementService;
use App\Services\Messaging\ControlledEmailService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class QuotationController extends Controller
{
    public function __construct(private readonly EntitlementService $entitlements) {}

    public function index(Request $request): View
    {
        $this->entitlements->assertGrowth($request->user()->company);

        return view('quotations.index', [
            'quotations' => Quotation::query()->with('customer')->latest()->paginate(25),
        ]);
    }

    public function create(Request $request): View
    {
        $this->entitlements->assertGrowth($request->user()->company);

        return view('quotations.create', [
            'orders' => PrintOrder::query()->with('customer')->latest()->limit(50)->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->entitlements->assertGrowth($request->user()->company);

        $data = $request->validate([
            'print_order_id' => ['nullable', 'integer', 'exists:print_orders,id'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'total' => ['required', 'numeric', 'min:0'],
            'line_items' => ['nullable', 'array'],
            'line_items.*.description' => ['nullable', 'string', 'max:255'],
            'line_items.*.qty' => ['nullable', 'numeric', 'min:0'],
            'line_items.*.unit_price' => ['nullable', 'numeric', 'min:0'],
        ]);

        $order = isset($data['print_order_id'])
            ? PrintOrder::query()->find($data['print_order_id'])
            : null;

        $lineItems = $data['line_items'] ?? [
            ['description' => 'Quoted work', 'qty' => 1, 'unit_price' => $data['total']],
        ];

        $tenantId = (int) $request->user()->company_id;
        $seq = Quotation::withoutGlobalScopes()->where('tenant_id', $tenantId)->count() + 1;

        $quotation = Quotation::query()->create([
            'tenant_id' => $tenantId,
            'print_order_id' => $order?->id,
            'customer_id' => $data['customer_id'] ?? $order?->customer_id,
            'reference' => sprintf('QT-%d-%04d', $tenantId, $seq),
            'status' => 'draft',
            'subtotal' => $data['total'],
            'total' => $data['total'],
            'currency' => 'GHS',
            'line_items' => $lineItems,
            'valid_until' => now()->addDays(14),
        ]);

        return redirect()->route('quotations.show', $quotation)->with('success', 'Quotation draft created.');
    }

    public function show(Request $request, Quotation $quotation): View
    {
        $this->entitlements->assertGrowth($request->user()->company);
        $quotation->load(['customer', 'printOrder']);

        return view('quotations.show', compact('quotation'));
    }

    public function print(Request $request, Quotation $quotation): View
    {
        $this->entitlements->assertGrowth($request->user()->company);
        $quotation->load(['customer', 'printOrder']);

        return view('quotations.print', [
            'quotation' => $quotation,
            'shop' => $request->user()->company,
        ]);
    }

    public function send(Request $request, Quotation $quotation, ControlledEmailService $mail): RedirectResponse
    {
        $this->entitlements->assertGrowth($request->user()->company);

        $quotation->forceFill([
            'status' => 'sent',
            'sent_at' => now(),
        ])->save();

        $order = $quotation->printOrder;
        if ($order && $mail->canSend($request->user()->company)) {
            $mail->sendOrderUpdate(
                $order,
                'Quotation '.$quotation->reference.' from '.$request->user()->company->name,
                'Your quotation total is GH₵ '.number_format((float) $quotation->total, 2).'. Valid until '
                    .optional($quotation->valid_until)->timezone('Africa/Accra')->format('j M Y').'.'
            );
        }

        return back()->with('success', 'Quotation marked as sent.');
    }

    public function accept(Request $request, Quotation $quotation): RedirectResponse
    {
        $this->entitlements->assertGrowth($request->user()->company);

        $quotation->forceFill(['status' => 'accepted'])->save();

        if ($quotation->print_order_id) {
            $order = PrintOrder::query()->find($quotation->print_order_id);
            if ($order) {
                $order->forceFill(['quoted_amount' => $quotation->total])->save();
                OrderStatusHistory::query()->create([
                    'tenant_id' => $order->tenant_id,
                    'print_order_id' => $order->id,
                    'from_status' => $order->status,
                    'to_status' => $order->status,
                    'changed_by_user_id' => $request->user()->id,
                    'note' => 'Price set from accepted quotation '.$quotation->reference,
                ]);
            }
        }

        return back()->with('success', 'Quotation accepted.');
    }
}
