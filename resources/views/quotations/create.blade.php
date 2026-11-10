@extends('layouts.app')
@section('title', 'New quotation · '.config('app.name'))
@section('content')
    <h1 class="mb-6 text-2xl font-semibold">New quotation</h1>
    <form method="post" action="{{ route('quotations.store') }}" class="form-section max-w-xl space-y-4">
        @csrf
        <div>
            <label class="form-label" for="print_order_id">Link to order (optional)</label>
            <select id="print_order_id" name="print_order_id" class="crm-input">
                <option value="">None</option>
                @foreach ($orders as $order)
                    <option value="{{ $order->id }}">{{ $order->reference }} · {{ $order->customer?->name }}</option>
                @endforeach
            </select>
        </div>
        <x-form-field name="total" label="Total (GH₵)" type="number" :value="old('total')" required />
        <button class="btn btn-primary" type="submit">Create draft</button>
    </form>
@endsection
