@extends('layouts.app')
@section('title', 'Shop settings · '.config('app.name'))
@section('content')
    <h1 class="mb-2 text-2xl font-semibold">Shop settings</h1>
    @if ($orderUrl)
        <p class="mb-4 text-sm">Public order link: <a class="text-accent underline break-all" href="{{ $orderUrl }}">{{ $orderUrl }}</a></p>
        <p class="mb-6 flex flex-wrap gap-2">
            <a class="btn btn-secondary" href="{{ $orderUrl }}" target="_blank" rel="noopener">Open order form</a>
            <a class="btn btn-primary" href="{{ route('shop.qr-poster') }}" target="_blank" rel="noopener">Print QR poster</a>
        </p>
    @endif

    <form method="post" action="{{ route('shop.settings.update') }}" class="form-section max-w-2xl space-y-4">
        @csrf @method('PUT')
        <x-form-field name="name" label="Shop name" :value="old('name', $company->name)" required />
        <x-form-field name="phone" label="Shop phone" :value="old('phone', $company->phone)" help="Shown to customers for WhatsApp follow-up" />

        <fieldset class="space-y-4 border-t border-border pt-4">
            <legend class="text-sm font-semibold uppercase tracking-wide text-muted">How customers pay you</legend>
            <p class="text-sm text-secondary">Relata never takes or holds customer money. @if ($hasGrowth) Publish your own MoMo, bank, or external Paystack payment link. @else Publish your Mobile Money number so customers can pay you directly. @endif</p>
            @php $methods = $settings['payment_methods'] ?? ['cash' => true, 'mobile_money' => true]; @endphp
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="accept_cash" value="1" class="size-4" @checked(old('accept_cash', $methods['cash'] ?? true))> Cash at pickup</label>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="accept_momo" value="1" class="size-4" @checked(old('accept_momo', $methods['mobile_money'] ?? true))> Mobile money</label>
            @if ($hasGrowth)
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="accept_bank" value="1" class="size-4" @checked(old('accept_bank', $methods['bank_transfer'] ?? false))> Bank transfer</label>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="accept_paystack_link" value="1" class="size-4" @checked(old('accept_paystack_link', $methods['paystack_link'] ?? false))> External Paystack / payment link</label>
            @endif

            <x-form-field name="momo_network" label="MoMo network" :value="old('momo_network', $settings['momo_network'] ?? '')" help="e.g. MTN, Vodafone, AirtelTigo" />
            <x-form-field name="momo_number" label="MoMo number" :value="old('momo_number', $settings['momo_number'] ?? '')" />
            <x-form-field name="momo_account_name" label="MoMo account name" :value="old('momo_account_name', $settings['momo_account_name'] ?? '')" />
            @if ($hasGrowth)
                <div>
                    <label class="form-label" for="bank_details">Bank details</label>
                    <textarea id="bank_details" name="bank_details" rows="3" class="crm-input min-h-[5rem] py-2">{{ old('bank_details', $settings['bank_details'] ?? '') }}</textarea>
                </div>
                <x-form-field name="paystack_payment_link" label="Your Paystack / payment link" type="url" :value="old('paystack_payment_link', $settings['paystack_payment_link'] ?? '')" help="Customers open this link on your provider. Relata does not process the payment." />
                <x-form-field name="paystack_payment_label" label="Payment link button label" :value="old('paystack_payment_label', $settings['paystack_payment_label'] ?? 'Pay online')" />
            @endif
        </fieldset>

        <fieldset class="space-y-4 border-t border-border pt-4">
            <legend class="text-sm font-semibold uppercase tracking-wide text-muted">Upfront deposits by job type</legend>
            <p class="text-sm text-secondary">You decide which jobs need a deposit before production. Leave blank to use the default.</p>
            <x-form-field name="deposit_percent" label="Default deposit percent" type="number" :value="old('deposit_percent', $settings['deposit_percent'] ?? '')" help="Used when a job type has no specific rule." />
            <label class="flex min-h-11 items-start gap-2 text-sm">
                <input type="checkbox" name="require_proof_approval_before_production" value="1" class="mt-1 size-4"
                    @checked(old('require_proof_approval_before_production', $settings['require_proof_approval_before_production'] ?? false))>
                <span>Require customer-approved proof before production (also enforced when proofs already exist on the order).</span>
            </label>
            <div class="grid gap-3 sm:grid-cols-2">
                @foreach ($jobTypes as $value => $label)
                    <div>
                        <label class="form-label" for="deposit_rules_{{ $value }}">{{ $label }} %</label>
                        <input id="deposit_rules_{{ $value }}" type="number" min="0" max="100" step="1" name="deposit_rules[{{ $value }}]" class="crm-input" value="{{ old('deposit_rules.'.$value, $settings['deposit_rules'][$value] ?? '') }}">
                    </div>
                @endforeach
            </div>
        </fieldset>

        @if ($hasGrowth)
            <fieldset class="space-y-4 border-t border-border pt-4">
                <legend class="text-sm font-semibold uppercase tracking-wide text-muted">Email customers (Growth)</legend>
                <label class="flex min-h-11 items-center gap-2 text-sm">
                    <input type="checkbox" name="email_notifications_enabled" value="1" class="size-4" @checked(old('email_notifications_enabled', $settings['email_notifications_enabled'] ?? false))>
                    Email customers about quotations, proofs, readiness and payments. Never attaches artwork. Capped per shop per day.
                </label>
                <x-form-field name="test_email" label="Send test email to" type="email" :value="old('test_email', auth()->user()->email)" />
                <label class="flex min-h-11 items-center gap-2 text-sm">
                    <input type="checkbox" name="send_test_email" value="1" class="size-4">
                    Also send a test email when saving
                </label>
            </fieldset>

            <fieldset class="space-y-4 border-t border-border pt-4">
                <legend class="text-sm font-semibold uppercase tracking-wide text-muted">Daily summary email (Growth)</legend>
                <label class="flex min-h-11 items-center gap-2 text-sm">
                    <input type="checkbox" name="daily_summary_enabled" value="1" class="size-4" @checked(old('daily_summary_enabled', $settings['daily_summary_enabled'] ?? false))>
                    Email me a daily summary after closing time (orders, collections, balances). Skipped on closed or empty days.
                </label>
                <x-form-field name="daily_summary_recipient" label="Summary recipient" type="email" :value="old('daily_summary_recipient', $settings['daily_summary_recipient'] ?? '')" help="Leave blank to use the shop owner's email." />
            </fieldset>

            <div>
                <label class="form-label" for="whatsapp_template">WhatsApp message template</label>
                <textarea id="whatsapp_template" name="whatsapp_template" rows="3" class="crm-input min-h-[5rem] py-2">{{ old('whatsapp_template', $settings['whatsapp_template'] ?? '') }}</textarea>
            </div>
        @endif

        <fieldset class="space-y-3 border-t border-border pt-4">
            <legend class="text-sm font-semibold uppercase tracking-wide text-muted">Opening hours</legend>
            <p class="text-sm text-secondary">Set which days you are open and the hours customers can request pickup.</p>

            <div class="space-y-2">
                @foreach ($openingHourDays as $dayKey => $dayLabel)
                    @php
                        $day = $openingHoursSchedule[$dayKey] ?? ['open' => false, 'opens_at' => null, 'closes_at' => null];
                        $isOpen = (bool) old("opening_hours_schedule.$dayKey.open", $day['open'] ?? false);
                    @endphp
                    <div
                        class="rounded-lg border border-border bg-surface px-3 py-3"
                        data-opening-day="{{ $dayKey }}"
                    >
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <p class="min-w-[6.5rem] text-sm font-medium text-primary">{{ $dayLabel }}</p>
                            <label class="flex min-h-11 items-center gap-2 text-sm">
                                <input
                                    type="hidden"
                                    name="opening_hours_schedule[{{ $dayKey }}][open]"
                                    value="0"
                                >
                                <input
                                    type="checkbox"
                                    name="opening_hours_schedule[{{ $dayKey }}][open]"
                                    value="1"
                                    class="size-4 rounded border-border"
                                    data-opening-toggle
                                    @checked($isOpen)
                                >
                                <span>Open</span>
                            </label>
                        </div>

                        <div class="mt-3 grid gap-3 sm:grid-cols-2" data-opening-times @if (! $isOpen) hidden @endif>
                            <div>
                                <label class="form-label" for="opens_at_{{ $dayKey }}">Opens</label>
                                <input
                                    id="opens_at_{{ $dayKey }}"
                                    type="time"
                                    name="opening_hours_schedule[{{ $dayKey }}][opens_at]"
                                    value="{{ old("opening_hours_schedule.$dayKey.opens_at", $day['opens_at'] ?? '08:00') }}"
                                    class="crm-input"
                                    @disabled(! $isOpen)
                                >
                                @error("opening_hours_schedule.$dayKey.opens_at")
                                    <p class="form-error">{{ $message }}</p>
                                @enderror
                            </div>
                            <div>
                                <label class="form-label" for="closes_at_{{ $dayKey }}">Closes</label>
                                <input
                                    id="closes_at_{{ $dayKey }}"
                                    type="time"
                                    name="opening_hours_schedule[{{ $dayKey }}][closes_at]"
                                    value="{{ old("opening_hours_schedule.$dayKey.closes_at", $day['closes_at'] ?? '18:00') }}"
                                    class="crm-input"
                                    @disabled(! $isOpen)
                                >
                                @error("opening_hours_schedule.$dayKey.closes_at")
                                    <p class="form-error">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        <p class="mt-2 text-sm text-secondary" data-opening-closed-label @if ($isOpen) hidden @endif>
                            Closed this day
                        </p>
                    </div>
                @endforeach
            </div>

        </fieldset>

        <input type="hidden" name="orders_paused" value="0">
        <label class="flex min-h-11 items-center gap-2 text-sm">
            <input type="checkbox" name="orders_paused" value="1" class="size-4 rounded border-border" @checked((string) old('orders_paused', $company->orders_paused ? '1' : '0') === '1')>
            Pause public order link
        </label>

        <x-form-field name="block_phone" label="Block phone number" help="Normalised and blocked from new public orders" />

        <fieldset class="space-y-4 border-t border-border pt-4">
            <legend class="text-sm font-semibold uppercase tracking-wide text-muted">Receipt branding</legend>
            <div>
                <span class="form-label" id="brand-colour-label">Brand colour</span>
                <p class="mb-2 text-xs text-muted">Used for the receipt top bar, the paid pill and the initials tile. Must be dark enough for white text (WCAG AA).</p>
                <div class="flex flex-wrap items-center gap-2" role="group" aria-labelledby="brand-colour-label">
                    @foreach ($brandSwatches as $swatch)
                        <button type="button" class="size-9 rounded-full border border-border" style="background:{{ $swatch }}" data-brand-swatch="{{ $swatch }}" aria-label="Use {{ $swatch }}" title="{{ $swatch }}"></button>
                    @endforeach
                    <input id="brand_color_picker" type="color" class="crm-input h-9 w-12 cursor-pointer p-1" value="{{ $brandColor }}" aria-label="Pick a brand colour">
                    <input id="receipt_brand_color" name="receipt_brand_color" type="text" class="crm-input w-32" maxlength="7" placeholder="#16181A" value="{{ old('receipt_brand_color', $brandColor) }}" aria-describedby="brand-colour-status">
                </div>
                <p id="brand-colour-status" class="mt-2 text-xs" role="status" aria-live="polite"></p>
                <button type="button" id="brand-colour-suggestion" class="btn btn-secondary mt-2 hidden text-xs"></button>
                @error('receipt_brand_color')<p class="form-error">{{ $message }}</p>@enderror

                <div class="mt-4 rounded-lg border border-border bg-white p-4" data-brand-preview>
                    <p class="mb-2 text-xs font-medium uppercase tracking-wide text-muted">Preview</p>
                    <div class="flex items-center gap-3">
                        <div class="h-10 flex-1 rounded-md" data-preview-bar style="background:{{ $brandColor }}">
                            <span class="px-3 text-sm font-semibold text-white">{{ $company->name }}</span>
                        </div>
                        <span class="rounded-full px-3 py-1 text-xs font-semibold text-white" data-preview-pill style="background:{{ $brandColor }}">Paid</span>
                        <span class="flex size-9 items-center justify-center rounded-lg text-sm font-bold text-white" data-preview-initials style="background:{{ $brandColor }}">{{ strtoupper(substr($company->name, 0, 1)) }}</span>
                    </div>
                </div>
            </div>
        </fieldset>

        <button class="btn btn-primary" type="submit">Save settings</button>
    </form>

    <section class="form-section mt-8 max-w-2xl" aria-labelledby="logo-heading">
        <h2 id="logo-heading" class="text-sm font-semibold uppercase tracking-wide text-muted">Shop logo on receipts</h2>
        <p class="mt-1 text-sm text-secondary">PNG, JPG or WebP up to 2 MB, at least 200px. Shown in the receipt header and as a faint watermark. Without a logo, receipts show your shop initials.</p>
        <div class="mt-3 flex min-h-24 items-center justify-center rounded-lg border border-dashed border-border bg-white p-4">
            @if ($logoDataUri)
                <img src="{{ $logoDataUri }}" alt="Shop logo" class="max-h-16 max-w-56 object-contain">
            @else
                <p class="text-sm text-muted">No logo uploaded.</p>
            @endif
        </div>
        <div class="mt-3 flex flex-wrap gap-3">
            <form method="post" action="{{ route('shop.settings.logo.store') }}" enctype="multipart/form-data" class="flex flex-wrap items-center gap-2">
                @csrf
                <input type="file" name="logo" accept="image/png,image/jpeg,image/webp" required class="crm-input">
                <button class="btn btn-secondary" type="submit">{{ $logoDataUri ? 'Replace logo' : 'Upload logo' }}</button>
            </form>
            @if ($logoDataUri)
                <form method="post" action="{{ route('shop.settings.logo.destroy') }}">
                    @csrf @method('delete')
                    <button class="btn btn-secondary" type="submit" onclick="return confirm('Remove the shop logo?')">Remove logo</button>
                </form>
            @endif
        </div>
        @error('logo')<p class="form-error mt-2">{{ $message }}</p>@enderror
    </section>
    <div class="mt-8 flex flex-wrap gap-x-6 gap-y-2">
        <a class="text-accent underline" href="{{ route('price-list.edit') }}">Edit price list</a>
        <a class="text-accent underline" href="{{ route('shop.job-types.index') }}">Manage job types</a>
    </div>

    <section class="form-section mt-8 max-w-2xl" aria-labelledby="job-types-heading">
        <h2 id="job-types-heading" class="text-sm font-semibold uppercase tracking-wide text-muted">Job types</h2>
        <p class="mt-1 text-sm text-secondary">The questions customers see on your public order form depend on the job type.</p>
        <ul class="mt-3 divide-y divide-border text-sm">
            @foreach ($jobTypeList as $jt)
                <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                    <span>
                        {{ $jt->name }}
                        <span class="text-xs text-muted">· {{ $jt->is_active ? 'Shown on order form' : 'Hidden from order form' }}</span>
                    </span>
                    <a class="text-accent underline" href="{{ route('shop.job-types.edit', $jt) }}">Edit</a>
                </li>
            @endforeach
        </ul>
        <a class="btn btn-secondary mt-3" href="{{ route('shop.job-types.create') }}">New job type</a>
    </section>
    @if ($blockedPhones->isNotEmpty())
        <h2 class="mt-8 text-sm font-semibold uppercase text-muted">Blocked phones</h2>
        <ul class="mt-2 text-sm">@foreach ($blockedPhones as $row)<li>{{ $row->phone_normalized }}</li>@endforeach</ul>
    @endif
