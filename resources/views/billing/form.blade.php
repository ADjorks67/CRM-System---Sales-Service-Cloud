@extends('layouts.app')
@php
    $isInvoice = $type === 'invoice';
    $title = $isInvoice ? 'New invoice' : 'New quotation';
    $dateName = $isInvoice ? 'due_at' : 'valid_until';
    $dateLabel = $isInvoice ? 'Due date' : 'Valid until';
@endphp
@section('title', $title.' · '.config('app.name'))
@section('content')
    <h1 class="mb-6 text-2xl font-semibold">{{ $title }}</h1>

    <form method="post" action="{{ $action }}" id="billing-form" class="form-section max-w-3xl space-y-5">
        @csrf
        @if ($prefill['print_order_id'] ?? null)
            <input type="hidden" name="print_order_id" value="{{ $prefill['print_order_id'] }}">
        @endif
        @if ($prefill['quotation_id'] ?? null)
            <input type="hidden" name="quotation_id" value="{{ $prefill['quotation_id'] }}">
        @endif

        <div class="grid gap-4 sm:grid-cols-2">
            <div class="space-y-1.5">
                <label for="customer-search" class="block text-sm font-medium text-text">Find customer</label>
                <input type="search" id="customer-search" class="crm-input" placeholder="Search by name or phone…" autocomplete="off">
            </div>
            <div>
                <label for="customer_id" class="form-label">Customer <span class="text-error" aria-hidden="true">*</span></label>
                <select id="customer_id" name="customer_id" class="crm-input" required>
                    <option value="">Select customer…</option>
                    @foreach ($customers as $customer)
                        <option value="{{ $customer->id }}"
                            data-search="{{ strtolower($customer->name.' '.$customer->phone.' '.$customer->phone_normalized) }}"
                            @selected((string) old('customer_id', $prefill['customer_id']) === (string) $customer->id)>
                            {{ $customer->name }}@if ($customer->phone) · {{ $customer->phone }}@endif
                        </option>
                    @endforeach
                </select>
                @error('customer_id')<p class="form-error">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="{{ $dateName }}" class="form-label">{{ $dateLabel }}</label>
                <input type="date" id="{{ $dateName }}" name="{{ $dateName }}" class="crm-input" value="{{ old($dateName, $prefill['due_date']) }}">
                @error($dateName)<p class="form-error">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="discount" class="form-label">Discount (GH₵)</label>
                <input type="number" id="discount" name="discount" min="0" step="0.01" class="crm-input" value="{{ old('discount', $prefill['discount']) }}" placeholder="0.00">
                @error('discount')<p class="form-error">{{ $message }}</p>@enderror
            </div>
        </div>

        @if (($prefill['paid_on_order'] ?? 0) > 0)
            <p class="rounded-lg border border-border bg-surface px-3 py-2 text-sm text-secondary">
                This order already has <strong>GH₵ {{ number_format((float) $prefill['paid_on_order'], 2) }}</strong> in confirmed payments — it will show as paid on the invoice.
            </p>
        @endif

        <div>
            <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                <span class="form-label mb-0">Line items</span>
                <div class="flex flex-wrap gap-2">
                    <button type="button" id="add-line" class="btn btn-secondary text-sm">+ Add a line</button>
                    @if ($priceList->isNotEmpty())
                        <span class="relative inline-block">
                            <button type="button" id="price-list-toggle" class="btn btn-secondary text-sm">+ From price list</button>
                            <div id="price-list-menu" class="absolute right-0 z-10 mt-1 hidden max-h-64 w-72 overflow-y-auto rounded-lg border border-border bg-card shadow-lg">
                                @foreach ($priceList as $item)
                                    <button type="button"
                                        class="flex w-full items-center justify-between px-3 py-2 text-left text-sm hover:bg-surface"
                                        data-price-label="{{ $item->label }}"
                                        data-price-value="{{ (float) $item->unit_price }}">
                                        <span>{{ $item->label }}</span>
                                        <span class="text-muted">GH₵ {{ number_format((float) $item->unit_price, 2) }}{{ $item->unit ? '/'.$item->unit : '' }}</span>
                                    </button>
                                @endforeach
                            </div>
                        </span>
                    @endif
                </div>
            </div>

            <div class="overflow-x-auto rounded-xl border border-border">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-border text-left text-muted">
                            <th class="px-3 py-2">Description</th>
                            <th class="w-24 px-3 py-2">Qty</th>
                            <th class="w-32 px-3 py-2">Unit price</th>
                            <th class="w-32 px-3 py-2 text-right">Amount</th>
                            <th class="w-12 px-3 py-2"></th>
                        </tr>
                    </thead>
                    <tbody id="line-items">
                        @php $initialItems = old('line_items', $prefill['line_items'] ?? [['description' => '', 'qty' => 1, 'unit_price' => '']]); @endphp
                        @foreach ($initialItems as $i => $item)
                            <tr class="line-item border-t border-border">
                                <td class="px-2 py-1.5"><input type="text" name="line_items[{{ $i }}][description]" class="crm-input" value="{{ $item['description'] ?? '' }}" maxlength="255" required></td>
                                <td class="px-2 py-1.5"><input type="number" name="line_items[{{ $i }}][qty]" class="crm-input qty" min="0" step="any" value="{{ $item['qty'] ?? 1 }}"></td>
                                <td class="px-2 py-1.5"><input type="number" name="line_items[{{ $i }}][unit_price]" class="crm-input price" min="0" step="0.01" value="{{ $item['unit_price'] ?? '' }}"></td>
                                <td class="px-3 py-1.5 text-right amount whitespace-nowrap">GH₵ 0.00</td>
                                <td class="px-2 py-1.5 text-center"><button type="button" class="remove-line text-muted hover:text-error" aria-label="Remove line">&times;</button></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @error('line_items')<p class="form-error">{{ $message }}</p>@enderror
            @error('line_items.*.description')<p class="form-error">{{ $message }}</p>@enderror
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="text-lg">
                Total: <strong id="live-total" class="font-semibold">GH₵ 0.00</strong>
            </div>
            <div class="flex flex-wrap gap-2">
                <button type="submit" class="btn btn-secondary" formaction="{{ $previewAction }}" formtarget="_blank">Preview PDF</button>
                <button type="submit" class="btn btn-secondary" name="delivery" value="draft">Save draft</button>
                <button type="submit" class="btn btn-primary" name="delivery" value="send">Save &amp; send on WhatsApp</button>
            </div>
        </div>

        <div>
            <label for="notes" class="form-label">Note / terms (optional)</label>
            <textarea id="notes" name="notes" rows="3" class="crm-input" maxlength="2000">{{ old('notes', $prefill['notes']) }}</textarea>
            @error('notes')<p class="form-error">{{ $message }}</p>@enderror
        </div>
    </form>
