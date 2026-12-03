<?php

namespace App\Http\Controllers\Growth;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\PriceListItem;
use App\Models\PrintOrder;
use App\Models\Quotation;
use App\Services\Billing\BillingDocument;
use App\Services\Entitlements\EntitlementService;
use App\Services\Messaging\ControlledEmailService;
use App\Services\Messaging\WhatsAppLinkBuilder;
use App\Services\Receipts\UserSignatureStore;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class QuotationController extends Controller
{
    public function __construct(private readonly EntitlementService $entitlements) {}

    public function index(Request $request): View
    {
        $this->assertOwner($request);

        return view('quotations.index', [
            'quotations' => Quotation::query()->with('customer')->latest()->paginate(25),
        ]);
    }

    public function create(Request $request): View
    {
        $this->assertOwner($request);

        return view('billing.form', $this->formData($request, 'quotation'));
    }

    public function store(Request $request, BillingDocument $documents, UserSignatureStore $signatures): RedirectResponse
    {
        $this->assertOwner($request);

        $tenantId = (int) $request->user()->company_id;

        $data = $request->validate([
            'print_order_id' => [
                'nullable',
                'integer',
                Rule::exists('print_orders', 'id')->where('tenant_id', $tenantId),
            ],
            'customer_id' => [
                'required',
                'integer',
                Rule::exists('customers', 'id')->where('tenant_id', $tenantId),
            ],
            'valid_until' => ['nullable', 'date'],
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

        [$lineItems, $subtotal] = $this->resolveLineItems($data);
        $discount = min((float) ($data['discount'] ?? 0), $subtotal);

        $quotation = Quotation::query()->create([
            'tenant_id' => $tenantId,
            'print_order_id' => $order?->id,
            'customer_id' => $data['customer_id'],
            'reference' => $this->nextReference($tenantId),
            'public_token' => Str::random(48),
            'status' => ($data['delivery'] ?? 'draft') === 'send' ? 'sent' : 'draft',
            'subtotal' => $subtotal,
            'total' => max(0, $subtotal - $discount),
            'discount' => $discount,
            'currency' => 'GHS',
            'line_items' => $lineItems,
            'valid_until' => isset($data['valid_until']) ? Carbon::parse($data['valid_until']) : now()->addDays(14),
            'notes' => $data['notes'] ?? null,
            'sent_at' => ($data['delivery'] ?? 'draft') === 'send' ? now() : null,
            'issued_by_user_id' => $request->user()->id,
        ]);

        $quotation->forceFill([
            'signature_path' => $signatures->snapshotDocument(
                $request->user()->company,
                'quotations',
                (int) $quotation->id,
                $request->user(),
            ),
        ])->save();

        $redirect = redirect()->route('quotations.show', $quotation)->with('success', 'Quotation saved.');

        if (($data['delivery'] ?? 'draft') === 'send') {
            $redirect->with('whatsapp_url', $this->whatsappUrl($quotation));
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
            'valid_until' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'line_items' => ['nullable', 'array'],
            'line_items.*.description' => ['nullable', 'string', 'max:255'],
            'line_items.*.qty' => ['nullable', 'numeric', 'min:0'],
            'line_items.*.unit_price' => ['nullable', 'numeric', 'min:0'],
        ]);

        [$lineItems, $subtotal] = $this->resolveLineItems($data);
        $discount = min((float) ($data['discount'] ?? 0), $subtotal);

        $quotation = new Quotation;
        $quotation->forceFill([
            'reference' => 'PREVIEW',
            'status' => 'draft',
            'subtotal' => $subtotal,
            'total' => max(0, $subtotal - $discount),
            'discount' => $discount,
            'currency' => 'GHS',
            'line_items' => $lineItems,
            'valid_until' => isset($data['valid_until']) ? Carbon::parse($data['valid_until']) : now()->addDays(14),
            'notes' => $data['notes'] ?? null,
        ]);
        $quotation->setRelation('customer', Customer::query()->find($data['customer_id'] ?? null));
        $quotation->setRelation('tenant', $request->user()->company);
        $quotation->setRelation('issuedBy', $request->user());
        $quotation->setRelation('printOrder', null);

        return response($documents->pdf($quotation, publicUrlOverride: '#'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="quotation-preview.pdf"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function show(Request $request, Quotation $quotation, BillingDocument $documents, WhatsAppLinkBuilder $whatsapp): View
    {
        $this->assertOwner($request);
        $documents->ensurePublicToken($quotation);
        $quotation->load(['customer', 'printOrder']);

        return view('quotations.show', [
            'quotation' => $quotation,
            'documentHtml' => $documents->view($quotation)->render(),
            'publicUrl' => $documents->publicUrl($quotation),
            'whatsappUrl' => $this->whatsappUrl($quotation, $whatsapp),
        ]);
    }

    public function print(Request $request, Quotation $quotation, BillingDocument $documents): View
    {
        $this->assertOwner($request);
        $documents->ensurePublicToken($quotation);

        return view('billing.print', [
            'title' => $quotation->reference,
            'documentHtml' => $documents->view($quotation)->render(),
        ]);
    }

    public function pdf(Request $request, Quotation $quotation, BillingDocument $documents): SymfonyResponse
    {
        $this->assertOwner($request);
        $documents->ensurePublicToken($quotation);

        return response($documents->pdf($quotation), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="quotation-'.$quotation->reference.'.pdf"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function send(Request $request, Quotation $quotation, ControlledEmailService $mail): RedirectResponse
    {
        $this->assertOwner($request);
        app(BillingDocument::class)->ensurePublicToken($quotation);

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
                    .optional($quotation->valid_until)->timezone('Africa/Accra')->format('j M Y').'.',
                'quotation:'.$quotation->id,
            );
        }

        return back()->with('success', 'Quotation marked as sent.');
    }

    public function accept(Request $request, Quotation $quotation): RedirectResponse
    {
        $this->assertOwner($request);

        if ($quotation->status === 'accepted') {
            return back()->with('error', 'Quotation already accepted.');
        }

        $quotation->markAccepted($request->user()->id, 'Staff accepted quotation');

        return back()->with('success', 'Quotation accepted.');
    }

    /**
     * @return array{customers: Collection<int, Customer>, priceList: Collection<int, PriceListItem>, type: string, action: string, previewAction: string, prefill: array<string, mixed>}
     */
    private function formData(Request $request, string $type): array
    {
        $tenantId = (int) $request->user()->company_id;

        $prefill = [
            'customer_id' => $request->integer('customer_id') ?: null,
            'print_order_id' => $request->integer('print_order_id') ?: null,
            'line_items' => null,
            'discount' => null,
            'notes' => null,
            'due_date' => now()->addDays(14)->toDateString(),
        ];

        if ($prefill['print_order_id'] !== null) {
            $order = PrintOrder::query()->with('customer')->find($prefill['print_order_id']);
            if ($order !== null) {
                $prefill['customer_id'] = $prefill['customer_id'] ?? $order->customer_id;
                $prefill['line_items'] = [[
                    'description' => $order->jobType?->name ?? 'Print order '.$order->reference,
                    'qty' => max(1, (int) $order->quantity),
                    'unit_price' => (float) ($order->quoted_amount ?? 0),
                ]];
            }
        }

        return [
            'type' => $type,
            'action' => route($type.'s.store'),
            'previewAction' => route($type.'s.preview'),
            'customers' => Customer::query()->orderBy('name')->get(['id', 'name', 'phone', 'phone_normalized']),
            'priceList' => PriceListItem::query()->where('is_active', true)->orderBy('job_type')->orderBy('label')->get(['id', 'label', 'unit_price', 'unit', 'job_type']),
            'prefill' => $prefill,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: list<array{description: string, qty: float, unit_price: float}>, 1: float}
     */
    private function resolveLineItems(array $data): array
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

        if ($items === [] && isset($data['total']) && is_numeric($data['total'])) {
            $total = (float) $data['total'];
            if ($total > 0) {
                $items[] = ['description' => 'Quoted work', 'qty' => 1.0, 'unit_price' => $total];
                $subtotal = $total;
            }
        }

        return [$items, round($subtotal, 2)];
    }

    private function nextReference(int $tenantId): string
    {
        $seq = Quotation::withoutGlobalScopes()->where('tenant_id', $tenantId)->count() + 1;

        return sprintf('QT-%d-%04d', $tenantId, $seq);
    }

    private function whatsappUrl(Quotation $quotation, ?WhatsAppLinkBuilder $builder = null): string
    {
        $builder ??= app(WhatsAppLinkBuilder::class);
        $shop = $quotation->tenant;
        $customerPhone = $quotation->customer?->phone_normalized ?: $quotation->customer?->phone;

        return $builder->forCustomerMessage(
            $customerPhone,
            $shop?->phone,
            'Hello '.($quotation->customer?->name ?? 'there').', here is your quotation '.$quotation->reference
                .' from '.$shop?->name.'. Total GH₵ '.number_format((float) $quotation->total, 2)
                .'. View and respond here: '.app(BillingDocument::class)->publicUrl($quotation),
        );
    }

    private function assertOwner(Request $request): void
    {
        $this->entitlements->assertGrowth($request->user()->company);
        abort_unless($request->user()->isShopOwner(), 403);
    }
}
