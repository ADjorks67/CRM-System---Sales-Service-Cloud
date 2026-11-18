<section class="form-section">
    <header class="form-section__header">
        <h2>Proofs</h2>
        <p>A proof is a preview of the finished design that you send the customer to approve before printing.</p>
    </header>

    @can('update', $order)
    <form method="post" action="{{ route('orders.proofs.store', $order) }}" enctype="multipart/form-data" class="mb-4 space-y-3">
        @csrf
        <div>
            <label class="form-label" for="proof">Proof file</label>
            <input id="proof" type="file" name="proof" required class="block text-sm" accept=".pdf,.jpg,.jpeg,.png,.webp">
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
        <button class="btn btn-primary" type="submit">Upload proof</button>
    </form>
    @endcan

    @forelse ($order->proofs as $proof)
        <div class="border-t border-border py-3 text-sm first:border-0">
            <p>Version {{ $proof->version }} · {{ $proof->original_name }} · {{ str_replace('_', ' ', ucfirst((string) $proof->status)) }}</p>
            @if (($canDownloadProofs ?? false) && (! auth()->user()->hasRole(\App\Enums\RoleSlug::Production) || $proof->status === 'approved'))
                <a class="mt-1 inline-block text-accent underline" href="{{ route('orders.proofs.download', [$order, $proof]) }}">Download proof</a>
            @endif
            @if ($proof->status === 'pending')
                @can('update', $order)
                <form method="post" action="{{ route('orders.proofs.respond', [$order, $proof]) }}" class="mt-2 flex flex-wrap items-end gap-2">
                    @csrf
                    <input name="comment" class="crm-input" placeholder="Optional note (audited)">
                    <button class="btn btn-primary" type="submit" name="decision" value="approved">Approve on behalf</button>
                    <button class="btn" type="submit" name="decision" value="changes_requested">Request changes</button>
                </form>
                @endcan
            @elseif ($proof->customer_comment)
                <p class="mt-1 text-secondary">{{ $proof->customer_comment }}</p>
            @endif
        </div>
    @empty
        <p class="text-sm text-secondary">A proof is a preview of the finished design that you send the customer to approve before printing.</p>
    @endforelse
</section>
