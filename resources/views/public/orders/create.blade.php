<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Order from {{ $shop->name }} — Relata</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-[var(--navy)] text-[var(--text)] antialiased">
    <main class="mx-auto max-w-2xl px-4 py-6 sm:py-8">
        <p class="text-sm text-[var(--accent)]">{{ $shop->name }}</p>
        <h1 class="mt-2 text-2xl font-semibold sm:text-3xl">Place a print order</h1>
        <p class="mt-2 text-sm text-[var(--text-secondary)]">No account needed. Tell us what you need, attach artwork if you have it, and the shop will confirm price and timing.</p>

        @if ($errors->any())
            <div class="mt-6 rounded-[var(--radius-md)] border border-[var(--danger)] bg-[var(--surface)] px-4 py-3 text-sm" role="alert">
                <p class="font-medium text-[var(--danger)]">Please fix the highlighted fields and try again.</p>
                <ul class="mt-2 list-disc space-y-1 pl-5 text-[var(--text-secondary)]">
                    @foreach ($errors->all() as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form
            method="post"
            action="{{ route('public.orders.store', $shop->slug) }}"
            enctype="multipart/form-data"
            class="mt-8 space-y-6"
            id="public-order-form"
            data-price-list='@json($priceList ?? [])'
            novalidate
        >
            @csrf

            <div class="hidden" aria-hidden="true">
                <label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
            </div>

            <section class="form-section">
                <header class="form-section__header">
                    <h2>Customer information</h2>
                    <p>So the shop can reach you about this job.</p>
                </header>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label class="form-label" for="name">Your name <span class="req">*</span></label>
                        <input id="name" name="name" value="{{ old('name') }}" required autocomplete="name" class="crm-input" placeholder="Ama Mensah">
                        @error('name')<p class="form-error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="form-label" for="phone">Phone number <span class="req">*</span></label>
                        <input id="phone" name="phone" value="{{ old('phone') }}" required autocomplete="tel" class="crm-input" placeholder="0241234567" inputmode="tel">
                        <p class="form-help">Ghana mobile numbers work best (e.g. 024…).</p>
                        @error('phone')<p class="form-error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="form-label" for="email">Email <span class="opt">(optional)</span></label>
                        <input id="email" type="email" name="email" value="{{ old('email') }}" autocomplete="email" class="crm-input" placeholder="you@example.com">
                        @error('email')<p class="form-error">{{ $message }}</p>@enderror
                    </div>
                </div>
            </section>

            <section class="form-section">
                <header class="form-section__header">
                    <h2>Printing job details</h2>
                    <p>Describe the work so the shop can quote accurately.</p>
                </header>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label class="form-label" for="job_type">Job type <span class="req">*</span></label>
                        <select id="job_type" name="job_type" required class="crm-input" data-other-trigger="job_type_other_wrap">
                            @foreach ([
                                'document_printing' => 'Document printing (A4 / A3 pages)',
                                'photocopy' => 'Photocopying',
                                'business_cards' => 'Business cards',
                                'flyers' => 'Flyers',
                                'banner' => 'Banner or poster',
                                'tshirt' => 'T-shirt printing',
                                'invitations' => 'Invitations',
                                'design' => 'Graphic design help',
                                'other' => 'Something else',
                            ] as $value => $label)
                                <option value="{{ $value }}" @selected(old('job_type', 'document_printing') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('job_type')<p class="form-error">{{ $message }}</p>@enderror
                    </div>

                    <div class="sm:col-span-2 {{ old('job_type') === 'other' ? '' : 'hidden' }}" id="job_type_other_wrap" data-other-wrap>
                        <label class="form-label" for="job_type_other">What do you need printed? <span class="req">*</span></label>
                        <input id="job_type_other" name="job_type_other" value="{{ old('job_type_other', old('specifications.job_type_other')) }}" class="crm-input" placeholder="e.g. Menu cards, stickers, certificate printing" maxlength="200">
                        <p class="form-help">Tell the shop what you want if it is not in the list.</p>
                        @error('job_type_other')<p class="form-error">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label class="form-label" for="quantity">Quantity <span class="req">*</span></label>
                        <input id="quantity" type="number" min="1" max="100000" name="quantity" value="{{ old('quantity', 1) }}" required class="crm-input">
                        @error('quantity')<p class="form-error">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label class="form-label" for="fulfillment_preference">Collection or delivery</label>
                        <select id="fulfillment_preference" name="fulfillment_preference" class="crm-input" data-other-trigger="delivery_address_wrap" data-other-value="delivery">
                            <option value="collect" @selected(old('fulfillment_preference', 'collect') === 'collect')>I will collect</option>
                            <option value="delivery" @selected(old('fulfillment_preference') === 'delivery')>Delivery (if the shop offers it)</option>
                        </select>
                        @error('fulfillment_preference')<p class="form-error">{{ $message }}</p>@enderror
                    </div>

                    <div class="sm:col-span-2 {{ old('fulfillment_preference') === 'delivery' ? '' : 'hidden' }}" id="delivery_address_wrap" data-other-wrap>
                        <label class="form-label" for="delivery_address">Delivery address <span class="req">*</span></label>
                        <textarea id="delivery_address" name="delivery_address" rows="3" class="crm-input min-h-[5rem] py-2" placeholder="Street, landmark, area, city" maxlength="500">{{ old('delivery_address', old('specifications.delivery_address')) }}</textarea>
                        <p class="form-help">The shop will confirm whether they can deliver here and any delivery fee.</p>
                        @error('delivery_address')<p class="form-error">{{ $message }}</p>@enderror
                    </div>

                    <div data-spec-field="size">
                        <label class="form-label" for="spec_size">Size / dimensions</label>
                        <select id="spec_size" name="specifications[size]" class="crm-input" data-other-trigger="spec_size_other_wrap">
                            <option value="">Not sure yet</option>
                            @foreach (\App\Support\RelataLabels::sizes() as $value => $label)
                                @continue(in_array($value, ['not_sure'], true))
                                <option value="{{ $value }}" @selected(old('specifications.size') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <div class="mt-2 {{ in_array(old('specifications.size'), ['other', 'custom'], true) ? '' : 'hidden' }}" id="spec_size_other_wrap" data-other-wrap data-other-values="other,custom">
                            <label class="form-label" for="spec_size_other">Describe the size</label>
                            <input id="spec_size_other" name="specifications[size_other]" value="{{ old('specifications.size_other') }}" class="crm-input" placeholder="e.g. 3 × 2 ft, 10cm round">
                        </div>
                    </div>

                    <div data-spec-field="paper_type">
                        <label class="form-label" for="spec_paper">Paper / material</label>
                        <select id="spec_paper" name="specifications[paper_type]" class="crm-input" data-other-trigger="spec_paper_other_wrap">
                            <option value="">Not sure yet</option>
                            @foreach (\App\Support\RelataLabels::materials() as $value => $label)
                                @continue($value === 'not_sure')
                                <option value="{{ $value }}" @selected(old('specifications.paper_type') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <div class="mt-2 {{ old('specifications.paper_type') === 'other' ? '' : 'hidden' }}" id="spec_paper_other_wrap" data-other-wrap>
                            <label class="form-label" for="spec_paper_other">Describe the material</label>
                            <input id="spec_paper_other" name="specifications[paper_type_other]" value="{{ old('specifications.paper_type_other') }}" class="crm-input" placeholder="e.g. 300gsm ivory card">
                        </div>
                    </div>

                    <div data-spec-field="color">
                        <label class="form-label" for="spec_color">Colour</label>
                        <select id="spec_color" name="specifications[color]" class="crm-input" data-other-trigger="spec_color_other_wrap">
                            <option value="">Not sure yet</option>
                            @foreach (\App\Support\RelataLabels::colours() as $value => $label)
                                @continue($value === 'not_sure')
                                <option value="{{ $value }}" @selected(old('specifications.color') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <div class="mt-2 {{ old('specifications.color') === 'other' ? '' : 'hidden' }}" id="spec_color_other_wrap" data-other-wrap>
                            <label class="form-label" for="spec_color_other">Describe the colour</label>
                            <input id="spec_color_other" name="specifications[color_other]" value="{{ old('specifications.color_other') }}" class="crm-input" placeholder="e.g. Gold foil on cream">
                        </div>
                    </div>

                    <div data-spec-field="sides">
                        <label class="form-label" for="spec_sides">Sides</label>
                        <select id="spec_sides" name="specifications[sides]" class="crm-input" data-other-trigger="spec_sides_other_wrap">
                            <option value="">Not sure yet</option>
                            @foreach (\App\Support\RelataLabels::sides() as $value => $label)
                                @continue($value === 'not_sure')
                                <option value="{{ $value }}" @selected(old('specifications.sides') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <div class="mt-2 {{ old('specifications.sides') === 'other' ? '' : 'hidden' }}" id="spec_sides_other_wrap" data-other-wrap>
                            <label class="form-label" for="spec_sides_other">Describe the sides</label>
                            <input id="spec_sides_other" name="specifications[sides_other]" value="{{ old('specifications.sides_other') }}" class="crm-input" placeholder="e.g. Colour one side, black and white on the back">
                        </div>
                    </div>

                    <div class="sm:col-span-2" data-spec-field="finishing">
                        <label class="form-label" for="spec_finishing">Finishing</label>
                        <select id="spec_finishing" name="specifications[finishing]" class="crm-input" data-other-trigger="spec_finishing_other_wrap">
                            <option value="">Not sure yet</option>
                            @foreach (\App\Support\RelataLabels::finishing() as $value => $label)
                                @continue($value === 'not_sure')
                                <option value="{{ $value }}" @selected(old('specifications.finishing') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <div class="mt-2 {{ old('specifications.finishing') === 'other' ? '' : 'hidden' }}" id="spec_finishing_other_wrap" data-other-wrap>
                            <label class="form-label" for="spec_finishing_other">Describe the finishing</label>
                            <input id="spec_finishing_other" name="specifications[finishing_other]" value="{{ old('specifications.finishing_other') }}" class="crm-input" placeholder="e.g. eyelet corners, spiral bind">
                        </div>
                    </div>

                    <div class="sm:col-span-2">
                        <label class="form-label" for="instructions">Description & special instructions <span class="opt">(optional)</span></label>
                        <textarea id="instructions" name="instructions" rows="4" class="crm-input min-h-[6rem] py-2" placeholder="Pages to print, colour notes, binding, design changes…">{{ old('instructions') }}</textarea>
                        @error('instructions')<p class="form-error">{{ $message }}</p>@enderror
                    </div>

                    <div class="sm:col-span-2" data-slot-picker>
                        <label class="form-label" for="slot-picker-toggle">Requested pickup day &amp; time</label>
                        <input type="hidden" id="requested_deadline_at" name="requested_deadline_at" value="{{ old('requested_deadline_at') }}">
                        <button
                            type="button"
                            id="slot-picker-toggle"
                            class="crm-input flex w-full items-center justify-between text-left"
                            aria-haspopup="dialog"
                            aria-expanded="false"
                            aria-controls="slot-picker-panel"
                        >
                            <span data-slot-summary class="truncate text-[var(--text)]">
                                {{ old('requested_deadline_at') ? \Illuminate\Support\Carbon::parse(old('requested_deadline_at'))->timezone('Africa/Accra')->format('D, j M Y · g:i A') : 'Choose a day on the calendar' }}
                            </span>
                            <span class="shrink-0 text-[var(--accent)]">Calendar</span>
                        </button>

                        <div
                            id="slot-picker-panel"
                            class="slot-picker hidden"
                            role="dialog"
                            aria-label="Choose pickup day and time"
                            hidden
                            data-slot-calendar='@json($slotCalendar ?? [])'
                            data-shop-contact="{{ $shopContact ?? '' }}"
                        >
                            <div class="slot-picker__header">
                                <p class="slot-picker__title">Pick a day</p>
                                <button type="button" class="slot-picker__close" data-slot-close aria-label="Close calendar">Close</button>
                            </div>
                            <div class="slot-picker__days" data-slot-days role="listbox" aria-label="Available days"></div>
                            <p class="slot-picker__status" data-slot-status role="status"></p>
                            <div class="slot-picker__times hidden" data-slot-times></div>
                            <div class="slot-picker__footer">
                                <button type="button" class="btn btn-secondary" data-slot-clear>No preference</button>
                                <button type="button" class="btn btn-primary" data-slot-done>Done</button>
                            </div>
                        </div>

                        <p class="form-help">
                            Choose an open day, then an available time. Full days stay locked.
                            @if (! empty($shopContact))
                                Need help? Contact the shop on <a class="text-[var(--accent)] underline" href="tel:{{ preg_replace('/\s+/', '', $shopContact) }}">{{ $shopContact }}</a>.
                            @else
                                If every day looks full, contact the shop to arrange a time.
                            @endif
                            The shop still confirms the final pickup time.
                        </p>
                        @error('requested_deadline_at')<p class="form-error">{{ $message }}</p>@enderror
                    </div>
                </div>

                <p id="estimate-banner" class="mt-4 hidden rounded-[var(--radius-sm)] border border-[var(--border)] bg-[var(--navy)] px-3 py-2 text-sm text-[var(--text-secondary)]" aria-live="polite"></p>
            </section>

            <section class="form-section form-section--accent" id="artwork-section">
                <header class="form-section__header">
                    <h2>Artwork &amp; file uploads</h2>
                    <p>Attach PDFs, images, or design files for this job. Optional if you will bring files to the shop.</p>
                </header>

                <div
                    id="file-dropzone"
                    class="file-dropzone"
                    tabindex="0"
                    role="button"
                    aria-controls="files"
                    aria-describedby="file-help"
                >
                    <input
                        id="files"
                        type="file"
                        name="files[]"
                        multiple
                        class="sr-only"
                        accept=".pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.jpg,.jpeg,.png,.webp,.heic,.heif,.cdr,.psd,.ai,.eps,.svg,application/pdf,image/*"
                    >
                    <div class="pointer-events-none text-center">
                        <p class="text-sm font-medium text-[var(--text)] sm:hidden">Tap to add files</p>
                        <p class="mt-1 hidden text-sm font-medium text-[var(--text)] sm:block">Drag and drop files here, or browse</p>
                        <p class="mt-1 text-sm text-[var(--accent)] underline sm:hidden">Browse photos &amp; files</p>
                        <p class="mt-1 hidden text-sm text-[var(--text-muted)] sm:block">or <span class="text-[var(--accent)] underline">browse your device</span></p>
                        <p id="file-help" class="mt-3 text-xs text-[var(--text-muted)]">PDF, Word (.doc/.docx), JPG, PNG, WebP, HEIC, AI, PSD, EPS, CDR, SVG · up to 10 files · 100 MB each</p>
                    </div>
                </div>

                <ul id="file-list" class="mt-4 space-y-2" aria-live="polite"></ul>
                @error('files')<p class="form-error">{{ $message }}</p>@enderror
                @error('files.*')<p class="form-error">{{ $message }}</p>@enderror
            </section>

            <section class="form-section">
                <label class="flex items-start gap-3 text-sm">
                    <input type="checkbox" name="consent" value="1" class="mt-1 size-4 rounded border-[var(--border)]" required @checked(old('consent'))>
                    <span>I agree that {{ $shop->name }} may use my details and files to complete this order. <span class="req">*</span></span>
                </label>
                @error('consent')<p class="form-error">{{ $message }}</p>@enderror

                <button type="submit" id="order-submit" class="btn btn-primary mt-4 min-h-11 w-full">
                    <span data-label>Submit order</span>
                    <span data-loading class="hidden">Submitting…</span>
                </button>
            </section>
        </form>
    </main>

    <script>
        (function () {
            const form = document.getElementById('public-order-form');
            const dropzone = document.getElementById('file-dropzone');
            const input = document.getElementById('files');
            const list = document.getElementById('file-list');
            const submit = document.getElementById('order-submit');
            const jobType = document.getElementById('job_type');
            const quantity = document.getElementById('quantity');
            const estimateBanner = document.getElementById('estimate-banner');
            const maxBytes = 100 * 1024 * 1024;
            const allowed = new Set(['pdf','doc','docx','ppt','pptx','xls','xlsx','jpg','jpeg','png','webp','heic','heif','cdr','psd','ai','eps','svg']);
            let selected = [];

            const priceList = (() => {
                try { return JSON.parse(form.dataset.priceList || '[]'); } catch (e) { return []; }
            })();

            const specVisibility = {
                document_printing: ['size', 'paper_type', 'color', 'sides', 'finishing'],
                photocopy: ['size', 'color', 'sides'],
                business_cards: ['paper_type', 'color', 'sides', 'finishing'],
                flyers: ['size', 'paper_type', 'color', 'sides', 'finishing'],
                banner: ['size', 'finishing'],
                tshirt: ['size', 'color'],
                invitations: ['size', 'paper_type', 'color', 'finishing'],
                design: [],
                other: ['size', 'paper_type', 'color', 'sides', 'finishing'],
            };

            function formatBytes(bytes) {
                if (bytes < 1024) return bytes + ' B';
                if (bytes < 1048576) return (bytes / 1024).toFixed(1) + ' KB';
                return (bytes / 1048576).toFixed(1) + ' MB';
            }

            function syncInput() {
                const dt = new DataTransfer();
                selected.forEach((file) => dt.items.add(file));
                input.files = dt.files;
                renderList();
            }

            function renderList() {
                list.innerHTML = '';
                selected.forEach((file, index) => {
                    const li = document.createElement('li');
                    li.className = 'file-chip';
                    li.innerHTML = '<div><p class="truncate font-medium">' + file.name.replace(/[<>&]/g, '') + '</p><p class="text-xs text-[var(--text-muted)]">' + formatBytes(file.size) + '</p></div>';
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'text-sm text-[var(--danger)] underline';
                    btn.textContent = 'Remove';
                    btn.addEventListener('click', () => {
                        selected.splice(index, 1);
                        syncInput();
                    });
                    li.appendChild(btn);
                    list.appendChild(li);
                });
            }

            function addFiles(fileList) {
                Array.from(fileList || []).forEach((file) => {
                    const ext = (file.name.split('.').pop() || '').toLowerCase();
                    if (!allowed.has(ext)) {
                        alert('Unsupported file: ' + file.name);
                        return;
                    }
                    if (file.size > maxBytes) {
                        alert(file.name + ' is larger than 100 MB.');
                        return;
                    }
                    if (selected.length >= 10) {
                        alert('You can upload up to 10 files.');
                        return;
                    }
                    selected.push(file);
                });
                syncInput();
            }

            function syncOtherField(select) {
                const wrapId = select.getAttribute('data-other-trigger');
                if (!wrapId) return;
                const wrap = document.getElementById(wrapId);
                if (!wrap) return;
                const values = (wrap.getAttribute('data-other-values') || select.getAttribute('data-other-value') || 'other')
                    .split(',')
                    .map((v) => v.trim())
                    .filter(Boolean);
                const show = values.includes(select.value);
                wrap.classList.toggle('hidden', !show);
                wrap.querySelectorAll('input, textarea').forEach((field) => {
                    if (show && (wrapId === 'job_type_other_wrap' || wrapId === 'delivery_address_wrap')) {
                        field.required = true;
                    } else {
                        field.required = false;
                        if (!show) field.value = field.value; // keep typed text if they switch back later
                    }
                });
            }

            function updateSpecs() {
                const visible = new Set(specVisibility[jobType.value] || []);
                document.querySelectorAll('[data-spec-field]').forEach((el) => {
                    const key = el.getAttribute('data-spec-field');
                    el.classList.toggle('hidden', visible.size > 0 && !visible.has(key));
                });
                document.querySelectorAll('[data-other-trigger]').forEach((select) => syncOtherField(select));
                updateEstimate();
            }

            function updateEstimate() {
                const match = priceList.find((row) => row.job_type === jobType.value);
                if (!match) {
                    estimateBanner.classList.add('hidden');
                    estimateBanner.textContent = '';
                    return;
                }
                const qty = Math.max(1, parseInt(quantity.value || '1', 10) || 1);
                const amount = (Number(match.unit_price) * qty).toFixed(2);
                estimateBanner.textContent = 'Provisional estimate: GH₵ ' + amount + ' (' + match.label + '). The shop will confirm the final price.';
                estimateBanner.classList.remove('hidden');
            }

            dropzone.addEventListener('click', () => input.click());
            dropzone.addEventListener('keydown', (e) => {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    input.click();
                }
            });
            input.addEventListener('change', () => addFiles(input.files));
            ;['dragenter', 'dragover'].forEach((evt) => {
                dropzone.addEventListener(evt, (e) => {
                    e.preventDefault();
                    dropzone.classList.add('is-dragging');
                });
            });
            ;['dragleave', 'drop'].forEach((evt) => {
                dropzone.addEventListener(evt, (e) => {
                    e.preventDefault();
                    dropzone.classList.remove('is-dragging');
                });
            });
            dropzone.addEventListener('drop', (e) => addFiles(e.dataTransfer.files));

            jobType.addEventListener('change', updateSpecs);
            quantity.addEventListener('input', updateEstimate);
            document.querySelectorAll('[data-other-trigger]').forEach((select) => {
                select.addEventListener('change', () => syncOtherField(select));
            });
            updateSpecs();

            form.addEventListener('submit', () => {
                submit.disabled = true;
                submit.querySelector('[data-label]').classList.add('hidden');
                submit.querySelector('[data-loading]').classList.remove('hidden');
            });

            (function initSlotPicker() {
                const root = document.querySelector('[data-slot-picker]');
                const panel = document.getElementById('slot-picker-panel');
                const toggle = document.getElementById('slot-picker-toggle');
                const hidden = document.getElementById('requested_deadline_at');
                const summary = root?.querySelector('[data-slot-summary]');
                if (!root || !panel || !toggle || !hidden || !summary) return;

                const daysEl = panel.querySelector('[data-slot-days]');
                const timesEl = panel.querySelector('[data-slot-times]');
                const statusEl = panel.querySelector('[data-slot-status]');
                const contact = panel.dataset.shopContact || '';
                let days = [];
                try { days = JSON.parse(panel.dataset.slotCalendar || '[]'); } catch (e) { days = []; }

                let selectedDate = null;
                let selectedValue = hidden.value || '';

                function formatSummary(value) {
                    if (!value) return 'Choose a day on the calendar';
                    const d = new Date(value);
                    if (Number.isNaN(d.getTime())) return value;
                    return d.toLocaleString('en-GB', {
                        weekday: 'short', day: 'numeric', month: 'short', year: 'numeric',
                        hour: 'numeric', minute: '2-digit', hour12: true,
                    }).replace(',', ' ·');
                }

                function contactHint() {
                    return contact
                        ? ` Contact the shop on ${contact} if you need another arrangement.`
                        : ' Contact the shop if you need another arrangement.';
                }

                function setOpen(open) {
                    panel.classList.toggle('hidden', !open);
                    panel.hidden = !open;
                    toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
                }

                function renderDays() {
                    daysEl.innerHTML = '';
                    days.forEach((day) => {
                        const btn = document.createElement('button');
                        btn.type = 'button';
                        btn.className = 'slot-day';
                        btn.dataset.status = day.status;
                        btn.dataset.date = day.date;
                        btn.setAttribute('role', 'option');
                        btn.setAttribute('aria-selected', selectedDate === day.date ? 'true' : 'false');
                        if (day.status !== 'available') {
                            btn.disabled = true;
                            btn.dataset.badge = day.status === 'full' ? 'Full' : 'Closed';
                        }
                        btn.innerHTML = `<span>${day.weekday}</span><strong>${day.label}</strong>`;
                        btn.addEventListener('click', () => selectDay(day));
                        daysEl.appendChild(btn);
                    });
                }

                function selectDay(day) {
                    selectedDate = day.date;
                    renderDays();
                    statusEl.textContent = day.message + (day.status === 'available' ? '' : contactHint());
                    statusEl.classList.toggle('is-warning', day.status !== 'available');

                    if (day.status !== 'available') {
                        timesEl.classList.add('hidden');
                        timesEl.innerHTML = '';
                        selectedValue = '';
                        hidden.value = '';
                        summary.textContent = formatSummary('');
                        return;
                    }

                    timesEl.classList.remove('hidden');
                    timesEl.innerHTML = '';
                    day.times.forEach((time) => {
                        const btn = document.createElement('button');
                        btn.type = 'button';
                        btn.className = 'slot-time';
                        btn.textContent = time.label;
                        btn.setAttribute('aria-pressed', selectedValue === time.value ? 'true' : 'false');
                        btn.addEventListener('click', () => {
                            selectedValue = time.value;
                            hidden.value = time.value;
                            summary.textContent = formatSummary(time.value);
                            timesEl.querySelectorAll('.slot-time').forEach((el) => {
                                el.setAttribute('aria-pressed', el === btn ? 'true' : 'false');
                            });
                            statusEl.textContent = 'Selected ' + formatSummary(time.value) + '. The shop will confirm this time.';
                            statusEl.classList.remove('is-warning');
                        });
                        timesEl.appendChild(btn);
                    });
                }

                toggle.addEventListener('click', () => setOpen(panel.hidden));
                panel.querySelector('[data-slot-close]')?.addEventListener('click', () => setOpen(false));
                panel.querySelector('[data-slot-done]')?.addEventListener('click', () => setOpen(false));
                panel.querySelector('[data-slot-clear]')?.addEventListener('click', () => {
                    selectedDate = null;
                    selectedValue = '';
                    hidden.value = '';
                    summary.textContent = formatSummary('');
                    statusEl.textContent = 'No preferred time selected.';
                    statusEl.classList.remove('is-warning');
                    timesEl.classList.add('hidden');
                    timesEl.innerHTML = '';
                    renderDays();
                });

                document.addEventListener('keydown', (event) => {
                    if (event.key === 'Escape' && !panel.hidden) setOpen(false);
                });

                renderDays();
                if (selectedValue) {
                    const match = days.find((day) => day.times.some((t) => t.value === selectedValue));
                    if (match) selectDay(match);
                } else {
                    statusEl.textContent = 'Tap an open day, then choose a time.';
                }
            })();
        })();
    </script>
</body>
</html>
