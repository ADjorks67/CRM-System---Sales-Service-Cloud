@php
    $fileUrl = route('public.orders.files.view', [
        'shop' => $shop->slug,
        'token' => $order->tracking_token,
        'file' => $file->id,
    ]);
    $label = match ($file->customer_label) {
        'finished_work' => 'Finished work',
        'proof' => 'Proof',
        'receipt' => 'Receipt',
        default => 'Other',
    };
@endphp

<li class="rounded-lg border border-[var(--border)] p-3 text-sm">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <p class="break-all font-medium">{{ $file->original_name }}</p>
            @if ($file->visibility === 'shared_with_customer')
                <p class="mt-1 text-xs text-[var(--text-muted)]">{{ $label }}</p>
            @endif
        </div>
        <div class="flex shrink-0 gap-3">
            <a class="underline" href="{{ $fileUrl }}" target="_blank" rel="noopener">Preview</a>
            <a class="underline" href="{{ $fileUrl }}?download=1">Download</a>
        </div>
    </div>

    @if ($file->mime_type === 'application/pdf')
        <iframe class="mt-3 h-64 w-full rounded border border-[var(--border)]" src="{{ $fileUrl }}" title="Preview of {{ $file->original_name }}" loading="lazy"></iframe>
    @elseif (in_array($file->mime_type, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true))
        <img class="mt-3 max-h-80 max-w-full rounded object-contain" src="{{ $fileUrl }}" alt="Preview of {{ $file->original_name }}" loading="lazy">
    @endif
</li>
