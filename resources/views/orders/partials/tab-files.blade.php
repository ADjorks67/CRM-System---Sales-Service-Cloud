<section class="form-section space-y-6">
    <header class="form-section__header">
        <h2>Files</h2>
        <p>Customer uploads appear first. Shop artwork is stored separately.</p>
    </header>

    <div>
        <h3 class="mb-2 text-sm font-semibold text-primary">Customer files</h3>
        @forelse ($customerFiles as $file)
            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-border py-3 text-sm first:border-0">
                <div class="min-w-0 flex-1">
                    <span class="break-all">{{ $file->original_name }}</span>
                    <span class="text-xs text-muted"> · {{ number_format(((int) $file->size_bytes) / 1048576, 2) }} MB</span>
                </div>
                <a class="btn btn-secondary shrink-0" href="{{ route('orders.files.download', [$order, $file]) }}">Download</a>
            </div>
        @empty
            <p class="text-sm text-secondary">The customer did not upload any files</p>
        @endforelse
    </div>

    <div>
        <h3 class="mb-2 text-sm font-semibold text-primary">Shop artwork</h3>
        <p class="mb-2 text-xs text-muted">Files your team uploaded for this job.</p>
        @forelse ($shopFiles as $file)
            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-border py-3 text-sm first:border-0">
                <div class="min-w-0 flex-1">
                    <span class="break-all">{{ $file->original_name }}</span>
                    <span class="text-xs text-muted"> · {{ number_format(((int) $file->size_bytes) / 1048576, 2) }} MB</span>
                </div>
                <a class="btn btn-secondary shrink-0" href="{{ route('orders.files.download', [$order, $file]) }}">Download</a>
            </div>
        @empty
            <p class="text-sm text-secondary">No shop artwork uploaded yet.</p>
        @endforelse

        @can('update', $order)
        <form method="post" action="{{ route('orders.files.store', $order) }}" enctype="multipart/form-data" class="mt-4 space-y-3">
            @csrf
            <div>
                <label class="form-label" for="staff_files">Upload shop artwork</label>
                <input id="staff_files" type="file" name="files[]" multiple required class="block w-full text-sm" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png,.webp,.heic,.ai,.psd,.eps,.cdr,.svg">
                <p class="form-help">PDF, Word, images, and design files. Up to 10 files, 100 MB each.</p>
            </div>
            <button class="btn btn-primary" type="submit">Upload files</button>
        </form>
        @endcan
    </div>

    <div class="border-t border-border pt-4">
        <h3 class="mb-2 text-sm font-semibold text-primary">Tracking link</h3>
        @if ($shopSlug && $order->tracking_token)
            <p class="mb-2 break-all text-xs text-muted">{{ route('public.orders.track', ['shop' => $shopSlug, 'token' => $order->tracking_token]) }}</p>
        @else
            <p class="mb-2 text-sm text-secondary">Tracking link revoked.</p>
        @endif
        @can('update', $order)
        <div class="flex flex-wrap gap-2">
            <form method="post" action="{{ route('orders.tracking.regenerate', $order) }}">
                @csrf
                <button class="btn btn-secondary" type="submit">Regenerate tracking link</button>
            </form>
            <form method="post" action="{{ route('orders.tracking.revoke', $order) }}">
                @csrf
                <button class="btn" type="submit">Revoke tracking link</button>
            </form>
        </div>
        @endcan
    </div>
</section>
