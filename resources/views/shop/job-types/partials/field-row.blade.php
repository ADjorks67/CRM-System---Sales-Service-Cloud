@php
    $i = $index;
    $row = $row ?? [];
@endphp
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
            <input type="text" name="fields[{{ $i }}][label]" value="{{ $row['label'] ?? '' }}" maxlength="120" required class="crm-input" placeholder="e.g. Pages">
        </div>
        <div class="sm:col-span-3">
            <label class="form-label">Type</label>
            <select name="fields[{{ $i }}][type]" class="crm-input">
                @foreach ($fieldTypes as $t)
                    <option value="{{ $t }}" @selected(($row['type'] ?? 'text') === $t)>{{ str_replace('_', ' ', ucfirst($t)) }}</option>
                @endforeach
            </select>
        </div>
        <div class="sm:col-span-3">
            <label class="form-label">Options <span class="opt">(select / multi only)</span></label>
            <textarea name="fields[{{ $i }}][options]" rows="2" class="crm-input min-h-[2.5rem] py-1 text-xs" placeholder="One per line: value|Label">{{ $row['options'] ?? '' }}</textarea>
        </div>
        <div class="sm:col-span-2">
            <label class="form-label">Help text</label>
            <input type="text" name="fields[{{ $i }}][help]" value="{{ $row['help'] ?? '' }}" maxlength="500" class="crm-input">
        </div>
        <div class="sm:col-span-3">
            <label class="form-label">Show only if field key</label>
            <input type="text" name="fields[{{ $i }}][show_if_field]" value="{{ $row['show_if_field'] ?? '' }}" maxlength="60" class="crm-input" placeholder="e.g. job_type">
        </div>
        <div class="sm:col-span-3">
            <label class="form-label">… equals value</label>
            <input type="text" name="fields[{{ $i }}][show_if_equals]" value="{{ $row['show_if_equals'] ?? '' }}" maxlength="120" class="crm-input">
        </div>
        <div class="sm:col-span-3">
            <label class="form-label">… or one of (comma list)</label>
            <input type="text" name="fields[{{ $i }}][show_if_in]" value="{{ $row['show_if_in'] ?? '' }}" maxlength="500" class="crm-input">
        </div>
        <div class="sm:col-span-3 flex items-end gap-3 pb-1">
            <label class="flex min-h-9 items-center gap-2 text-sm">
                <input type="checkbox" name="fields[{{ $i }}][required]" value="1" class="size-4" @checked(! empty($row['required']))>
                Required
            </label>
            <input type="hidden" name="fields[{{ $i }}][key]" value="{{ $row['key'] ?? '' }}">
        </div>
    </div>
</div>
