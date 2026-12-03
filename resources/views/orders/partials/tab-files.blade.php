<section class="form-section space-y-6">
    <header class="form-section__header">
        <h2>Files</h2>
        <p>Customer uploads appear first. Shop files marked as shared are available on the tracking page.</p>
    </header>

    <div>
        <h3 class="mb-2 text-sm font-semibold text-primary">Customer files</h3>
        @forelse ($customerFiles as $file)
            <div class="border-t border-border py-3 text-sm first:border-0">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="min-w-0 flex-1">
                        <span class="break-all">{{ $file->original_name }}</span>
                        <span class="text-xs text-muted"> · {{ number_format(((int) $file->size_bytes) / 1048576, 2) }} MB</span>
                        @if ($file->kind === 'voice_note')
                            <span class="ml-1 rounded-full bg-page px-2 py-0.5 text-xs text-secondary">Voice note</span>
                        @endif
                    </div>
                    @if ($file->kind === 'voice_note')
                        <div class="flex w-full flex-col gap-2">
                            <audio controls preload="none" class="w-full max-w-md" src="{{ route('orders.files.download', [$order, $file]) }}?stream=1"></audio>
                            <form method="post" action="{{ route('orders.files.voice-note-summary', [$order, $file]) }}" class="space-y-2">
                                @csrf
                                <label class="form-label" for="voice_note_summary_{{ $file->id }}">Summary of voice note</label>
                                <textarea id="voice_note_summary_{{ $file->id }}" name="voice_note_summary" rows="2" maxlength="2000" class="crm-input min-h-[3rem] py-2" placeholder="What did the customer say?">{{ old('voice_note_summary', $order->voice_note_summary) }}</textarea>
                                <div class="flex items-center gap-3">
                                    <button class="btn btn-secondary min-h-9 px-3 py-1 text-xs" type="submit">Save summary</button>
                                    <a class="text-xs text-accent underline" href="{{ route('orders.files.download', [$order, $file]) }}">Download recording</a>
                                </div>
                            </form>
                        </div>
                    @else
                        <a class="btn btn-secondary shrink-0" href="{{ route('orders.files.download', [$order, $file]) }}">Download</a>
                        <span class="text-xs text-secondary">{{ $file->visibility === 'shared_with_customer' ? 'Shared · '.str_replace('_', ' ', ucfirst($file->customer_label ?: 'file')) : 'Internal' }}</span>
                        @can('update', $order)
                            <form method="post" action="{{ route('orders.files.visibility', [$order, $file]) }}" class="flex flex-wrap items-center gap-2">
                                @csrf @method('PUT')
                                <label class="sr-only" for="file_label_{{ $file->id }}">Customer file label</label>
                                <select id="file_label_{{ $file->id }}" name="customer_label" class="crm-input min-h-9 py-1 text-xs" aria-label="Customer file label">
                                    @foreach (['finished_work' => 'Finished work', 'other' => 'Other'] as $labelValue => $labelText)
                                        <option value="{{ $labelValue }}" @selected($file->customer_label === $labelValue)>{{ $labelText }}</option>
                                    @endforeach
                                </select>
                                <input type="hidden" name="share_with_customer" value="0">
                                <label class="flex items-center gap-1 text-xs"><input type="checkbox" name="share_with_customer" value="1" @checked($file->visibility === 'shared_with_customer')> Share</label>
                                <button class="btn btn-secondary min-h-9 px-2 py-1 text-xs" type="submit">Save visibility</button>
                            </form>
                        @endcan
                    @endif
                </div>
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
                <input id="staff_files" type="file" name="files[]" multiple required class="block w-full text-sm" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png,.webp,.heic,.ai,.psd,.eps,.cdr,.svg,.mp3,.wav,.m4a,.aac,.ogg,.webm,audio/*">
                <p class="form-help">PDF, Word, images, design files, or an audio voice note. Up to 10 files, 50 MB each (voice notes max 15 MB).</p>
            </div>
            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="form-label" for="staff_file_label">Customer-facing label</label>
                    <select id="staff_file_label" name="customer_label" class="crm-input" required>
                        <option value="finished_work">Finished work</option>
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
            <button class="btn btn-secondary mb-2" type="button" data-copy-text="{{ route('public.orders.track', ['shop' => $shopSlug, 'token' => $order->tracking_token]) }}">Copy tracking link</button>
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
