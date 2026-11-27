@php
    /**
     * Renders a job type's field definitions as form inputs.
     *
     * @var list<array<string, mixed>> $fields
     * @var array<string, mixed> $values
     * @var string $namePrefix input name prefix, e.g. "specifications"
     * @var string $filePrefix file input name prefix, e.g. "spec_files"
     * @var string $idPrefix unique id prefix for this instance
     * @var bool $disabled render read-only
     */
    $namePrefix = $namePrefix ?? 'specifications';
    $filePrefix = $filePrefix ?? 'spec_files';
    $idPrefix = $idPrefix ?? 'jf';
    $disabled = $disabled ?? false;
    $values = $values ?? [];

    $requiredFields = array_values(array_filter($fields, fn ($f) => $f['required']));
    $optionalFields = array_values(array_filter($fields, fn ($f) => ! $f['required']));
@endphp

@foreach ($requiredFields as $field)
    @include('components.job-fields.field', [
        'field' => $field,
        'namePrefix' => $namePrefix,
        'filePrefix' => $filePrefix,
        'idPrefix' => $idPrefix,
        'disabled' => $disabled,
        'values' => $values,
    ])
@endforeach

@if ($optionalFields !== [])
    <div class="sm:col-span-2">
        <details class="rounded-lg border border-border bg-page px-3 py-2" data-jf-more>
            <summary class="cursor-pointer text-sm font-medium text-[var(--accent)]">More details (optional)</summary>
            <div class="mt-3 grid gap-4 sm:grid-cols-2">
                @foreach ($optionalFields as $field)
                    @include('components.job-fields.field', [
                        'field' => $field,
                        'namePrefix' => $namePrefix,
                        'filePrefix' => $filePrefix,
                        'idPrefix' => $idPrefix,
                        'disabled' => $disabled,
                        'values' => $values,
                    ])
                @endforeach
            </div>
        </details>
    </div>
@endif