@endsection

@push('scripts')
<script>
(() => {
    const tbody = document.getElementById('line-items');
    const discountInput = document.getElementById('discount');
    const totalEl = document.getElementById('live-total');
    let index = {{ count($initialItems) }};

    const money = (v) => 'GH₵ ' + Number(v || 0).toLocaleString('en-GH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    const rowHtml = (i) => `
        <tr class="line-item border-t border-border">
            <td class="px-2 py-1.5"><input type="text" name="line_items[${i}][description]" class="crm-input" maxlength="255" required></td>
            <td class="px-2 py-1.5"><input type="number" name="line_items[${i}][qty]" class="crm-input qty" min="0" step="any" value="1"></td>
            <td class="px-2 py-1.5"><input type="number" name="line_items[${i}][unit_price]" class="crm-input price" min="0" step="0.01" value=""></td>
            <td class="px-3 py-1.5 text-right amount whitespace-nowrap">GH₵ 0.00</td>
            <td class="px-2 py-1.5 text-center"><button type="button" class="remove-line text-muted hover:text-error" aria-label="Remove line">&times;</button></td>
        </tr>`;

    const recalc = () => {
        let subtotal = 0;
        tbody.querySelectorAll('tr.line-item').forEach((row) => {
            const qty = parseFloat(row.querySelector('.qty')?.value) || 0;
            const price = parseFloat(row.querySelector('.price')?.value) || 0;
            const amount = qty * price;
            subtotal += amount;
            const cell = row.querySelector('.amount');
            if (cell) cell.textContent = money(amount);
        });
        const discount = parseFloat(discountInput?.value) || 0;
        totalEl.textContent = money(Math.max(0, subtotal - discount));
    };

    const addRow = (description = '', price = '') => {
        tbody.insertAdjacentHTML('beforeend', rowHtml(index));
        const row = tbody.lastElementChild;
        row.querySelector('[name$="[description]"]').value = description;
        row.querySelector('.price').value = price;
        index += 1;
        recalc();
    };

    document.getElementById('add-line')?.addEventListener('click', () => addRow());

    document.getElementById('price-list-toggle')?.addEventListener('click', (e) => {
        e.stopPropagation();
        document.getElementById('price-list-menu')?.classList.toggle('hidden');
    });
    document.addEventListener('click', () => document.getElementById('price-list-menu')?.classList.add('hidden'));
    document.querySelectorAll('#price-list-menu button').forEach((btn) => {
        btn.addEventListener('click', () => {
            addRow(btn.dataset.priceLabel || '', btn.dataset.priceValue || '');
            document.getElementById('price-list-menu')?.classList.add('hidden');
        });
    });

    tbody.addEventListener('click', (e) => {
        if (e.target.classList.contains('remove-line')) {
            e.target.closest('tr.line-item')?.remove();
            recalc();
        }
    });
    tbody.addEventListener('input', recalc);
    discountInput?.addEventListener('input', recalc);

    const search = document.getElementById('customer-search');
    const select = document.getElementById('customer_id');
    search?.addEventListener('input', () => {
        const q = search.value.trim().toLowerCase();
        select.querySelectorAll('option').forEach((opt) => {
            if (!opt.value) return;
            opt.hidden = q !== '' && !(opt.dataset.search || '').includes(q);
        });
    });

    recalc();
})();
</script>
@endpush
