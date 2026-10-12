@extends('layouts.app')

@section('title', 'Dashboards — '.config('app.name'))

@section('content')
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3 border-b border-border pb-4">
        <div>
            <h1 class="font-headline">Dashboards</h1>
            <p class="text-sm text-muted">FR-DASH-001 — folders and dashboard cards.</p>
        </div>
        @can('create', App\Models\Dashboard::class)
            <x-button variant="primary" href="{{ route('dashboards.create') }}">New Dashboard</x-button>
        @endcan
    </div>

    <div class="grid gap-4">
        @forelse ($groups as $folder => $dashboards)
            <section class="crm-card p-4 sm:p-5">
                <h2 class="mb-3 text-base font-semibold text-primary">{{ ucfirst($folder) }}</h2>
                <ul class="divide-y divide-border text-sm">
                    @foreach ($dashboards as $dashboard)
                        <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                            <div>
                                <a href="{{ route('dashboards.show', $dashboard) }}" class="font-medium">{{ $dashboard->name }}</a>
                                <p class="text-muted">{{ $dashboard->owner?->name ?? '—' }}</p>
                            </div>
                            <div class="flex flex-wrap gap-3">
                                <a href="{{ route('dashboards.show', $dashboard) }}" class="text-secondary no-underline">View</a>
                                @can('update', $dashboard)
                                    <a href="{{ route('dashboards.edit', $dashboard) }}" class="text-secondary no-underline">Edit</a>
                                @endcan
                                @can('clone', $dashboard)
                                    <form method="post" action="{{ route('dashboards.clone', $dashboard) }}" class="inline">@csrf<button type="submit" class="text-secondary underline">Clone</button></form>
                                @endcan
                                @can('delete', $dashboard)
                                    <form method="post" action="{{ route('dashboards.destroy', $dashboard) }}" class="inline" onsubmit="return confirm('Delete this dashboard?');">@csrf @method('DELETE')<button type="submit" class="text-error underline">Delete</button></form>
                                @endcan
                            </div>
                        </li>
                    @endforeach
                </ul>
            </section>
        @empty
            <p class="text-sm text-muted">No dashboards yet.</p>
        @endforelse
    </div>
@endsection
