@php
    $key = $field['key'];
    $type = $field['type'];
    $name = "{$namePrefix}[{$key}]";
    $id = "{$idPrefix}_{$key}";

    $old = old($namePrefix.'.'.$key);
    $value = $old === null ? ($values[$key] ?? null) : $old;

    $oldOther = old($namePrefix.'.'.$key.'_other');
    $otherKey = $key.'_other';
    $otherName = "{$namePrefix}[{$otherKey}]";
    $otherValue = $oldOther === null ? ($values[$otherKey] ?? null) : $oldOther;

    $required = $field['required'];
    $showIf = $field['show_if'] ?? null;
    $options = $field['options'] ?? [];
    $otherValues = collect($options)->pluck('value')->intersect(['other', 'custom'])->all();
    $hasOther = $otherValues !== [];
    $otherShown = $hasOther && in_array($value, $otherValues, true);

    $attrs = $disabled ? 'disabled' : '';
    $reqAttr = ($required && ! $disabled) ? 'required' : '';
    $showIfAttr = $showIf ? ' data-show-if=\''.e(json_encode($showIf)).'\'' : '';
@endphp
<div class="{{ in_array($type, ['textarea', 'multi_select'], true) ? 'sm:col-span-2' : '' }}" data-jf-field="{{ $key }}"{{ $showIfAttr }}>
    <label class="form-label" for="{{ $id }}">
        {{ $field['label'] }}
        @if ($required)<span class="req">*</span>@else<span class="opt">(optional)</span>@endif
    </label>

    @if ($type === 'textarea')
        <textarea id="{{ $id }}" name="{{ $name }}" rows="3" class="crm-input min-h-[5rem] py-2" {{ $reqAttr }} {{ $attrs }}>{{ is_array($value) ? implode(', ', $value) : $value }}</textarea>
    @elseif ($type === 'number')
        <input id="{{ $id }}" type="number" step="any" name="{{ $name }}" value="{{ $value }}" class="crm-input" {{ $reqAttr }} {{ $attrs }}>
    @elseif ($type === 'date')
        <input id="{{ $id }}" type="date" name="{{ $name }}" value="{{ is_string($value) ? \Illuminate\Support\Str::substr($value, 0, 10) : $value }}" class="crm-input" {{ $reqAttr }} {{ $attrs }}>
    @elseif ($type === 'url')
        <input id="{{ $id }}" type="url" name="{{ $name }}" value="{{ $value }}" class="crm-input" placeholder="https://…" {{ $reqAttr }} {{ $attrs }}>
    @elseif ($type === 'yes_no')
        <select id="{{ $id }}" name="{{ $name }}" class="crm-input" {{ $reqAttr }} {{ $attrs }}>
            <option value="">Select…</option>
            <option value="yes" @selected($value === 'yes')>Yes</option>
            <option value="no" @selected($value === 'no')>No</option>
        </select>
    @elseif ($type === 'multi_select')
        <div class="space-y-2 rounded-lg border border-border bg-page px-3 py-2" role="group" aria-label="{{ $field['label'] }}">
            @foreach ($options as $option)
                <label class="flex min-h-9 items-center gap-2 text-sm">
                    <input type="checkbox" name="{{ $name }}[]" value="{{ $option['value'] }}" class="size-4"
                        @checked(in_array($option['value'], (array) $value, true)) {{ $attrs }}>
                    <span>{{ $option['label'] }}</span>
                </label>
            @endforeach
        </div>
        @if ($hasOther)
            <div class="mt-2 {{ $otherShown ? '' : 'hidden' }}" id="{{ $id }}_other_wrap" data-jf-other-wrap data-other-values="{{ implode(',', $otherValues) }}">
                <label class="form-label" for="{{ $id }}_other">Please describe</label>
                <input id="{{ $id }}_other" name="{{ $otherName }}" value="{{ $otherValue }}" class="crm-input" maxlength="200" {{ $attrs }}>
            </div>
        @endif
    @elseif ($type === 'file')
        <input id="{{ $id }}" type="file" name="{{ $filePrefix }}[{{ $key }}]" class="crm-input" {{ $reqAttr }} {{ $attrs }}>
        @if (filled($value))
            <p class="form-help">Current file: {{ $value }}</p>
        @endif
    @elseif ($type === 'select')
        <select id="{{ $id }}" name="{{ $name }}" class="crm-input"
            @if ($hasOther) data-jf-other="{{ $id }}_other_wrap" @endif
            {{ $reqAttr }} {{ $attrs }}>
            <option value="">Select…</option>
            @foreach ($options as $option)
                <option value="{{ $option['value'] }}" @selected((string) $value === $option['value'])>{{ $option['label'] }}</option>
            @endforeach
        </select>
        @if ($hasOther)
            <div class="mt-2 {{ $otherShown ? '' : 'hidden' }}" id="{{ $id }}_other_wrap" data-jf-other-wrap>
                <label class="form-label" for="{{ $id }}_other">Please describe</label>
                <input id="{{ $id }}_other" name="{{ $otherName }}" value="{{ $otherValue }}" class="crm-input" maxlength="200" {{ $attrs }}>
            </div>
        @endif
    @else
        <input id="{{ $id }}" type="text" name="{{ $name }}" value="{{ is_array($value) ? implode(', ', $value) : $value }}" class="crm-input" {{ $reqAttr }} {{ $attrs }}>
    @endif

    @if (! empty($field['help']))
        <p class="form-help">{{ $field['help'] }}</p>
    @endif
</div>
