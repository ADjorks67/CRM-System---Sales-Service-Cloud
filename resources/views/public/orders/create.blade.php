<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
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

            @php
                $selectedJobType = old('job_type', $jobTypes->first()?->key);
                $selectedJobTypeModel = $jobTypes->firstWhere('key', $selectedJobType);
            @endphp

            <section class="form-section">
                <header class="form-section__header">
                    <h2>What do you need?</h2>
                    <p>Choose the job type — we only ask the relevant questions.</p>
                </header>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label class="form-label" for="job_type">Job type <span class="req">*</span></label>
                        <select id="job_type" name="job_type" required class="crm-input">
                            @foreach ($jobTypes as $jt)
                                <option value="{{ $jt->key }}" @selected($selectedJobType === $jt->key)>{{ $jt->name }}</option>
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
                                    :values="old('specifications', [])"
                                    :idPrefix="'pub_'.$jt->key"
                                    :disabled="! $isActiveType"
                                />
                            </div>
                        </div>
                    @endforeach

                    <div class="{{ $selectedJobTypeModel?->uses_quantity ? '' : 'hidden' }}" data-qty-block>
                        <label class="form-label" for="quantity">Quantity <span class="req">*</span></label>
                        <input id="quantity" type="number" min="1" max="100000" name="quantity" value="{{ old('quantity', 1) }}" class="crm-input" {{ $selectedJobTypeModel?->uses_quantity ? 'required' : 'disabled' }}>
                        @error('quantity')<p class="form-error">{{ $message }}</p>@enderror
                    </div>

                    <div class="{{ $selectedJobTypeModel?->uses_pickup ? '' : 'hidden' }}" data-pickup-block>
                        <label class="form-label" for="fulfillment_preference">Collection or delivery</label>
                        <select id="fulfillment_preference" name="fulfillment_preference" class="crm-input" data-other-trigger="delivery_address_wrap" data-other-value="delivery" {{ $selectedJobTypeModel?->uses_pickup ? '' : 'disabled' }}>
                            <option value="collect" @selected(old('fulfillment_preference', 'collect') === 'collect')>I will collect</option>
                            <option value="delivery" @selected(old('fulfillment_preference') === 'delivery')>Delivery (if the shop offers it)</option>
                        </select>
                        @error('fulfillment_preference')<p class="form-error">{{ $message }}</p>@enderror
                    </div>

                    <div class="sm:col-span-2 {{ $selectedJobTypeModel?->uses_pickup && old('fulfillment_preference') === 'delivery' ? '' : 'hidden' }}" id="delivery_address_wrap" data-other-wrap data-pickup-block>
                        <label class="form-label" for="delivery_address">Delivery address <span class="req">*</span></label>
                        <textarea id="delivery_address" name="delivery_address" rows="3" class="crm-input min-h-[5rem] py-2" placeholder="Street, landmark, area, city" maxlength="500" {{ $selectedJobTypeModel?->uses_pickup ? '' : 'disabled' }}>{{ old('delivery_address') }}</textarea>
                        <p class="form-help">The shop will confirm whether they can deliver here and any delivery fee.</p>
                        @error('delivery_address')<p class="form-error">{{ $message }}</p>@enderror
                    </div>

                    <div class="sm:col-span-2">
                        <label class="form-label" for="instructions">Description & special instructions <span class="opt">(optional)</span></label>
                        <textarea id="instructions" name="instructions" rows="4" class="crm-input min-h-[6rem] py-2" placeholder="Pages to print, colour notes, binding, design changes…">{{ old('instructions') }}</textarea>
                        @error('instructions')<p class="form-error">{{ $message }}</p>@enderror
                    </div>

                    <div class="sm:col-span-2" data-voice-note>
                        <span class="form-label">Voice note <span class="opt">(optional)</span></span>
                        <input type="file" id="voice_note" name="voice_note" class="sr-only" accept=".webm,.m4a,.mp3,.wav,.ogg,.aac,audio/*">
                        <div class="flex flex-wrap items-center gap-2">
                            <button type="button" class="btn btn-secondary min-h-11" data-vn-record>Record a voice note</button>
                            <button type="button" class="btn btn-secondary min-h-11" data-vn-upload>Upload an audio file</button>
                            <span data-vn-status class="text-sm text-[var(--text-secondary)]" role="status"></span>
                        </div>
                        <div data-vn-player class="mt-3 hidden items-center gap-3">
                            <audio controls preload="none" data-vn-audio class="w-full max-w-md"></audio>
                            <span data-vn-name class="text-sm text-[var(--text-secondary)]"></span>
                            <button type="button" class="text-sm text-[var(--accent)] underline" data-vn-rerecord>Re-record</button>
                            <button type="button" class="text-sm text-[var(--danger)] underline" data-vn-delete>Delete</button>
                        </div>
                        <p class="form-help">Up to 3 minutes and 15 MB. The shop can listen and add a summary for you.</p>
                        @error('voice_note')<p class="form-error">{{ $message }}</p>@enderror
                        @error('voice_note.*')<p class="form-error">{{ $message }}</p>@enderror
                    </div>

                    <div class="sm:col-span-2" data-slot-picker data-pickup-block>
                        <div class="{{ $selectedJobTypeModel?->uses_pickup ? '' : 'hidden' }}" data-pickup-inner>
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
                        <p id="file-help" class="mt-3 text-xs text-[var(--text-muted)]">PDF, Word (.doc/.docx), JPG, PNG, WebP, HEIC, AI, PSD, EPS, CDR, SVG · up to 10 files · 50 MB each</p>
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
                <p class="mt-2 text-xs text-[var(--text-muted)]">
                    {{ $shop->name }} is the business collecting your personal data for this order — see its <a class="text-[var(--accent)] underline" href="{{ route('legal.privacy') }}" target="_blank" rel="noopener">Privacy Policy</a>.
                </p>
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
            const maxBytes = 50 * 1024 * 1024;
            const allowed = new Set(['pdf','doc','docx','ppt','pptx','xls','xlsx','jpg','jpeg','png','webp','heic','heif','cdr','psd','ai','eps','svg']);
            let selected = [];

            const priceList = (() => {
                try { return JSON.parse(form.dataset.priceList || '[]'); } catch (e) { return []; }
            })();

            const OTHER_VALUES = ['other', 'custom'];
            const quantityWrap = document.querySelector('[data-qty-block]');
            const pickupBlocks = document.querySelectorAll('[data-pickup-block], [data-pickup-inner]');
            const fulfillment = document.getElementById('fulfillment_preference');
            const deliveryAddress = document.getElementById('delivery_address');
            const requestedDeadline = document.getElementById('requested_deadline_at');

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
                        alert(file.name + ' is larger than 50 MB. Please compress it or share a link instead.');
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
                    field.disabled = !show;
                    field.required = show && (wrapId === 'delivery_address_wrap');
                });
            }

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
                // "Other / custom" companion inputs for select and multi-select fields.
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

            function syncJobPanels() {
                const panel = activePanel();
                const usesQuantity = panel ? panel.dataset.usesQuantity === '1' : false;
                const usesPickup = panel ? panel.dataset.usesPickup === '1' : false;

                document.querySelectorAll('[data-job-panel]').forEach((el) => {
                    const active = el === panel;
                    el.classList.toggle('hidden', !active);
                    el.querySelectorAll('input, select, textarea').forEach((field) => { field.disabled = !active; });
                });

                if (quantityWrap) {
                    quantityWrap.classList.toggle('hidden', !usesQuantity);
                    quantity.disabled = !usesQuantity;
                    quantity.required = usesQuantity;
                }

                pickupBlocks.forEach((el) => {
                    const isDeliveryWrap = el.id === 'delivery_address_wrap';
                    const show = usesPickup && (! isDeliveryWrap || fulfillment.value === 'delivery');
                    el.classList.toggle('hidden', !show);
                    el.querySelectorAll('input, select, textarea').forEach((field) => {
                        field.disabled = !usesPickup || (isDeliveryWrap && fulfillment.value !== 'delivery');
                    });
                });

                if (panel) {
                    syncShowIf(panel);
                    syncJobFieldExtras(panel);
                }

                if (fulfillment && usesPickup) syncOtherField(fulfillment);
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

            jobType.addEventListener('change', syncJobPanels);
            quantity.addEventListener('input', updateEstimate);
            form.addEventListener('change', (event) => {
                const target = event.target;
                if (target === jobType) return;
                if (target.hasAttribute && target.hasAttribute('data-other-trigger')) {
                    syncOtherField(target);
                }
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
            syncJobPanels();

            form.addEventListener('submit', () => {
                submit.disabled = true;
                submit.querySelector('[data-label]').classList.add('hidden');
                submit.querySelector('[data-loading]').classList.remove('hidden');
            });

            (function initVoiceNote() {
                const root = document.querySelector('[data-voice-note]');
                if (!root) return;
                const input = document.getElementById('voice_note');
                const recordBtn = root.querySelector('[data-vn-record]');
                const uploadBtn = root.querySelector('[data-vn-upload]');
                const statusEl = root.querySelector('[data-vn-status]');
                const player = root.querySelector('[data-vn-player]');
                const audioEl = root.querySelector('[data-vn-audio]');
                const nameEl = root.querySelector('[data-vn-name]');
                const rerecordBtn = root.querySelector('[data-vn-rerecord]');
                const deleteBtn = root.querySelector('[data-vn-delete]');

                const MAX_SECONDS = 180;
                const MAX_BYTES = 15 * 1024 * 1024;
                const AUDIO_EXTENSIONS = ['webm', 'm4a', 'mp3', 'wav', 'ogg', 'aac'];
                let recorder = null;
                let micStream = null;
                let chunks = [];
                let timer = null;
                let seconds = 0;
                let objectUrl = null;
                let discarding = false;

                function setStatus(message, isError) {
                    statusEl.textContent = message || '';
                    statusEl.classList.toggle('text-[var(--danger)]', !!isError);
                }

                function formatTime(total) {
                    return Math.floor(total / 60) + ':' + String(total % 60).padStart(2, '0');
                }

                function stopTimer() {
                    if (timer) { clearInterval(timer); timer = null; }
                }

                function stopMic() {
                    if (micStream) {
                        micStream.getTracks().forEach((track) => track.stop());
                        micStream = null;
                    }
                }

                function revokeAudio() {
                    if (objectUrl) { URL.revokeObjectURL(objectUrl); objectUrl = null; }
                    audioEl.removeAttribute('src');
                    audioEl.load();
                }

                function clearSelection() {
                    input.value = '';
                    revokeAudio();
                    player.classList.add('hidden');
                    player.classList.remove('flex');
                    nameEl.textContent = '';
                    recordBtn.textContent = 'Record a voice note';
                    setStatus('');
                }

                function showFile(file) {
                    const ext = (file.name.split('.').pop() || '').toLowerCase();
                    if (!AUDIO_EXTENSIONS.includes(ext)) {
                        setStatus('That file is not a supported audio format. Use WebM, M4A, MP3, WAV, OGG, or AAC.', true);
                        return;
                    }
                    if (file.size > MAX_BYTES) {
                        setStatus('Audio files must be 15 MB or smaller. Please choose a shorter recording.', true);
                        return;
                    }
                    const dt = new DataTransfer();
                    dt.items.add(file);
                    input.files = dt.files;
                    revokeAudio();
                    objectUrl = URL.createObjectURL(file);
                    audioEl.src = objectUrl;
                    nameEl.textContent = file.name + ' · ' + formatBytes(file.size);
                    player.classList.remove('hidden');
                    player.classList.add('flex');
                    setStatus('Voice note ready. Listen back, then press Submit order.');
                }

                function pickRecordingOptions() {
                    const candidates = [
                        ['audio/webm;codecs=opus', 'webm'],
                        ['audio/webm', 'webm'],
                        ['audio/mp4', 'm4a'],
                        ['audio/aac', 'aac'],
                    ];
                    if (window.MediaRecorder && MediaRecorder.isTypeSupported) {
                        for (const [mime, ext] of candidates) {
                            if (MediaRecorder.isTypeSupported(mime)) return { mime: mime, ext: ext };
                        }
                    }
                    return { mime: '', ext: 'webm' };
                }

                function finishRecording(ext) {
                    stopTimer();
                    stopMic();
                    recordBtn.textContent = 'Record a voice note';
                    const type = recorder && recorder.mimeType ? recorder.mimeType : 'audio/webm';
                    const blob = new Blob(chunks, { type: type });
                    chunks = [];
                    if (discarding) {
                        discarding = false;
                        clearSelection();
                        return;
                    }
                    if (!blob.size) {
                        setStatus('Recording failed — nothing was captured. Please try again or upload an audio file.', true);
                        return;
                    }
                    const file = new File([blob], 'voice-note-' + Date.now() + '.' + ext, { type: type });
                    showFile(file);
                }

                recordBtn.addEventListener('click', async () => {
                    if (recorder && recorder.state === 'recording') {
                        recorder.stop();
                        return;
                    }
                    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia || !window.MediaRecorder) {
                        setStatus('Recording is not supported on this browser. You can still upload an audio file instead.', true);
                        return;
                    }
                    clearSelection();
                    setStatus('Requesting microphone…');
                    try {
                        micStream = await navigator.mediaDevices.getUserMedia({ audio: true });
                    } catch (error) {
                        setStatus('Microphone access was blocked. You can still upload an audio file instead.', true);
                        return;
                    }
                    const options = pickRecordingOptions();
                    try {
                        recorder = options.mime
                            ? new MediaRecorder(micStream, { mimeType: options.mime })
                            : new MediaRecorder(micStream);
                    } catch (error) {
                        stopMic();
                        setStatus('Recording failed on this device. Please upload an audio file instead.', true);
                        return;
                    }
                    chunks = [];
                    recorder.ondataavailable = (event) => {
                        if (event.data && event.data.size) chunks.push(event.data);
                    };
                    recorder.onstop = () => finishRecording(options.ext);
                    recorder.onerror = () => {
                        stopTimer();
                        stopMic();
                        recordBtn.textContent = 'Record a voice note';
                        setStatus('Recording failed. Please try again or upload an audio file.', true);
                    };
                    recorder.start();
                    seconds = 0;
                    setStatus('Recording… 0:00 (max 3:00)');
                    recordBtn.textContent = 'Stop recording';
                    timer = setInterval(() => {
                        seconds += 1;
                        if (seconds >= MAX_SECONDS) {
                            setStatus('Maximum 3 minutes reached — saving your note…');
                            recorder.stop();
                            return;
                        }
                        setStatus('Recording… ' + formatTime(seconds) + ' / 3:00');
                    }, 1000);
                });

                uploadBtn.addEventListener('click', () => input.click());
                input.addEventListener('change', () => {
                    const file = input.files && input.files[0];
                    if (file) showFile(file);
                });

                rerecordBtn.addEventListener('click', () => {
                    if (recorder && recorder.state === 'recording') {
                        discarding = true;
                        recorder.stop();
                        stopTimer();
                        stopMic();
                        recordBtn.textContent = 'Record a voice note';
                        clearSelection();
                        return;
                    }
                    clearSelection();
                    recordBtn.click();
                });

                deleteBtn.addEventListener('click', () => {
                    if (recorder && recorder.state === 'recording') {
                        discarding = true;
                        recorder.stop();
                        stopTimer();
                        stopMic();
                    }
                    clearSelection();
                });

                form.addEventListener('submit', (event) => {
                    if (recorder && recorder.state === 'recording') {
                        event.preventDefault();
                        event.stopImmediatePropagation();
                        setStatus('Your voice note is still recording — press Stop recording, listen back, then submit.', true);
                    }
                }, true);
            })();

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
    @include('partials.legal-footer')
</body>
</html>
