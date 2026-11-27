@extends('layouts.app')
@section('title', ($jobType ? 'Edit' : 'New').' job type — '.config('app.name'))
@section('content')
    @php
        $isEdit = $jobType !== null;
        $oldFields = old('fields', []);
        // Normalise stored fields into the flat row shape the builder edits.
        $rows = [];
        if ($isEdit) {
            foreach ($fields as $i => $f) {
                $rows[] = [
                    'key' => $f['key'],
                    'label' => $f['label'],
                    'type' => $f['type'],
                    'options' => collect($f['options'] ?? [])->map(fn ($o) => $o['value'].'|'.$o['label'])->implode("\n"),
                    'required' => $f['required'] ? '1' : '',
                    'help' => $f['help'] ?? '',
                    'show_if_field' => $f['show_if']['field'] ?? '',
                    'show_if_equals' => $f['show_if']['equals'] ?? '',
                    'show_if_in' => isset($f['show_if']['in']) ? implode(',', $f['show_if']['in']) : '',
                ];
            }
        } else {
            $rows = $oldFields;
        }
        if ($oldFields !== []) {
            $rows = collect($oldFields)->map(fn ($f) => [
                'key' => $f['key'] ?? '',
                'label' => $f['label'] ?? '',
                'type' => $f['type'] ?? 'text',
                'options' => $f['options'] ?? '',
                'required' => $f['required'] ?? '',
                'help' => $f['help'] ?? '',
                'show_if_field' => $f['show_if_field'] ?? '',
                'show_if_equals' => $f['show_if_equals'] ?? '',
                'show_if_in' => $f['show_if_in'] ?? '',
            ])->all();
        }
    @endphp

    <h1 class="mb-2 text-2xl font-semibold">{{ $isEdit ? 'Edit '.$jobType->name : 'New job type' }}</h1>
    <p class="mb-6 text-sm text-secondary">
        Job types decide which questions the public order form asks.
        @if ($isEdit && $jobType->is_system) Built-in type — it can be renamed, reordered, re-fielded or deactivated, but not deleted. @endif
        @if ($isEdit && ! $jobType->is_system && $jobType->hasOrders()) This type has orders, so it cannot be deleted — deactivate it instead. @endif
    </p>

    <form method="post" action="{{ $isEdit ? route('shop.job-types.update', $jobType) : route('shop.job-types.store') }}" class="max-w-4xl space-y-6">
        @csrf
        @if ($isEdit) @method('PUT') @endif

        <section class="form-section space-y-4">
            <h2 class="text-sm font-semibold uppercase tracking-wide text-muted">Details</h2>
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="form-label" for="name">Name <span class="req">*</span></label>
                    <input id="name" name="name" value="{{ old('name', $jobType?->name) }}" required maxlength="120" class="crm-input" placeholder="e.g. Menu cards">
                    @error('name')<p class="form-error">{{ $message }}</p>@enderror
                    @if ($isEdit)
                        <p class="form-help">Key: <code>{{ $jobType->key }}</code> — fixed, because orders reference it.</p>
                    @endif
                </div>
                <div>
                    <label class="form-label" for="sort_order">Sort order</label>
                    <input id="sort_order" name="sort_order" type="number" min="0" max="9999" value="{{ old('sort_order', $jobType?->sort_order ?? 100) }}" class="crm-input">
                    <p class="form-help">Lower numbers appear first on the order form.</p>
                </div>
                <div>
                    <label class="form-label" for="delivery_label">Delivery label</label>
                    <input id="delivery_label" name="delivery_label" value="{{ old('delivery_label', $jobType?->delivery_label) }}" maxlength="60" class="crm-input" placeholder="e.g. Launch date">
                    <p class="form-help">Replaces “pickup” wording for this type. Leave blank for pickup.</p>
                </div>
            </div>

            <div class="grid gap-3 sm:grid-cols-2">
                <label class="flex min-h-11 items-center gap-2 text-sm">
                    <input type="checkbox" name="is_active" value="1" class="size-4" @checked(old('is_active', $jobType?->is_active ?? true))>
                    Show on the public order form
                </label>
                <label class="flex min-h-11 items-center gap-2 text-sm">
                    <input type="checkbox" name="uses_pickup" value="1" class="size-4" @checked(old('uses_pickup', $jobType?->uses_pickup ?? true))>
                    Uses pickup / collection
                </label>
                <label class="flex min-h-11 items-center gap-2 text-sm">
                    <input type="checkbox" name="uses_quantity" value="1" class="size-4" @checked(old('uses_quantity', $jobType?->uses_quantity ?? true))>
                    Has a quantity field
                </label>
                <label class="flex min-h-11 items-center gap-2 text-sm">
                    <input type="checkbox" name="needs_design_review" value="1" class="size-4" @checked(old('needs_design_review', $jobType?->needs_design_review ?? true))>
                    Needs design review
                </label>
            </div>

            <div>
                <p class="form-label">Status labels <span class="opt">(optional)</span></p>
                <p class="form-help">Display-only renames for this job type, e.g. “In Production” → “Building”. Stored statuses never change.</p>
                <div class="mt-2 grid gap-3 sm:grid-cols-2">
                    @foreach ($statusOptions as $statusValue => $statusLabel)
                        <div>
                            <label class="form-label" for="status_{{ $statusValue }}">{{ $statusLabel }}</label>
                            <input id="status_{{ $statusValue }}" name="status_labels[{{ $statusValue }}]" value="{{ old('status_labels.'.$statusValue, $jobType?->status_labels[$statusValue] ?? '') }}" maxlength="60" class="crm-input" placeholder="{{ $statusLabel }}">
                        </div>
                    @endforeach
                </div>
                @error('status_labels')<p class="form-error">{{ $message }}</p>@enderror
            </div>
        </section>

        <section class="form-section">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="text-sm font-semibold uppercase tracking-wide text-muted">Fields</h2>
                    <p class="mt-1 text-sm text-secondary">Ordered list of questions asked for this job type. Required fields come first on the form; the rest sit under “More details”.</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <select id="jf-library" class="crm-input w-auto text-sm">
                        <option value="">Add from library…</option>
                        @foreach ($library as $libField)
                            <option value="{{ $libField['key'] }}" data-field='@json($libField)'>{{ $libField['label'] }} ({{ $libField['type'] }})</option>
                        @endforeach
                    </select>
                    <button type="button" class="btn btn-secondary" id="jf-add-library">Add</button>
                    <button type="button" class="btn btn-secondary" id="jf-add-blank">Add custom field</button>
                </div>
            </div>

            <div id="jf-rows" class="space-y-3">
                @foreach ($rows as $i => $row)
                    @include('shop.job-types.partials.field-row', ['index' => $i, 'row' => $row, 'fieldTypes' => $fieldTypes])
                @endforeach
            </div>
            <p id="jf-empty" class="text-sm text-secondary {{ $rows === [] ? '' : 'hidden' }}">No fields yet — add some or pick from the library.</p>
            @error('fields')<p class="form-error">{{ $message }}</p>@enderror
        </section>

        <div class="flex flex-wrap gap-2">
            <button class="btn btn-primary" type="submit">{{ $isEdit ? 'Save job type' : 'Create job type' }}</button>
            <a class="btn btn-secondary" href="{{ route('shop.job-types.index') }}">Cancel</a>
        </div>

        @if ($canDelete)
            <div class="border-t border-border pt-4">
                <form method="post" action="{{ route('shop.job-types.destroy', $jobType) }}" onsubmit="return confirm('Delete this job type? This cannot be undone.');">
                    @csrf @method('DELETE')
                    <button class="btn btn-danger" type="submit">Delete job type</button>
                </form>
            </div>
        @endif
    </form>
