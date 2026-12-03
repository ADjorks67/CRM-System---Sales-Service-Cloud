@php
    use App\Support\RelataDate;

    $specifications = $order->specifications ?? [];
    $orderType = $order->jobTypeDefinition();
    $usesQuantity = $orderType?->uses_quantity ?? true;
    $usesPickup = $orderType?->uses_pickup ?? true;
    $originalType = $originalJobType ?? null;
    $originalUsesPickup = $originalType?->uses_pickup ?? true;
    $originalUsesQuantity = $originalType?->uses_quantity ?? true;
    $original = $originalRequest ?? [];
    $selectedJobType = old('job_type', $order->job_type);
@endphp

{{-- Customer's original request — read-only snapshot, never edited by staff --}}
<section class="rounded-xl border border-border bg-page p-5">
    <div class="mb-4">
        <h2 class="text-base font-semibold">Customer's request</h2>
        <p class="mt-1 text-sm text-secondary">What the customer submitted. This is kept as a record and never changes.</p>
    </div>
    <dl class="grid gap-4 text-sm sm:grid-cols-2">
        <div><dt class="text-xs text-muted">Job type</dt><dd class="mt-1">{{ $originalJobTypeName ?? '—' }}</dd></div>
        @if ($originalUsesQuantity)
            <div><dt class="text-xs text-muted">Quantity</dt><dd class="mt-1">{{ isset($original['quantity']) ? number_format((int) $original['quantity']) : '—' }}</dd></div>
        @endif
        @foreach (($originalRows ?? []) as $label => $value)
            <div><dt class="text-xs text-muted">{{ $label }}</dt><dd class="mt-1 whitespace-pre-line">{{ $value }}</dd></div>
        @endforeach
        @if ($originalUsesPickup && ! empty($original['fulfillment_preference']))
            <div><dt class="text-xs text-muted">Fulfillment</dt><dd class="mt-1">{{ $original['fulfillment_preference'] === 'delivery' ? 'Delivery' : 'Collect' }}</dd></div>
        @endif
        @if ($originalUsesPickup && ! empty($original['requested_deadline_at']))
            <div><dt class="text-xs text-muted">{{ $originalType?->delivery_label ?? 'Requested pickup' }}</dt><dd class="mt-1">{{ RelataDate::friendly(\Illuminate\Support\Carbon::parse($original['requested_deadline_at'])) }}</dd></div>
        @endif
        @if (! empty($original['instructions']))
            <div class="sm:col-span-2"><dt class="text-xs text-muted">Instructions</dt><dd class="mt-1 whitespace-pre-line">{{ $original['instructions'] }}</dd></div>
        @endif
        @if (! empty($original['voice_note']))
            <div class="sm:col-span-2"><dt class="text-xs text-muted">Voice note</dt><dd class="mt-1">{{ $original['voice_note'] }} — see the Files tab to listen.</dd></div>
        @endif
    </dl>
</section>

{{-- Agreed details — staff-editable working copy --}}
<section class="mt-5 rounded-xl border border-border bg-card p-5">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-lg font-semibold">Agreed details</h2>
            <p class="mt-1 text-sm text-secondary">The details you confirmed with the customer.</p>
            @if (($needsDesignReview ?? false) && ! $isClosed)
                <p class="mt-2 inline-flex items-center rounded-full border border-border bg-page px-2.5 py-1 text-xs text-secondary">Design review needed</p>
            @endif
        </div>
        @can('update', $order)
            <button class="btn btn-secondary" type="button" data-edit-specifications>Edit</button>
        @endcan
    </div>

    @if (($priceLocked ?? false) && ! $isClosed)
        <div class="mb-4 rounded-lg border border-amber-500/40 bg-amber-500/10 px-3 py-2 text-sm" role="alert">
            This order already has a confirmed price or approved review. Changing the agreed details may affect what the customer expects.
            @if (! empty($specNotifyUrl))
                <a class="ml-1 font-medium underline" href="{{ $specNotifyUrl }}" target="_blank" rel="noopener">Notify customer of the change</a>
            @endif
        </div>
    @endif

    <dl class="grid gap-4 text-sm sm:grid-cols-2">
        <div><dt class="text-xs text-muted">Job type</dt><dd class="mt-1">{{ $order->job_type_name }}</dd></div>
        @if ($usesQuantity)
            <div><dt class="text-xs text-muted">Quantity</dt><dd class="mt-1">{{ number_format((int) $order->quantity) }}</dd></div>
        @endif
        @foreach (($specRows ?? []) as $label => $value)
            <div><dt class="text-xs text-muted">{{ $label }}</dt><dd class="mt-1 whitespace-pre-line">{{ $value }}</dd></div>
        @endforeach
        @if ($usesPickup)
            <div><dt class="text-xs text-muted">Fulfillment</dt><dd class="mt-1">{{ ucfirst((string) ($order->fulfillment_preference ?: 'collect')) }}</dd></div>
        @endif
        <div class="sm:col-span-2"><dt class="text-xs text-muted">Instructions</dt><dd class="mt-1 whitespace-pre-line">{{ $order->instructions ?: 'No additional instructions' }}</dd></div>
    </dl>

    @can('update', $order)
        <form method="post" action="{{ route('orders.details.update', $order) }}" enctype="multipart/form-data" class="mt-5 hidden space-y-4 border-t border-border pt-5" data-specification-form>
            @csrf @method('PUT')

            <div class="grid gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <label class="form-label" for="order_job_type">Job type <span class="req">*</span></label>
                    <select id="order_job_type" name="job_type" required class="crm-input">
                        @foreach ($jobTypes as $jt)
                            <option value="{{ $jt->key }}" @selected($selectedJobType === $jt->key)>{{ $jt->name }}{{ $jt->is_active ? '' : ' (inactive)' }}</option>
                        @endforeach
                    </select>
                    @error('job_type')<p class="form-error">{{ $message }}</p>@enderror
                </div>

                @foreach ($jobTypes as $jt)
                    @php($isActiveType = $selectedJobType === $jt->key)
                    <div class="{{ $isActiveType ? '' : 'hidden' }} sm:col-span-2" data-job-panel="{{ $jt->key }}" data-uses-quantity="{{ $jt->uses_quantity ? '1' : '0' }}" data-uses-pickup="{{ $jt->uses_pickup ? '1' : '0' }}">
                        <div class="grid gap-4 sm:grid-cols-2">
                            <x-job-fields
                                :fields="$jobTypeFields[$jt->key] ?? []"
                                :values="old('specifications', $specifications)"
                                :idPrefix="'staff_'.$jt->key"
                                :disabled="! $isActiveType"
                            />
                        </div>
                    </div>
                @endforeach

                <div class="{{ $orderType?->uses_quantity ? '' : 'hidden' }}" data-qty-block>
                    <label class="form-label" for="order_quantity">Quantity <span class="req">*</span></label>
                    <input id="order_quantity" type="number" min="1" max="100000" name="quantity" value="{{ old('quantity', $order->quantity) }}" class="crm-input" {{ $orderType?->uses_quantity ? '' : 'disabled' }}>
                    @error('quantity')<p class="form-error">{{ $message }}</p>@enderror
                </div>

                <div class="{{ $orderType?->uses_pickup ? '' : 'hidden' }}" data-pickup-block>
                    <label class="form-label" for="order_fulfillment">Fulfillment</label>
                    <select id="order_fulfillment" name="fulfillment_preference" class="crm-input" {{ $orderType?->uses_pickup ? '' : 'disabled' }}>
                        <option value="collect" @selected(old('fulfillment_preference', $order->fulfillment_preference) === 'collect')>Collect</option>
                        <option value="delivery" @selected(old('fulfillment_preference', $order->fulfillment_preference) === 'delivery')>Delivery</option>
                    </select>
                    @error('fulfillment_preference')<p class="form-error">{{ $message }}</p>@enderror
                </div>

                <div class="sm:col-span-2">
                    <label class="form-label" for="order_instructions">Instructions</label>
                    <textarea id="order_instructions" name="instructions" rows="3" class="crm-input min-h-[5rem] py-2">{{ old('instructions', $order->instructions) }}</textarea>
                    @error('instructions')<p class="form-error">{{ $message }}</p>@enderror
                </div>
            </div>

            <div class="flex flex-wrap gap-2">
                <button class="btn btn-primary" type="submit">Save agreed details</button>
                <button class="btn btn-secondary" type="button" data-close-specifications>Cancel</button>
            </div>
        </form>
    @endcan
</section>

@if (! $isClosed && auth()->user()?->isShopOwner() && ($liveBranches ?? collect())->count() > 1)
    <section class="mt-5 rounded-xl border border-border bg-card p-5">
        <h2 class="font-semibold">Transfer branch</h2><p class="mt-1 text-sm text-secondary">Move this order to another live branch. The change is recorded in Activity.</p>
        <form method="post" action="{{ route('orders.transfer-branch', $order) }}" class="mt-3 flex flex-wrap items-end gap-3">@csrf
            <div class="min-w-[14rem] flex-1"><label class="form-label" for="transfer_branch_id">Move to</label><select id="transfer_branch_id" name="branch_id" required class="crm-input">@foreach ($liveBranches as $branch)<option value="{{ $branch->id }}" @selected((int) $order->branch_id === (int) $branch->id)>{{ $branch->name }}</option>@endforeach</select></div>
            <button class="btn btn-secondary" type="submit">Transfer order</button>
        </form>
    </section>
@endif

@if (! $isClosed && ($hasGrowth ?? false))
    <section class="mt-5 rounded-xl border border-border bg-card p-5"><h2 class="font-semibold">Growth assignment &amp; deposit</h2><p class="mt-1 text-sm text-secondary">Assign the job and optionally override its deposit.</p>
        <div class="mt-3 grid gap-4 lg:grid-cols-2">
            @can('assign', $order)<form method="post" action="{{ route('orders.assign', $order) }}" class="space-y-2">@csrf<label class="form-label" for="assigned_to_user_id">Assigned staff</label><select id="assigned_to_user_id" name="assigned_to_user_id" class="crm-input"><option value="">Unassigned</option>@foreach ($assignableStaff ?? [] as $staff)<option value="{{ $staff->id }}" @selected((int) old('assigned_to_user_id', $order->assigned_to_user_id) === (int) $staff->id)>{{ $staff->name }}</option>@endforeach</select><p class="text-xs text-secondary">Currently: {{ $order->assignedTo?->name ?? 'Nobody' }}</p><button class="btn btn-secondary" type="submit">Save assignment</button></form>@endcan
            @can('overrideDeposit', $order)<form method="post" action="{{ route('orders.deposit-override', $order) }}" class="space-y-2">@csrf<label class="form-label" for="deposit_override_percent">Deposit override %</label><input id="deposit_override_percent" type="number" min="0" max="100" step="1" name="deposit_override_percent" class="crm-input" value="{{ old('deposit_override_percent', $order->deposit_override_percent) }}" placeholder="Shop rule: {{ $depositPercent ?? 0 }}%"><p class="text-xs text-secondary">Required now: GH₵ {{ number_format($depositRequired ?? 0, 2) }}. Leave blank to clear override.</p><button class="btn btn-secondary" type="submit">Save deposit override</button></form>@endcan
        </div>
    </section>
@endif

@push('scripts')
<script>
(() => {
    const editButton = document.querySelector('[data-edit-specifications]');
    const form = document.querySelector('[data-specification-form]');
    if (!editButton || !form) return;

    const jobType = document.getElementById('order_job_type');
    const quantityInput = document.getElementById('order_quantity');
    const OTHER_VALUES = ['other', 'custom'];

    function activePanel() {
        return document.querySelector('[data-job-panel="' + jobType.value + '"]');
    }

    function panelFieldValue(panel, key) {
        const wrap = panel.querySelector('[data-jf-field="' + key + '"]');
        if (!wrap) return null;
        const checks = wrap.querySelectorAll('input[type="checkbox"]');
        if (checks.length) {
            return Array.from(checks).filter((c) => c.checked).map((c) => c.value);
        }
        const el = wrap.querySelector('select, input, textarea');
        return el ? el.value : null;
    }

    function syncShowIf(panel) {
        panel.querySelectorAll('[data-show-if]').forEach((wrap) => {
            let rule;
            try { rule = JSON.parse(wrap.dataset.showIf); } catch (e) { return; }
            const actual = panelFieldValue(panel, rule.field);
            let show = true;
            if (Array.isArray(rule.in)) {
                show = Array.isArray(actual) ? rule.in.some((v) => actual.includes(v)) : rule.in.includes(actual);
            } else if (Object.prototype.hasOwnProperty.call(rule, 'equals')) {
                show = Array.isArray(actual) ? actual.includes(rule.equals) : actual === rule.equals;
            }
            wrap.classList.toggle('hidden', !show);
            wrap.querySelectorAll('input, select, textarea').forEach((el) => { el.disabled = !show; });
        });
    }

    function syncJobFieldExtras(panel) {
        panel.querySelectorAll('select[data-jf-other]').forEach((select) => {
            const wrap = document.getElementById(select.dataset.jfOther);
            if (!wrap) return;
            const show = OTHER_VALUES.includes(select.value);
            wrap.classList.toggle('hidden', !show);
            wrap.querySelectorAll('input').forEach((el) => {
                el.disabled = !show;
                el.required = show;
            });
        });

        panel.querySelectorAll('[data-jf-field]').forEach((fieldWrap) => {
            const checks = fieldWrap.querySelectorAll('input[type="checkbox"]');
            if (!checks.length) return;
            const otherWrap = fieldWrap.parentElement.querySelector('[data-jf-other-wrap][data-other-values]');
            if (!otherWrap) return;
            const allowed = (otherWrap.dataset.otherValues || '').split(',').filter(Boolean);
            const show = Array.from(checks).some((c) => c.checked && allowed.includes(c.value));
            otherWrap.classList.toggle('hidden', !show);
            otherWrap.querySelectorAll('input').forEach((el) => {
                el.disabled = !show;
                el.required = show;
            });
        });
    }

    function syncPanels() {
        const panel = activePanel();
        const usesQuantity = panel ? panel.dataset.usesQuantity === '1' : false;
        const usesPickup = panel ? panel.dataset.usesPickup === '1' : false;

        document.querySelectorAll('[data-job-panel]').forEach((el) => {
            const active = el === panel;
            el.classList.toggle('hidden', !active);
            el.querySelectorAll('input, select, textarea').forEach((field) => { field.disabled = !active; });
        });

        const qtyBlock = form.querySelector('[data-qty-block]');
        if (qtyBlock) {
            qtyBlock.classList.toggle('hidden', !usesQuantity);
            quantityInput.disabled = !usesQuantity;
            quantityInput.required = usesQuantity;
        }

        form.querySelectorAll('[data-pickup-block]').forEach((el) => {
            el.classList.toggle('hidden', !usesPickup);
            el.querySelectorAll('input, select, textarea').forEach((field) => { field.disabled = !usesPickup; });
        });

        if (panel) {
            syncShowIf(panel);
            syncJobFieldExtras(panel);
        }
    }

    editButton.addEventListener('click', () => {
        form.classList.remove('hidden');
        editButton.classList.add('hidden');
        syncPanels();
    });
    form.querySelector('[data-close-specifications]')?.addEventListener('click', () => {
        form.classList.add('hidden');
        editButton.classList.remove('hidden');
    });
    jobType?.addEventListener('change', syncPanels);
    form.addEventListener('change', (event) => {
        const target = event.target;
        if (target === jobType) return;
        const panel = activePanel();
        if (panel && panel.contains(target)) {
            syncShowIf(panel);
            syncJobFieldExtras(panel);
        }
    });
    form.addEventListener('input', (event) => {
        const panel = activePanel();
        const target = event.target;
        if (panel && target && panel.contains(target) && target.matches('input, textarea, select')) {
            syncShowIf(panel);
        }
    });
})();
</script>
@endpush
