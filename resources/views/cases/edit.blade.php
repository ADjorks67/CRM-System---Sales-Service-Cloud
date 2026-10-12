@extends('layouts.app')

@section('title', 'Edit Case — '.config('app.name'))

@section('content')
    <div class="mb-4">
        <x-ui.back :href="route('cases.show', $crmCase)" label="Back to {{ $crmCase->displayName() }}" />
        <h1 class="mt-2">Edit Case</h1>
    </div>

    <form method="post" action="{{ route('cases.update', $crmCase) }}" class="max-w-4xl space-y-4 crm-card p-6">
        @csrf
        @method('PUT')
        @include('cases._form', ['crmCase' => $crmCase])

        <div class="flex flex-wrap gap-2 pt-2">
            <x-button variant="primary" type="submit" name="save_action" value="save">Save</x-button>
            <x-button variant="secondary" type="submit" name="save_action" value="save_new">Save &amp; New</x-button>
            <x-button variant="ghost" href="{{ route('cases.show', $crmCase) }}">Cancel</x-button>
        </div>
    </form>
@endsection