@endsection

@push('scripts')
<script>
(() => {
    const rowsWrap = document.getElementById('jf-rows');
    const emptyNote = document.getElementById('jf-empty');
    const librarySelect = document.getElementById('jf-library');
    const fieldTypes = @json($fieldTypes);
    let counter = rowsWrap.querySelectorAll('[data-jf-row]').length;

    const rowTemplate = document.getElementById('jf-row-template').content;

    function syncEmpty() {
        emptyNote.classList.toggle('hidden', rowsWrap.querySelectorAll('[data-jf-row]').length > 0);
    }

    function renumber() {
        rowsWrap.querySelectorAll('[data-jf-row]').forEach((row, i) => {
            row.querySelectorAll('[name]').forEach((input) => {
                input.name = input.name.replace(/fields\[\d+\]/, 'fields[' + i + ']');
            });
        });
        counter = rowsWrap.querySelectorAll('[data-jf-row]').length;
    }

    function addRow(data) {
        const frag = rowTemplate.cloneNode(true);
        const row = frag.querySelector('[data-jf-row]');
        row.querySelectorAll('[name]').forEach((input) => {
            input.name = input.name.replace(/fields\[IDX\]/g, 'fields[' + counter + ']');
        });
        if (data) {
            const set = (name, value) => {
                const el = row.querySelector('[name="fields[' + counter + '][' + name + ']"]');
                if (el) el.value = value ?? '';
            };
            set('key', data.key ?? '');
            set('label', data.label ?? '');
            const typeEl = row.querySelector('select[name$="[type]"]');
            if (typeEl && data.type) typeEl.value = data.type;
            set('options', Array.isArray(data.options)
                ? data.options.map((o) => (o.value ?? o) + '|' + (o.label ?? o)).join('\n')
                : (data.options ?? ''));
            set('help', data.help ?? '');
            set('show_if_field', data.show_if?.field ?? '');
            set('show_if_equals', data.show_if?.equals ?? '');
            set('show_if_in', Array.isArray(data.show_if?.in) ? data.show_if.in.join(',') : '');
            const req = row.querySelector('input[name$="[required]"]');
            if (req) req.checked = !!data.required;
        }
        rowsWrap.appendChild(frag);
        counter++;
        syncEmpty();
    }

    document.getElementById('jf-add-blank').addEventListener('click', () => addRow(null));
    document.getElementById('jf-add-library').addEventListener('click', () => {
        const opt = librarySelect.selectedOptions[0];
        if (!opt || !opt.value) return;
        try { addRow(JSON.parse(opt.dataset.field || '{}')); } catch (e) { addRow(null); }
        librarySelect.value = '';
    });

    rowsWrap.addEventListener('click', (event) => {
        const btn = event.target.closest('[data-jf-remove]');
        if (btn) {
            btn.closest('[data-jf-row]').remove();
            renumber();
            syncEmpty();
            return;
        }
        const move = event.target.closest('[data-jf-move]');
        if (move) {
            const row = move.closest('[data-jf-row]');
            const dir = move.dataset.jfMove;
            if (dir === 'up' && row.previousElementSibling) rowsWrap.insertBefore(row, row.previousElementSibling);
            if (dir === 'down' && row.nextElementSibling) rowsWrap.insertBefore(row.nextElementSibling, row);
            renumber();
        }
    });

    syncEmpty();
})();
</script>

