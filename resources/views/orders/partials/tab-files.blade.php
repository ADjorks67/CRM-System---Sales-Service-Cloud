<section class="form-section space-y-6">
    <header class="form-section__header">
        <h2>Files</h2>
        <p>Customer uploads appear first. Shop files marked as shared are available on the tracking page.</p>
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
                <span class="text-xs text-secondary">{{ $file->visibility === 'shared_with_customer' ? 'Shared · '.str_replace('_', ' ', ucfirst($file->customer_label ?: 'file')) : 'Internal' }}</span>
                @can('update', $order)
                    <form method="post" action="{{ route('orders.files.visibility', [$order, $file]) }}" class="flex flex-wrap items-center gap-2">
                        @csrf @method('PUT')
                        <label class="sr-only" for="file_label_{{ $file->id }}">Customer file label</label>
                        <select id="file_label_{{ $file->id }}" name="customer_label" class="crm-input min-h-9 py-1 text-xs" aria-label="Customer file label">
                            @foreach (['finished_work' => 'Finished work', 'proof' => 'Proof', 'receipt' => 'Receipt', 'other' => 'Other'] as $labelValue => $labelText)
                                <option value="{{ $labelValue }}" @selected($file->customer_label === $labelValue)>{{ $labelText }}</option>
                            @endforeach
                        </select>
                        <input type="hidden" name="share_with_customer" value="0">
                        <label class="flex items-center gap-1 text-xs"><input type="checkbox" name="share_with_customer" value="1" @checked($file->visibility === 'shared_with_customer')> Share</label>
                        <button class="btn btn-secondary min-h-9 px-2 py-1 text-xs" type="submit">Save visibility</button>
                    </form>
                @endcan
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
            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="form-label" for="staff_file_label">Customer-facing label</label>
                    <select id="staff_file_label" name="customer_label" class="crm-input" required>
                        <option value="finished_work">Finished work</option>
                        <option value="proof">Proof</option>
                        <option value="receipt">Receipt</option>
                        <option value="other">Other</option>
                    </select>
                </div>
                <div class="sm:pt-7"><input type="hidden" name="share_with_customer" value="0"><label class="flex items-center gap-2 text-sm"><input type="checkbox" name="share_with_customer" value="1"> Share with customer on tracking page</label></div>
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
