@extends('layouts.app')

@section('title', 'Receipt signature · '.config('app.name'))

@section('content')
    <div class="mx-auto max-w-3xl space-y-6">
        <header>
            <h1 class="text-2xl font-semibold">Receipt signature</h1>
            <p class="mt-1 text-sm text-secondary">Your signature is printed on receipts you issue or confirm. It is stored privately and only ever appears on your receipts.</p>
        </header>

        @if (session('success'))<p class="rounded-lg bg-success/10 px-4 py-3 text-sm text-success" role="status">{{ session('success') }}</p>@endif
        @if ($errors->any())<p class="rounded-lg bg-danger/10 px-4 py-3 text-sm text-danger" role="alert">{{ $errors->first() }}</p>@endif

        <section class="rounded-xl border border-border bg-surface p-5">
            <h2 class="font-semibold">Current signature</h2>
            <div class="mt-3 flex min-h-24 items-center justify-center rounded-lg border border-dashed border-border bg-white p-4">
                @if ($signatureDataUri)
                    <img src="{{ $signatureDataUri }}" alt="Your saved signature" class="max-h-24 max-w-full">
                @else
                    <p class="text-sm text-muted">No signature saved yet — receipts will show your printed name only.</p>
                @endif
            </div>
            @if ($signatureDataUri)
                <form method="post" action="{{ route('account.signature.destroy') }}" class="mt-3" onsubmit="return confirm('Remove your signature? Receipts will show your printed name only.')">
                    @csrf @method('delete')
                    <button class="btn btn-secondary" type="submit">Remove signature</button>
                </form>
            @endif
        </section>

        <section class="rounded-xl border border-border bg-surface p-5">
            <h2 class="font-semibold">Add or replace signature</h2>
            <p class="mt-1 text-sm text-secondary">Draw with mouse, touch, stylus or trackpad — or upload a photo of your signature.</p>

            <div class="mt-4 flex gap-2" role="tablist">
                <button type="button" id="tab-draw" class="btn btn-primary" role="tab" aria-selected="true">Draw</button>
                <button type="button" id="tab-upload" class="btn btn-secondary" role="tab" aria-selected="false">Upload image</button>
            </div>

            <form method="post" action="{{ route('account.signature.update') }}" enctype="multipart/form-data" class="mt-4 space-y-4">
                @csrf
                <input type="hidden" name="signature_data" id="signature_data" value="">

                <div id="pane-draw">
                    <div class="rounded-lg border border-border bg-white p-2">
                        <canvas id="sig-canvas" width="640" height="200" class="block h-auto w-full touch-none rounded" style="aspect-ratio:640/200"></canvas>
                    </div>
                    <div class="mt-2 flex gap-2">
                        <button type="button" id="sig-undo" class="btn btn-secondary" disabled>Undo</button>
                        <button type="button" id="sig-clear" class="btn btn-secondary">Clear</button>
                    </div>
                </div>

                <div id="pane-upload" class="hidden">
                    <div>
                        <label class="form-label" for="signature">Signature image</label>
                        <input class="crm-input" id="signature" name="signature" type="file" accept="image/png,image/jpeg,image/webp">
                        <p class="mt-1 text-xs text-muted">PNG, JPG or WebP up to 2 MB. White backgrounds are removed automatically.</p>
                    </div>
                    <div>
                        <label class="form-label" for="threshold">Background removal: <span id="threshold-val">92</span>%</label>
                        <input id="threshold" name="threshold" type="range" min="50" max="100" value="92" class="w-full">
                        <p class="mt-1 text-xs text-muted">Raise this if pale paper stays; lower it if faint ink disappears.</p>
                    </div>
                    <div id="upload-preview" class="mt-2 hidden rounded-lg border border-dashed border-border bg-white p-3">
                        <img id="upload-preview-img" alt="Signature preview" class="max-h-28 max-w-full">
                    </div>
                </div>

                <button class="btn btn-primary" type="submit">Save signature</button>
            </form>
        </section>

        @if ($user->isShopOwner() && $staffSignatures->isNotEmpty())
            <section class="rounded-xl border border-border bg-surface p-5">
                <h2 class="font-semibold">Staff signatures</h2>
                <p class="mt-1 text-sm text-secondary">As shop owner you can remove any staff member's signature.</p>
                <ul class="mt-3 divide-y divide-border">
                    @foreach ($staffSignatures as $staff)
                        <li class="flex items-center justify-between gap-3 py-2">
                            <span class="text-sm">{{ \Illuminate\Support\Str::title(\Illuminate\Support\Str::lower($staff->name)) }}</span>
                            <form method="post" action="{{ route('account.signatures.destroy', $staff) }}" onsubmit="return confirm('Remove this signature?')">
                                @csrf @method('delete')
                                <button class="btn btn-secondary" type="submit">Remove</button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>

    <script>
    (function () {
        const canvas = document.getElementById('sig-canvas');
        const ctx = canvas.getContext('2d');
        const dataInput = document.getElementById('signature_data');
        const fileInput = document.getElementById('signature');
        const undoBtn = document.getElementById('sig-undo');
        const clearBtn = document.getElementById('sig-clear');
        const W = canvas.width, H = canvas.height;
        const PAPER = '#ffffff';
        const INK = '#1d2430';
        let strokes = [];
        let drawing = false;
        let current = null;

        function setup() {
            ctx.fillStyle = PAPER;
            ctx.fillRect(0, 0, W, H);
            ctx.lineWidth = 3;
            ctx.lineCap = 'round';
            ctx.lineJoin = 'round';
            ctx.strokeStyle = INK;
        }
        setup();

        function pos(e) {
            const r = canvas.getBoundingClientRect();
            return {
                x: (e.clientX - r.left) * (W / r.width),
                y: (e.clientY - r.top) * (H / r.height),
            };
        }

        canvas.addEventListener('pointerdown', function (e) {
            e.preventDefault();
            canvas.setPointerCapture(e.pointerId);
            drawing = true;
            current = [pos(e)];
            ctx.beginPath();
            ctx.moveTo(current[0].x, current[0].y);
        });

        canvas.addEventListener('pointermove', function (e) {
            if (!drawing) return;
            const p = pos(e);
            current.push(p);
            ctx.lineTo(p.x, p.y);
            ctx.stroke();
        });

        function endStroke() {
            if (!drawing) return;
            drawing = false;
            strokes.push(current);
            current = null;
            undoBtn.disabled = strokes.length === 0;
            markDirty();
        }
        canvas.addEventListener('pointerup', endStroke);
        canvas.addEventListener('pointercancel', endStroke);
        canvas.addEventListener('pointerleave', endStroke);

        function redraw() {
            setup();
            for (const stroke of strokes) {
                if (stroke.length < 2) {
                    ctx.fillStyle = INK;
                    ctx.beginPath();
                    ctx.arc(stroke[0].x, stroke[0].y, 1.6, 0, Math.PI * 2);
                    ctx.fill();
                    continue;
                }
                ctx.beginPath();
                ctx.moveTo(stroke[0].x, stroke[0].y);
                for (let i = 1; i < stroke.length; i++) ctx.lineTo(stroke[i].x, stroke[i].y);
                ctx.stroke();
            }
            markDirty();
        }

        undoBtn.addEventListener('click', function () {
            strokes.pop();
            redraw();
            undoBtn.disabled = strokes.length === 0;
        });

        clearBtn.addEventListener('click', function () {
            strokes = [];
            redraw();
            undoBtn.disabled = true;
        });

        let dirty = false;
        function markDirty() { dirty = true; }

        // Tabs
        const tabDraw = document.getElementById('tab-draw');
        const tabUpload = document.getElementById('tab-upload');
        const paneDraw = document.getElementById('pane-draw');
        const paneUpload = document.getElementById('pane-upload');
        function showPane(which) {
            const draw = which === 'draw';
            paneDraw.classList.toggle('hidden', !draw);
            paneUpload.classList.toggle('hidden', draw);
            tabDraw.className = draw ? 'btn btn-primary' : 'btn btn-secondary';
            tabUpload.className = draw ? 'btn btn-secondary' : 'btn btn-primary';
            tabDraw.setAttribute('aria-selected', draw);
            tabUpload.setAttribute('aria-selected', !draw);
            // Only one capture channel may submit.
            fileInput.disabled = draw;
            if (draw) fileInput.value = '';
        }
        tabDraw.addEventListener('click', function () { showPane('draw'); });
        tabUpload.addEventListener('click', function () { showPane('upload'); });

        // Upload preview + threshold label
        const preview = document.getElementById('upload-preview');
        const previewImg = document.getElementById('upload-preview-img');
        const threshold = document.getElementById('threshold');
        const thresholdVal = document.getElementById('threshold-val');
        threshold.addEventListener('input', function () { thresholdVal.textContent = threshold.value; });
        fileInput.addEventListener('change', function () {
            const f = fileInput.files && fileInput.files[0];
            if (!f) { preview.classList.add('hidden'); return; }
            previewImg.src = URL.createObjectURL(f);
            preview.classList.remove('hidden');
        });

        // On submit, export the drawing when the draw tab is active.
        document.querySelector('form[action="{{ route('account.signature.update') }}"]').addEventListener('submit', function () {
            const drawActive = !paneDraw.classList.contains('hidden');
            dataInput.value = '';
            if (drawActive) {
                if (!dirty) {
                    // Let server-side validation report the empty signature.
                    return;
                }
                dataInput.value = canvas.toDataURL('image/png');
            }
        });
    })();
    </script>
@endsection
