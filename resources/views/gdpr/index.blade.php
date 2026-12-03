@extends('layouts.app')

@section('title', 'Privacy and my data · '.config('app.name'))

@section('content')
    <div class="mb-4">
        <nav class="text-sm text-muted" aria-label="Breadcrumb">
            <ol class="flex flex-wrap gap-1">
                <li><a href="{{ route('welcome') }}" class="text-secondary no-underline hover:underline">Home</a></li>
                <li aria-hidden="true">/</li>
                <li><a href="{{ route('users.index') }}" class="text-secondary no-underline hover:underline">Users</a></li>
                <li aria-hidden="true">/</li>
                <li class="text-text">Privacy and my data</li>
            </ol>
        </nav>
        <h1 class="mt-2">Privacy and my data</h1>
        <p class="text-sm text-muted">Export or anonymise personal data for privacy requests. Hard deletes are avoided when related order history must remain.</p>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        <section class="rounded border border-border bg-card p-4" aria-labelledby="gdpr-export-heading">
            <h2 id="gdpr-export-heading" class="text-lg font-semibold">Export personal data</h2>
            <p class="mt-1 text-sm text-muted">Download a JSON file for the selected Customer or User.</p>
            <form method="post" action="{{ route('gdpr.export') }}" class="mt-4 space-y-3">
                @csrf
                <div>
                    <label for="export_subject_type" class="block text-sm font-medium">Subject type</label>
                    <select id="export_subject_type" name="subject_type" required class="mt-1 w-full rounded border border-border px-3 py-2 text-sm">
                        <option value="customer" @selected(old('subject_type') === 'customer')>Customer</option>
                        <option value="user" @selected(old('subject_type') === 'user')>User</option>
                    </select>
                </div>
                <div>
                    <label for="export_subject_id" class="block text-sm font-medium">Subject ID</label>
                    <input id="export_subject_id" type="number" name="subject_id" min="1" required value="{{ old('subject_id') }}" class="mt-1 w-full rounded border border-border px-3 py-2 text-sm">
                </div>
                <x-button variant="primary" type="submit">
                    Download JSON
                </x-button>
            </form>
        </section>

        @can('manageGdprAnonymize')
        <section class="rounded border border-border bg-card p-4" aria-labelledby="gdpr-erase-heading">
            <h2 id="gdpr-erase-heading" class="text-lg font-semibold">Anonymize personal data</h2>
            <p class="mt-1 text-sm text-muted">Redacts PII in place. This cannot be undone. You cannot anonymize your own user account.</p>
            <form method="post" action="{{ route('gdpr.anonymize') }}" class="mt-4 space-y-3">
                @csrf
                <div>
                    <label for="erase_subject_type" class="block text-sm font-medium">Subject type</label>
                    <select id="erase_subject_type" name="subject_type" required class="mt-1 w-full rounded border border-border px-3 py-2 text-sm">
                        <option value="customer">Customer</option>
                        <option value="user">User</option>
                    </select>
                </div>
                <div>
                    <label for="erase_subject_id" class="block text-sm font-medium">Subject ID</label>
                    <input id="erase_subject_id" type="number" name="subject_id" min="1" required class="mt-1 w-full rounded border border-border px-3 py-2 text-sm">
                </div>
                <div>
                    <label for="erase_confirmation" class="block text-sm font-medium">Type <span class="font-mono">ANONYMIZE</span> to confirm</label>
                    <input id="erase_confirmation" type="text" name="confirmation" required autocomplete="off" class="mt-1 w-full rounded border border-border px-3 py-2 text-sm" placeholder="ANONYMIZE">
                    @error('confirmation')<p class="mt-1 text-sm text-error">{{ $message }}</p>@enderror
                </div>
                <x-button variant="danger" type="submit">
                    Anonymize subject
                </x-button>
            </form>
        </section>
        @endcan
    </div>
@endsection
