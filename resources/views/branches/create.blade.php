@extends('layouts.app')
@section('title', 'Add branch — '.config('app.name'))
@section('content')
    <h1 class="mb-4 text-2xl font-semibold">Add branch</h1>
    <form method="post" action="{{ route('branches.store') }}" class="form-section max-w-lg space-y-4">
        @csrf
        <x-form-field name="name" label="Name" required />
        <x-form-field name="phone" label="Phone" />
        <x-form-field name="city" label="City" />
        <x-form-field name="address_line" label="Address" />
        <button class="btn btn-primary" type="submit">Save branch</button>
    </form>
@endsection
