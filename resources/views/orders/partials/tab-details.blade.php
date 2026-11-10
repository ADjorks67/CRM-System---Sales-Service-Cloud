@php
    use App\Support\RelataDate;
    use App\Support\RelataLabels;
    $specs = old('specifications', $order->specifications ?? []);
@endphp

<section class="form-section">
    <header class="form-section__header">
        <h2>Order details</h2>
        <p>Specification and customer contact. Save once when you are done.</p>
    </header>

    <form method="post" action="{{ route('orders.details.update', $order) }}" class="space-y-4">
        @csrf
        @method('PUT')

        <div class="grid gap-3 sm:grid-cols-2">
            <div>
                <label class="form-label" for="customer_name">Customer name</label>
                <input id="customer_name" name="customer_name" value="{{ old('customer_name', $order->customer?->name) }}" class="crm-input">
            </div>
            <div>
                <label class="form-label" for="customer_phone">Phone</label>
                <input id="customer_phone" name="customer_phone" value="{{ old('customer_phone', $order->customer?->phone) }}" class="crm-input">
            </div>
            <div class="sm:col-span-2">
                <label class="form-label" for="customer_email">Email <span class="opt">(optional)</span></label>
                <input id="customer_email" type="email" name="customer_email" value="{{ old('customer_email', $order->customer?->email) }}" class="crm-input">
            </div>
            <div>
                <label class="form-label" for="job_type">Job type <span class="req">*</span></label>
                <select id="job_type" name="job_type" required class="crm-input">
                    @foreach (RelataLabels::jobTypes() as $value => $label)
                        <option value="{{ $value }}" @selected(old('job_type', $order->job_type) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="form-label" for="quantity">Quantity <span class="req">*</span></label>
                <input id="quantity" type="number" min="1" name="quantity" required value="{{ old('quantity', $order->quantity) }}" class="crm-input">
            </div>
            <div>
                <label class="form-label" for="spec_size">Paper size</label>
                <select id="spec_size" name="specifications[size]" class="crm-input">
                    <option value="">Select…</option>
                    @foreach (RelataLabels::sizes() as $value => $label)
                        <option value="{{ $value }}" @selected(($specs['size'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <input class="crm-input mt-2" name="specifications[size_other]" value="{{ $specs['size_other'] ?? '' }}" placeholder="Other size details">
            </div>
            <div>
                <label class="form-label" for="spec_paper">Material</label>
                <select id="spec_paper" name="specifications[paper_type]" class="crm-input">
                    <option value="">Select…</option>
                    @foreach (RelataLabels::materials() as $value => $label)
                        <option value="{{ $value }}" @selected(($specs['paper_type'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <input class="crm-input mt-2" name="specifications[paper_type_other]" value="{{ $specs['paper_type_other'] ?? '' }}" placeholder="Other material">
            </div>
            <div>
                <label class="form-label" for="spec_color">Colour</label>
                <select id="spec_color" name="specifications[color]" class="crm-input">
                    <option value="">Select…</option>
                    @foreach (RelataLabels::colours() as $value => $label)
                        <option value="{{ $value }}" @selected(($specs['color'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="form-label" for="spec_sides">Sides</label>
                <select id="spec_sides" name="specifications[sides]" class="crm-input">
                    <option value="">Select…</option>
                    @foreach (RelataLabels::sides() as $value => $label)
                        <option value="{{ $value }}" @selected(($specs['sides'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="sm:col-span-2">
                <label class="form-label" for="spec_finishing">Finishing</label>
                <select id="spec_finishing" name="specifications[finishing]" class="crm-input">
                    <option value="">Select…</option>
                    @foreach (RelataLabels::finishing() as $value => $label)
                        <option value="{{ $value }}" @selected(($specs['finishing'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <input class="crm-input mt-2" name="specifications[finishing_other]" value="{{ $specs['finishing_other'] ?? '' }}" placeholder="Other finishing">
            </div>
            <div>
                <label class="form-label" for="fulfillment_preference">Fulfillment</label>
                <select id="fulfillment_preference" name="fulfillment_preference" class="crm-input">
                    <option value="collect" @selected(old('fulfillment_preference', $order->fulfillment_preference) === 'collect')>Collect</option>
                    <option value="delivery" @selected(old('fulfillment_preference', $order->fulfillment_preference) === 'delivery')>Delivery</option>
                </select>
            </div>
            <div class="sm:col-span-2">
                <label class="form-label" for="instructions">Instructions</label>
                <textarea id="instructions" name="instructions" rows="3" class="crm-input min-h-[5rem] py-2">{{ old('instructions', $order->instructions) }}</textarea>
            </div>
        </div>

        <dl class="grid gap-2 text-sm text-secondary sm:grid-cols-2">
            <div><dt class="text-muted">Requested pickup</dt><dd>{{ RelataDate::friendly($order->requested_deadline_at) }}</dd></div>
            <div><dt class="text-muted">Confirmed pickup</dt><dd>{{ $order->confirmed_deadline_at ? RelataDate::friendly($order->confirmed_deadline_at) : 'Not confirmed' }}</dd></div>
            <div><dt class="text-muted">Colour</dt><dd>{{ RelataLabels::label('color', $order->specifications['color'] ?? null) }}</dd></div>
            <div><dt class="text-muted">Sides</dt><dd>{{ RelataLabels::label('sides', $order->specifications['sides'] ?? null) }}</dd></div>
        </dl>

        <button class="btn btn-primary" type="submit">Save</button>
    </form>
</section>

@if ($hasGrowth ?? false)
    <section class="form-section mt-6">
        <header class="form-section__header">
            <h2>Growth assignment &amp; deposit</h2>
            <p>Assign the job and optionally override the deposit for this order only.</p>
        </header>
        <div class="grid gap-4 lg:grid-cols-2">
            @can('assign', $order)
                <form method="post" action="{{ route('orders.assign', $order) }}" class="space-y-2">
                    @csrf
                    <label class="form-label" for="assigned_to_user_id">Assigned staff</label>
                    <select id="assigned_to_user_id" name="assigned_to_user_id" class="crm-input">
                        <option value="">Unassigned</option>
                        @foreach ($assignableStaff ?? [] as $staff)
                            <option value="{{ $staff->id }}" @selected((int) old('assigned_to_user_id', $order->assigned_to_user_id) === (int) $staff->id)>
                                {{ $staff->name }}
                            </option>
                        @endforeach
                    </select>
                    <p class="text-xs text-secondary">Currently: {{ $order->assignedTo?->name ?? 'Nobody' }}</p>
                    <button class="btn btn-secondary" type="submit">Save assignment</button>
                </form>
            @endcan
            @can('confirmPrice', $order)
                <form method="post" action="{{ route('orders.deposit-override', $order) }}" class="space-y-2">
                    @csrf
                    <label class="form-label" for="deposit_override_percent">Deposit override %</label>
                    <input id="deposit_override_percent" type="number" min="0" max="100" step="1" name="deposit_override_percent" class="crm-input" value="{{ old('deposit_override_percent', $order->deposit_override_percent) }}" placeholder="Shop rule: {{ $depositPercent ?? 0 }}%">
                    <p class="text-xs text-secondary">Required now: GH₵ {{ number_format($depositRequired ?? 0, 2) }}. Leave blank to clear override.</p>
                    <button class="btn btn-secondary" type="submit">Save deposit override</button>
                </form>
            @endcan
        </div>
    </section>
@endif
