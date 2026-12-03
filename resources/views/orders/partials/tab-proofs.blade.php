@php
    use App\Support\RelataDate;

    $isClosed = in_array($order->status, [\App\Enums\PrintOrderStatus::Completed, \App\Enums\PrintOrderStatus::Cancelled], true);
    $proofs = $order->proofs->sortByDesc('version')->values();
@endphp

<section class="form-section" id="proofs">
    <header class="form-section__header">
        <h2>Proof for customer</h2>
        <p>Send the customer a numbered proof to approve before production. Each send keeps the previous versions.</p>
    </header>

    @can('update', $order)
        @if (! $isClosed)
        <form method="post" action="{{ route('orders.proofs.store', $order) }}" enctype="multipart/form-data" class="mb-4 space-y-3">
            @csrf
            <div>
                <label class="form-label" for="proof_files">Proof files</label>
                <input id="proof_files" type="file" name="files[]" multiple class="block text-sm" accept=".pdf,.jpg,.jpeg,.png,.webp">
                <p class="form-help">Images or PDF — up to 10 files, 50 MB each.</p>
            </div>
            <div>
                <label class="form-label" for="proof_note">Note to customer <span class="opt">(optional)</span></label>
                <textarea id="proof_note" name="note" rows="2" maxlength="2000" class="crm-input min-h-[4rem] py-2">{{ old('note') }}</textarea>
            </div>
            <div>
                <label class="form-label" for="preview_url">Preview link <span class="opt">(optional)</span></label>
                <input id="preview_url" type="url" name="preview_url" maxlength="2048" class="crm-input" placeholder="https://…" value="{{ old('preview_url') }}">
                <p class="form-help">For websites — the customer sees a “View preview” button on their tracking page.</p>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <button class="btn btn-primary" type="submit">Send to customer</button>
            </div>
            @if ($hasGrowth ?? false)
                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" name="notify_customer" value="1" class="size-4">
                    Email customer a tracking link to approve / request changes (Growth, no artwork attached)
                </label>
                @can('assign', $order)
                    <a class="text-sm text-accent underline" href="{{ route('growth.exports.proofs') }}">Export proof approvals CSV</a>
                @endcan
            @endif
        </form>
        @endif
    @endcan

    @forelse ($proofs as $proof)
        <div class="border-t border-border py-3 text-sm first:border-0">
            <p class="font-medium">
                Proof v{{ $proof->version }}
                · {{ str_replace('_', ' ', ucfirst((string) $proof->status)) }}
                @if ($proof->sent_at) · sent {{ RelataDate::friendly($proof->sent_at) }} @endif
            </p>
            @if ($proof->note)
                <p class="mt-1 text-secondary">{{ $proof->note }}</p>
            @endif
            @if ($proof->preview_url)
                <p class="mt-1"><a class="text-accent underline" href="{{ $proof->preview_url }}" target="_blank" rel="noopener noreferrer">Preview link</a></p>
            @endif

            @if ($proof->files->isNotEmpty())
                <ul class="mt-2 space-y-1">
                    @foreach ($proof->files as $file)
                        <li class="flex flex-wrap items-center gap-2">
                            <span class="break-all">{{ $file->original_name }}</span>
                            <span class="text-xs text-muted">{{ number_format(((int) $file->size_bytes) / 1048576, 2) }} MB</span>
                            @can('downloadFiles', $order)
                                <a class="text-accent underline" href="{{ route('orders.files.download', [$order, $file]) }}">Download</a>
                            @endcan
                        </li>
                    @endforeach
                </ul>
            @elseif (! in_array($proof->path, ['', 'pending', 'preview-only'], true))
                @can('downloadFiles', $order)
                    @if (($canDownloadProofs ?? false) && (! auth()->user()->hasRole(\App\Enums\RoleSlug::Production) || $proof->status === 'approved'))
                        <a class="mt-1 inline-block text-accent underline" href="{{ route('orders.proofs.download', [$order, $proof]) }}">Download proof</a>
                    @endif
                @endcan
            @endif

            @if ($proof->responded_at)
                <p class="mt-2 text-secondary">
                    Customer {{ $proof->status === 'approved' ? 'approved' : 'requested changes to' }} this proof on {{ RelataDate::friendly($proof->responded_at) }}.
                    @if ($proof->customer_comment) “{{ $proof->customer_comment }}” @endif
                </p>
            @endif

            @if ($proof->status === 'pending')
                @can('update', $order)
                <form method="post" action="{{ route('orders.proofs.respond', [$order, $proof]) }}" class="mt-2 flex flex-wrap items-end gap-2">
                    @csrf
                    <input name="comment" class="crm-input" placeholder="Record the customer's response (audited)">
                    <button class="btn btn-primary" type="submit" name="decision" value="approved">Approve on behalf</button>
                    <button class="btn" type="submit" name="decision" value="changes_requested">Request changes</button>
                </form>
                @endcan
            @endif
        </div>
    @empty
        <p class="text-sm text-secondary">No proofs sent yet. Upload the design and send it to the customer for approval.</p>
    @endforelse
</section>
