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
    <main class="mx-auto max-w-2xl px-4 py-8">
        <p class="text-sm text-[var(--accent)]">{{ $shop->name }}</p>
        <h1 class="mt-2 text-2xl font-semibold">Place a print order</h1>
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
                        <select id="job_type" name="job_type" required class="crm-input">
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

                    <div>
                        <label class="form-label" for="quantity">Quantity <span class="req">*</span></label>
                        <input id="quantity" type="number" min="1" max="100000" name="quantity" value="{{ old('quantity', 1) }}" required class="crm-input">
                        @error('quantity')<p class="form-error">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label class="form-label" for="fulfillment_preference">Collection or delivery</label>
                        <select id="fulfillment_preference" name="fulfillment_preference" class="crm-input">
                            <option value="collect" @selected(old('fulfillment_preference', 'collect') === 'collect')>I will collect</option>
                            <option value="delivery" @selected(old('fulfillment_preference') === 'delivery')>Delivery (if the shop offers it)</option>
                        </select>
                        @error('fulfillment_preference')<p class="form-error">{{ $message }}</p>@enderror
                    </div>

                    <div data-spec-field="size">
                        <label class="form-label" for="spec_size">Size / dimensions</label>
                        <input id="spec_size" name="specifications[size]" value="{{ old('specifications.size') }}" class="crm-input" placeholder="e.g. A4, A3, 3×2 ft">
                    </div>

                    <div data-spec-field="paper_type">
                        <label class="form-label" for="spec_paper">Paper / material</label>
                        <input id="spec_paper" name="specifications[paper_type]" value="{{ old('specifications.paper_type') }}" class="crm-input" placeholder="e.g. Gloss 150gsm, matte">
                    </div>

                    <div data-spec-field="color">
                        <label class="form-label" for="spec_color">Colour</label>
                        <select id="spec_color" name="specifications[color]" class="crm-input">
                            <option value="">Not sure yet</option>
                            @foreach (['full_colour' => 'Full colour', 'black_white' => 'Black & white', 'spot_colour' => 'Spot colour'] as $value => $label)
                                <option value="{{ $value }}" @selected(old('specifications.color') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div data-spec-field="sides">
                        <label class="form-label" for="spec_sides">Sides</label>
                        <select id="spec_sides" name="specifications[sides]" class="crm-input">
                            <option value="">Not sure yet</option>
                            <option value="single" @selected(old('specifications.sides') === 'single')>Single-sided</option>
                            <option value="double" @selected(old('specifications.sides') === 'double')>Double-sided</option>
                        </select>
                    </div>

                    <div class="sm:col-span-2" data-spec-field="finishing">
                        <label class="form-label" for="spec_finishing">Finishing</label>
                        <input id="spec_finishing" name="specifications[finishing]" value="{{ old('specifications.finishing') }}" class="crm-input" placeholder="e.g. lamination, binding, eyelets">
                    </div>

                    <div class="sm:col-span-2">
                        <label class="form-label" for="instructions">Description & special instructions <span class="opt">(optional)</span></label>
                        <textarea id="instructions" name="instructions" rows="4" class="crm-input min-h-[6rem] py-2" placeholder="Pages to print, colour notes, binding, design changes…">{{ old('instructions') }}</textarea>
                        @error('instructions')<p class="form-error">{{ $message }}</p>@enderror
                    </div>

                    <div class="sm:col-span-2">
                        <label class="form-label" for="requested_deadline_at">Requested deadline</label>
                        @if (($availableSlots ?? collect())->isNotEmpty())
                            <select id="requested_deadline_at" name="requested_deadline_at" class="crm-input">
                                <option value="">No preference</option>
                                @foreach ($availableSlots as $slot)
                                    <option value="{{ $slot->format('Y-m-d\TH:i') }}" @selected(old('requested_deadline_at') === $slot->format('Y-m-d\TH:i'))>
                                        {{ $slot->format('D, j M Y g:i A') }}
                                    </option>
                                @endforeach
                            </select>
                        @else
                            <input id="requested_deadline_at" type="datetime-local" name="requested_deadline_at" value="{{ old('requested_deadline_at') }}" class="crm-input">
                        @endif
                        <p class="form-help">Request only — the shop confirms the promised pickup or delivery time.</p>
                        @error('requested_deadline_at')<p class="form-error">{{ $message }}</p>@enderror
                    </div>
                </div>

                <p id="estimate-banner" class="mt-4 hidden rounded-[var(--radius-sm)] border border-[var(--border)] bg-[var(--navy)] px-3 py-2 text-sm text-[var(--text-secondary)]" aria-live="polite"></p>
            </section>

            <section class="form-section form-section--accent" id="artwork-section">
                <header class="form-section__header">
                    <h2>Artwork &amp; file uploads</h2>
                    <p>Attach PDFs, images, or design files. You can skip this and send files later via WhatsApp if needed.</p>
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
                        <p class="text-sm font-medium text-[var(--text)]">Drag and drop files here</p>
                        <p class="mt-1 text-sm text-[var(--text-muted)]">or <span class="text-[var(--accent)] underline">browse your device</span></p>
                        <p id="file-help" class="mt-3 text-xs text-[var(--text-muted)]">PDF, Word, JPG, PNG, WebP, HEIC, AI, PSD, EPS, CDR, SVG · up to 10 files · 20 MB each</p>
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
            const maxBytes = 20 * 1024 * 1024;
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
                        alert(file.name + ' is larger than 20 MB.');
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

            function updateSpecs() {
                const visible = new Set(specVisibility[jobType.value] || []);
                document.querySelectorAll('[data-spec-field]').forEach((el) => {
                    const key = el.getAttribute('data-spec-field');
                    el.classList.toggle('hidden', visible.size > 0 && !visible.has(key));
                });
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
            updateSpecs();

            form.addEventListener('submit', () => {
                submit.disabled = true;
                submit.querySelector('[data-label]').classList.add('hidden');
                submit.querySelector('[data-loading]').classList.remove('hidden');
            });
        })();
    </script>
</body>
</html>
