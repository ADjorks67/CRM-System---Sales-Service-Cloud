@extends('layouts.app')

@section('title', 'Subscription active — '.config('app.name'))

@section('content')
    <div class="form-section max-w-xl">
        <header class="form-section__header">
            <h2>Subscription active</h2>
            <p>Payment verified. Your shop can use Relata features for the {{ $subscription?->plan?->name }} plan.</p>
        </header>
        @if (session('success'))
            <p class="mb-4 text-sm text-accent" role="status">{{ session('success') }}</p>
        @endif
        <dl class="space-y-2 text-sm">
            <div><dt class="text-muted">Plan</dt><dd>{{ $subscription?->plan?->name }}</dd></div>
            <div><dt class="text-muted">Renews / ends</dt><dd>{{ $subscription?->ends_at?->timezone('Africa/Accra')->format('j M Y') ?? '—' }}</dd></div>
        </dl>
        <div class="mt-6 flex flex-wrap gap-2">
            @if (! $company->setup_completed)
                <a class="btn btn-primary" href="{{ route('setup.wizard') }}">Finish shop setup</a>
            @else
                <a class="btn btn-primary" href="{{ route('today') }}">Open Today dashboard</a>
            @endif
            <a class="btn" href="{{ route('billing.index') }}">Billing</a>
        </div>
    </div>
@endsection
