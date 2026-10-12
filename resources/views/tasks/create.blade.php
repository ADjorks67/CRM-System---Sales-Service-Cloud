@extends('layouts.app')

@section('title', 'New Task — '.config('app.name'))

@section('content')
    <div class="mb-4">
        <x-ui.back :href="route('tasks.index')" label="Back to Tasks" />
        <h1 class="mt-2">New Task</h1>
    </div>

    <form method="post" action="{{ route('tasks.store') }}" class="max-w-4xl space-y-4 crm-card p-6">
        @csrf
        @include('tasks._form')

        <div class="flex flex-wrap gap-2 pt-2">
            <x-button variant="primary" type="submit" name="save_action" value="save">Save</x-button>
            <x-button variant="secondary" type="submit" name="save_action" value="save_new">Save &amp; New</x-button>
            <x-button variant="ghost" href="{{ route('tasks.index') }}">Cancel</x-button>
        </div>
    </form>
@endsection