<template id="jf-row-template">
    <div class="rounded-lg border border-border bg-page p-3" data-jf-row>
        <div class="mb-2 flex items-center justify-between gap-2">
            <span class="text-xs font-semibold uppercase tracking-wide text-muted">Field</span>
            <span class="flex gap-1">
                <button type="button" class="btn btn-secondary min-h-9 px-2 text-xs" data-jf-move="up" aria-label="Move up">↑</button>
                <button type="button" class="btn btn-secondary min-h-9 px-2 text-xs" data-jf-move="down" aria-label="Move down">↓</button>
                <button type="button" class="btn btn-danger min-h-9 px-2 text-xs" data-jf-remove>Remove</button>
            </span>
        </div>
        <div class="grid gap-3 sm:grid-cols-12">
            <div class="sm:col-span-4">
                <label class="form-label">Label <span class="req">*</span></label>
                <input type="text" name="fields[IDX][label]" maxlength="120" required class="crm-input" placeholder="e.g. Pages">
            </div>
            <div class="sm:col-span-3">
                <label class="form-label">Type</label>
                <select name="fields[IDX][type]" class="crm-input">
                    @foreach ($fieldTypes as $t)
                        <option value="{{ $t }}">{{ str_replace('_', ' ', ucfirst($t)) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="sm:col-span-3">
                <label class="form-label">Options <span class="opt">(select / multi only)</span></label>
                <textarea name="fields[IDX][options]" rows="2" class="crm-input min-h-[2.5rem] py-1 text-xs" placeholder="One per line: value|Label"></textarea>
            </div>
            <div class="sm:col-span-2">
                <label class="form-label">Help text</label>
                <input type="text" name="fields[IDX][help]" maxlength="500" class="crm-input">
            </div>
            <div class="sm:col-span-3">
                <label class="form-label">Show only if field key</label>
                <input type="text" name="fields[IDX][show_if_field]" maxlength="60" class="crm-input" placeholder="e.g. job_type">
            </div>
            <div class="sm:col-span-3">
                <label class="form-label">… equals value</label>
                <input type="text" name="fields[IDX][show_if_equals]" maxlength="120" class="crm-input">
            </div>
            <div class="sm:col-span-3">
                <label class="form-label">… or one of (comma list)</label>
                <input type="text" name="fields[IDX][show_if_in]" maxlength="500" class="crm-input">
            </div>
            <div class="sm:col-span-3 flex items-end gap-3 pb-1">
                <label class="flex min-h-9 items-center gap-2 text-sm">
                    <input type="checkbox" name="fields[IDX][required]" value="1" class="size-4">
                    Required
                </label>
                <input type="hidden" name="fields[IDX][key]" value="">
            </div>
        </div>
    </div>
</template>
@endpush
