@extends('layouts.app')

@section('title', 'Edit '.$opportunity->displayName().' — '.config('app.name'))

@section('content')
    <div class="mb-4">
        <x-ui.back :href="route('opportunities.show', $opportunity)" label="Back to {{ $opportunity->displayName() }}" />
        <h1 class="mt-2">Edit Opportunity</h1>
    </div>

    <form method="post" action="{{ route('opportunities.update', $opportunity) }}" class="max-w-4xl space-y-4 crm-card p-6">
        @csrf
        @method('PUT')
        @include('opportunities._form', ['opportunity' => $opportunity])

        <div class="flex flex-wrap gap-2 pt-2">
            <x-button variant="primary" type="submit" name="save_action" value="save">Save</x-button>
            <x-button variant="secondary" type="submit" name="save_action" value="save_new">Save &amp; New</x-button>
            <x-button variant="ghost" href="{{ route('opportunities.show', $opportunity) }}">Cancel</x-button>
        </div>
    </form>
@endsection
