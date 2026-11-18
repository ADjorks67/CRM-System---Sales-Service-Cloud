@extends('layouts.app')
@section('title', 'Price list — '.config('app.name'))
@section('content')
    <h1 class="mb-2 text-2xl font-semibold">Price list</h1>
    <p class="mb-6 text-sm text-secondary">Used for provisional estimates on the public order form. Staff still confirm the final quoted price on each order.</p>

    <form method="post" action="{{ route('price-list.store') }}" class="form-section mb-6 grid max-w-4xl gap-3 sm:grid-cols-2 lg:grid-cols-4">
        @csrf
        <div>
            <label class="form-label" for="job_type">Job type <span class="req">*</span></label>
            <select id="job_type" name="job_type" required class="crm-input">
                @foreach ([
                    'document_printing' => 'Document printing',
                    'photocopy' => 'Photocopying',
                    'business_cards' => 'Business cards',
                    'flyers' => 'Flyers',
                    'banner' => 'Banner or poster',
                    'tshirt' => 'T-shirt printing',
                    'invitations' => 'Invitations',
                    'design' => 'Graphic design',
                    'other' => 'Other',
                ] as $value => $label)
                    <option value="{{ $value }}" @selected(old('job_type') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="form-label" for="label">Label <span class="req">*</span></label>
            <input id="label" name="label" value="{{ old('label') }}" required class="crm-input" placeholder="A4 colour page">
        </div>
        <div>
            <label class="form-label" for="unit_price">Unit price (GH₵) <span class="req">*</span></label>
            <input id="unit_price" name="unit_price" type="number" step="0.01" min="0" value="{{ old('unit_price') }}" required class="crm-input" placeholder="0.00">
        </div>
        <div class="flex items-end">
            <button class="btn btn-primary w-full" type="submit">Add item</button>
        </div>
        @error('job_type')<p class="form-error sm:col-span-2 lg:col-span-4">{{ $message }}</p>@enderror
        @error('label')<p class="form-error sm:col-span-2 lg:col-span-4">{{ $message }}</p>@enderror
        @error('unit_price')<p class="form-error sm:col-span-2 lg:col-span-4">{{ $message }}</p>@enderror
    </form>

    <ul class="rounded border border-border bg-surface divide-y divide-border">
        @forelse ($items as $item)
            <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-sm">
                <span class="min-w-0 flex-1 break-words">{{ $item->label }} ({{ str_replace('_', ' ', $item->job_type) }}) — GH₵ {{ number_format((float) $item->unit_price, 2) }}</span>
                <form method="post" action="{{ route('price-list.destroy', $item) }}">@csrf @method('DELETE')<button class="btn btn-danger min-h-11" type="submit">Remove</button></form>
            </li>
        @empty
            <li class="px-4 py-6 text-secondary">No prices yet. Estimates stay hidden until you add items.</li>
        @endforelse
    </ul>
@endsection
