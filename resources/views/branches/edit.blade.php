@extends('layouts.app')
@section('title', 'Edit branch — '.config('app.name'))
@section('content')
    <h1 class="mb-4 text-2xl font-semibold">Edit branch</h1>
    <form method="post" action="{{ route('branches.update', $branch) }}" class="form-section max-w-lg space-y-4">
        @csrf @method('PUT')
        <x-form-field name="name" label="Name" :value="old('name', $branch->name)" required />
        <x-form-field name="phone" label="Phone" :value="old('phone', $branch->phone)" />
        <x-form-field name="city" label="City" :value="old('city', $branch->city)" />
        <x-form-field name="address_line" label="Address" :value="old('address_line', $branch->address_line)" />
        <input type="hidden" name="is_primary" value="0">
        <label class="flex min-h-11 items-center gap-2 text-sm">
            <input type="checkbox" name="is_primary" value="1" class="size-4 rounded border-border" @checked(old('is_primary', $branch->is_primary))>
            Primary branch
        </label>
        <button class="btn btn-primary" type="submit">Save branch</button>
    </form>
@endsection
