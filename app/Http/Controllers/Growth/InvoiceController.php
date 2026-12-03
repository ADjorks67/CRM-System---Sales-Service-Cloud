<?php

namespace App\Http\Controllers\Growth;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\PriceListItem;
use App\Models\PrintOrder;
use App\Models\Quotation;
use App\Services\Billing\BillingDocument;
use App\Services\Entitlements\EntitlementService;
use App\Services\Messaging\WhatsAppLinkBuilder;
use App\Services\Payments\OrderPaymentCalculator;
use App\Services\Receipts\UserSignatureStore;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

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

    public function create(Request $request): View
    {
        $this->assertOwner($request);

        return view('billing.form', $this->formData($request));
    }

    public function store(Request $request, UserSignatureStore $signatures): RedirectResponse
    {
        $company = $request->user()->company;
        $this->assertOwner($request);

        $tenantId = (int) $company->id;

        $data = $request->validate([
            'print_order_id' => [
                'nullable',
                'integer',
                Rule::exists('print_orders', 'id')->where('tenant_id', $tenantId),
            ],
            'quotation_id' => [
                'nullable',
                'integer',
                Rule::exists('quotations', 'id')->where('tenant_id', $tenantId),
            ],
            'customer_id' => [
                'required',
                'integer',
                Rule::exists('customers', 'id')->where('tenant_id', $tenantId),
            ],
            'due_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'delivery' => ['nullable', 'in:draft,send'],
            'total' => ['nullable', 'numeric', 'min:0'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'line_items' => ['nullable', 'array'],
            'line_items.*.description' => ['nullable', 'string', 'max:255'],
            'line_items.*.qty' => ['nullable', 'numeric', 'min:0'],
            'line_items.*.unit_price' => ['nullable', 'numeric', 'min:0'],
        ]);

        $order = isset($data['print_order_id'])
            ? PrintOrder::query()->find($data['print_order_id'])
            : null;
        $quotation = isset($data['quotation_id'])
            ? Quotation::query()->find($data['quotation_id'])
            : null;

        [$lineItems, $subtotal] = $this->resolveLineItems($data, $quotation);
        $discount = min((float) ($data['discount'] ?? 0), $subtotal);
        $send = ($data['delivery'] ?? 'draft') === 'send';

        $invoice = Invoice::query()->create([
            'tenant_id' => $tenantId,
            'print_order_id' => $order?->id ?? $quotation?->print_order_id,
            'customer_id' => $data['customer_id'],
            'quotation_id' => $quotation?->id,
            'reference' => $this->nextReference($tenantId),
            'public_token' => Str::random(48),
            'status' => $send ? 'sent' : 'issued',
            'subtotal' => $subtotal,
            'total' => max(0, $subtotal - $discount),
            'discount' => $discount,
            'currency' => 'GHS',
            'line_items' => $lineItems,
            'notes' => $data['notes'] ?? null,
            'issued_at' => now(),
            'due_at' => isset($data['due_at']) ? Carbon::parse($data['due_at']) : now()->addDays(14),
            'issued_by_user_id' => $request->user()->id,
        ]);

        $invoice->forceFill([
            'signature_path' => $signatures->snapshotDocument(
                $company,
                'invoices',
                (int) $invoice->id,
                $request->user(),
            ),
        ])->save();

        $redirect = redirect()->route('invoices.show', $invoice)->with('success', 'Invoice created.');

        if ($send) {
            $redirect->with('whatsapp_url', $this->whatsappUrl($invoice));
        }

        return $redirect;
    }

    /**
     * Render the document PDF for an unsaved form payload (Preview PDF).
     */
    public function preview(Request $request, BillingDocument $documents): SymfonyResponse
    {
        $this->assertOwner($request);

        $data = $request->validate([
            'customer_id' => ['nullable', 'integer'],
            'print_order_id' => ['nullable', 'integer'],
            'quotation_id' => ['nullable', 'integer'],
            'due_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'line_items' => ['nullable', 'array'],
            'line_items.*.description' => ['nullable', 'string', 'max:255'],
            'line_items.*.qty' => ['nullable', 'numeric', 'min:0'],
            'line_items.*.unit_price' => ['nullable', 'numeric', 'min:0'],
        ]);

        $quotation = isset($data['quotation_id'])
            ? Quotation::query()->find($data['quotation_id'])
            : null;
        $order = isset($data['print_order_id'])
            ? PrintOrder::query()->with('customer')->find($data['print_order_id'])
            : null;

        [$lineItems, $subtotal] = $this->resolveLineItems($data, $quotation);
        $discount = min((float) ($data['discount'] ?? 0), $subtotal);

        $invoice = new Invoice;
        $invoice->forceFill([
            'reference' => 'PREVIEW',
            'status' => 'issued',
            'subtotal' => $subtotal,
            'total' => max(0, $subtotal - $discount),
            'discount' => $discount,
            'currency' => 'GHS',
            'line_items' => $lineItems,
            'notes' => $data['notes'] ?? null,
            'issued_at' => now(),
            'due_at' => isset($data['due_at']) ? Carbon::parse($data['due_at']) : now()->addDays(14),
        ]);
        $invoice->setRelation('customer', Customer::query()->find($data['customer_id'] ?? null));
        $invoice->setRelation('tenant', $request->user()->company);
        $invoice->setRelation('issuedBy', $request->user());
        $invoice->setRelation('printOrder', $order);
        $invoice->setRelation('quotation', $quotation);

        return response($documents->pdf($invoice, publicUrlOverride: '#'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="invoice-preview.pdf"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function show(Request $request, Invoice $invoice, BillingDocument $documents, WhatsAppLinkBuilder $whatsapp): View
    {
        $this->assertOwner($request);
        $documents->ensurePublicToken($invoice);
        $invoice->load(['customer', 'printOrder', 'quotation']);

        return view('invoices.show', [
            'invoice' => $invoice,
            'documentHtml' => $documents->view($invoice)->render(),
            'publicUrl' => $documents->publicUrl($invoice),
            'whatsappUrl' => $this->whatsappUrl($invoice, $whatsapp),
        ]);
    }

    public function print(Request $request, Invoice $invoice, BillingDocument $documents): View
    {
        $this->assertOwner($request);
        $documents->ensurePublicToken($invoice);

        return view('billing.print', [
            'title' => $invoice->reference,
            'documentHtml' => $documents->view($invoice)->render(),
        ]);
    }

    public function pdf(Request $request, Invoice $invoice, BillingDocument $documents): SymfonyResponse
    {
        $this->assertOwner($request);
        $documents->ensurePublicToken($invoice);

        return response($documents->pdf($invoice), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="invoice-'.$invoice->reference.'.pdf"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(Request $request): array
    {
        $tenantId = (int) $request->user()->company_id;

        $prefill = [
            'customer_id' => $request->integer('customer_id') ?: null,
            'print_order_id' => $request->integer('print_order_id') ?: null,
            'quotation_id' => $request->integer('quotation_id') ?: null,
            'line_items' => null,
            'discount' => null,
            'notes' => null,
            'due_date' => now()->addDays(14)->toDateString(),
            'paid_on_order' => null,
        ];

        $quotation = $prefill['quotation_id'] !== null
            ? Quotation::query()->with('customer', 'printOrder')->find($prefill['quotation_id'])
            : null;

        if ($quotation !== null) {
            $prefill['customer_id'] = $prefill['customer_id'] ?? $quotation->customer_id;
            $prefill['print_order_id'] = $prefill['print_order_id'] ?? $quotation->print_order_id;
            $prefill['line_items'] = array_map(
                fn (array $item): array => [
                    'description' => (string) ($item['description'] ?? ''),
                    'qty' => (float) ($item['qty'] ?? 1),
                    'unit_price' => (float) ($item['unit_price'] ?? 0),
                ],
                (array) $quotation->line_items,
            );
            $prefill['discount'] = (float) $quotation->discount;
            $prefill['notes'] = $quotation->notes;
        }

        if ($prefill['print_order_id'] !== null) {
            $order = PrintOrder::query()->with('customer')->find($prefill['print_order_id']);
            if ($order !== null) {
                $prefill['customer_id'] = $prefill['customer_id'] ?? $order->customer_id;
                $prefill['paid_on_order'] = app(OrderPaymentCalculator::class)->paidTotal($order);

                if ($prefill['line_items'] === null) {
                    $prefill['line_items'] = [[
                        'description' => $order->jobType?->name ?? 'Print order '.$order->reference,
                        'qty' => max(1, (int) $order->quantity),
                        'unit_price' => (float) ($order->quoted_amount ?? 0),
                    ]];
                }
            }
        }

        return [
            'type' => 'invoice',
            'action' => route('invoices.store'),
            'previewAction' => route('invoices.preview'),
            'customers' => Customer::query()->orderBy('name')->get(['id', 'name', 'phone', 'phone_normalized']),
            'priceList' => PriceListItem::query()->where('is_active', true)->orderBy('job_type')->orderBy('label')->get(['id', 'label', 'unit_price', 'unit', 'job_type']),
            'prefill' => $prefill,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: list<array{description: string, qty: float, unit_price: float}>, 1: float}
     */
    private function resolveLineItems(array $data, ?Quotation $quotation): array
    {
        $items = [];
        $subtotal = 0.0;

        foreach ((array) ($data['line_items'] ?? []) as $item) {
            if (! is_array($item)) {
                continue;
            }

            $description = trim((string) ($item['description'] ?? ''));
            if ($description === '') {
                continue;
            }

            $qty = (float) ($item['qty'] ?? 0);
            $unitPrice = (float) ($item['unit_price'] ?? 0);

            $items[] = [
                'description' => $description,
                'qty' => $qty,
                'unit_price' => $unitPrice,
            ];
            $subtotal += round($qty * $unitPrice, 2);
        }

        if ($items === [] && $quotation !== null && is_array($quotation->line_items)) {
            foreach ($quotation->line_items as $item) {
                if (! is_array($item) || trim((string) ($item['description'] ?? '')) === '') {
                    continue;
                }
                $qty = (float) ($item['qty'] ?? 1);
                $unitPrice = (float) ($item['unit_price'] ?? 0);
                $items[] = ['description' => (string) $item['description'], 'qty' => $qty, 'unit_price' => $unitPrice];
                $subtotal += round($qty * $unitPrice, 2);
            }
        }

        if ($items === [] && isset($data['total']) && is_numeric($data['total'])) {
            $total = (float) $data['total'];
            if ($total > 0) {
                $items[] = ['description' => 'Print services', 'qty' => 1.0, 'unit_price' => $total];
                $subtotal = $total;
            }
        }

        return [$items, round($subtotal, 2)];
    }

    private function nextReference(int $tenantId): string
    {
        $seq = Invoice::withoutGlobalScopes()->where('tenant_id', $tenantId)->count() + 1;

        return sprintf('INV-%d-%04d', $tenantId, $seq);
    }

    private function whatsappUrl(Invoice $invoice, ?WhatsAppLinkBuilder $builder = null): string
    {
        $builder ??= app(WhatsAppLinkBuilder::class);
        $shop = $invoice->tenant;
        $customerPhone = $invoice->customer?->phone_normalized ?: $invoice->customer?->phone;

        return $builder->forCustomerMessage(
            $customerPhone,
            $shop?->phone,
            'Hello '.($invoice->customer?->name ?? 'there').', here is your invoice '.$invoice->reference
                .' from '.$shop?->name.'. Total GH₵ '.number_format((float) $invoice->total, 2)
                .'. View and pay here: '.app(BillingDocument::class)->publicUrl($invoice),
        );
    }

    private function assertOwner(Request $request): void
    {
        $this->entitlements->assertGrowth($request->user()->company);
        abort_unless($request->user()->isShopOwner(), 403);
    }
}