@endsection

@push('scripts')
<script>
(() => {
    document.querySelectorAll('[data-opening-day]').forEach((row) => {
        const toggle = row.querySelector('[data-opening-toggle]');
        const times = row.querySelector('[data-opening-times]');
        const closedLabel = row.querySelector('[data-opening-closed-label]');
        if (!toggle || !times || !closedLabel) return;

        const sync = () => {
            const open = toggle.checked;
            times.hidden = !open;
            closedLabel.hidden = open;
            times.querySelectorAll('input').forEach((input) => {
                input.disabled = !open;
            });
        };

        toggle.addEventListener('change', sync);
        sync();
    });

    const brandInput = document.getElementById('receipt_brand_color');
    const brandPicker = document.getElementById('brand_color_picker');
    const brandStatus = document.getElementById('brand-colour-status');
    const brandSuggestionBtn = document.getElementById('brand-colour-suggestion');
    const brandForm = brandInput?.closest('form');
    const previewBar = document.querySelector('[data-preview-bar]');
    const previewPill = document.querySelector('[data-preview-pill]');
    const previewInitials = document.querySelector('[data-preview-initials]');
    const MIN_CONTRAST = 4.5;

    const normalizeHex = (value) => {
        let hex = (value || '').trim().toUpperCase();
        if (/^#[0-9A-F]{3}$/.test(hex)) {
            hex = '#' + hex[1] + hex[1] + hex[2] + hex[2] + hex[3] + hex[3];
        }
        return /^#[0-9A-F]{6}$/.test(hex) ? hex : null;
    };

    const luminance = (hex) => {
        const channels = [1, 3, 5].map((i) => {
            const c = parseInt(hex.substr(i, 2), 16) / 255;
            return c <= 0.03928 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4);
        });
        return 0.2126 * channels[0] + 0.7152 * channels[1] + 0.0722 * channels[2];
    };

    const contrastWithWhite = (hex) => (1.05) / (luminance(hex) + 0.05);

    const darkenSuggestion = (hex) => {
        let rgb = [1, 3, 5].map((i) => parseInt(hex.substr(i, 2), 16));
        for (let i = 0; i < 100; i++) {
            rgb = rgb.map((c) => Math.round(c * 0.92));
            const candidate = '#' + rgb.map((c) => c.toString(16).padStart(2, '0')).join('').toUpperCase();
            if (contrastWithWhite(candidate) >= MIN_CONTRAST) return candidate;
        }
        return '#16181A';
    };

    const setBrandColour = (value, { silent = false } = {}) => {
        if (!brandInput) return;
        brandInput.value = value;
        if (brandPicker && /^#[0-9a-fA-F]{6}$/.test(value)) brandPicker.value = value;
        syncBrandPreview();
        if (!silent) validateBrandColour();
    };

    const syncBrandPreview = () => {
        const hex = normalizeHex(brandInput?.value) || '#16181A';
        [previewBar, previewPill, previewInitials].forEach((el) => {
            if (el) el.style.background = hex;
        });
    };

    const validateBrandColour = () => {
        const raw = brandInput?.value ?? '';
        const hex = normalizeHex(raw);
        const submitBtn = brandForm?.querySelector('button[type="submit"]');

        if (raw.trim() !== '' && hex === null) {
            brandStatus.textContent = 'Enter a hex colour like #2D6A4F.';
            brandStatus.className = 'mt-2 text-xs text-red-600';
            brandSuggestionBtn.classList.add('hidden');
            if (submitBtn) submitBtn.disabled = true;
            return;
        }

        if (hex === null) {
            brandStatus.textContent = '';
            brandSuggestionBtn.classList.add('hidden');
            if (submitBtn) submitBtn.disabled = false;
            return;
        }

        const ratio = contrastWithWhite(hex);
        if (ratio >= MIN_CONTRAST) {
            brandStatus.textContent = 'Contrast ' + ratio.toFixed(2) + ':1 with white text — passes WCAG AA.';
            brandStatus.className = 'mt-2 text-xs text-green-700';
            brandSuggestionBtn.classList.add('hidden');
            if (submitBtn) submitBtn.disabled = false;
            return;
        }

        const suggestion = darkenSuggestion(hex);
        brandStatus.textContent = 'Contrast ' + ratio.toFixed(2) + ':1 is too low for white text (needs 4.5:1). Saving is blocked until you pick a darker colour.';
        brandStatus.className = 'mt-2 text-xs text-amber-700';
        brandSuggestionBtn.textContent = 'Use suggested ' + suggestion;
        brandSuggestionBtn.dataset.suggestion = suggestion;
        brandSuggestionBtn.classList.remove('hidden');
        if (submitBtn) submitBtn.disabled = true;
    };

    document.querySelectorAll('[data-brand-swatch]').forEach((swatch) => {
        swatch.addEventListener('click', () => setBrandColour(swatch.dataset.brandSwatch));
    });
    brandPicker?.addEventListener('input', () => setBrandColour(brandPicker.value));
    brandInput?.addEventListener('input', () => {
        syncBrandPreview();
        validateBrandColour();
    });
    brandSuggestionBtn?.addEventListener('click', () => {
        setBrandColour(brandSuggestionBtn.dataset.suggestion || '');
    });

    syncBrandPreview();
    validateBrandColour();
})();
</script>
@endpush
