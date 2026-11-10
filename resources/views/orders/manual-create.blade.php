@extends('layouts.app')

@section('title', 'Walk-in order — '.config('app.name'))

@section('content')
    <h1 class="mb-2 text-2xl font-semibold">New walk-in / WhatsApp order</h1>
    <p class="mb-6 text-sm text-secondary">Capture three fields now. Finish job specs, artwork, price, and payments on the order page.</p>

    @if ($errors->any())
        <div class="mb-4 rounded border border-error bg-surface px-3 py-2 text-sm text-error" role="alert">
            Please fix the highlighted fields.
        </div>
    @endif

    <form method="post" action="{{ route('orders.manual.store') }}" class="form-section max-w-lg space-y-4" id="manual-order-form">
        @csrf
        <x-form-field name="name" label="Customer name" :value="old('name')" required />
        <x-form-field name="phone" label="Phone" :value="old('phone')" required help="Example: 0241234567" />
        <div>
            <label class="form-label" for="what_they_want">What they want <span class="req">*</span></label>
            <textarea id="what_they_want" name="what_they_want" rows="4" required class="crm-input min-h-[6rem] py-2" placeholder="e.g. 200 colour flyers A5, double-sided">{{ old('what_they_want') }}</textarea>
            @error('what_they_want')<p class="form-error">{{ $message }}</p>@enderror
        </div>
        @if ($branches->isNotEmpty())
            <div>
                <label class="form-label" for="branch_id">Branch</label>
                <select id="branch_id" name="branch_id" class="crm-input">
                    @foreach ($branches as $branch)
                        <option value="{{ $branch->id }}" @selected(old('branch_id') == $branch->id)>{{ $branch->name }}</option>
                    @endforeach
                </select>
            </div>
        @endif
        <button class="btn btn-primary" type="submit" id="manual-order-submit">Create order</button>
    </form>
    <script>
        document.getElementById('manual-order-form')?.addEventListener('submit', function () {
            const btn = document.getElementById('manual-order-submit');
            if (btn) { btn.disabled = true; btn.textContent = 'Creating…'; }
        });
    </script>
@endsection
