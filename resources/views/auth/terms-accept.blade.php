@extends('layouts.guest')

@section('title', 'Accept Terms — '.config('app.name'))

@section('content')
    <h1 class="text-2xl font-semibold">Terms and Privacy Policy updated</h1>
    <p class="mt-2 text-sm text-muted">
        Relata's Terms and Privacy Policy have changed (version {{ $termsVersion }}, last updated {{ $termsUpdatedOn }}).
        Please review and accept to continue.
    </p>

    <div class="mt-4 flex flex-wrap gap-4 text-sm">
        <a href="{{ route('legal.terms') }}" class="text-accent underline" target="_blank" rel="noopener">Read the Terms</a>
        <a href="{{ route('legal.privacy') }}" class="text-accent underline" target="_blank" rel="noopener">Read the Privacy Policy</a>
    </div>

    <form method="post" action="{{ route('terms.accept.store') }}" class="mt-6">
        @csrf
        <label class="mb-5 flex items-start gap-2 text-sm text-text">
            <input type="checkbox" name="accept" value="1" class="mt-1" required>
            <span>I agree to the <a href="{{ route('legal.terms') }}" class="text-accent underline" target="_blank" rel="noopener">Terms</a> and <a href="{{ route('legal.privacy') }}" class="text-accent underline" target="_blank" rel="noopener">Privacy Policy</a>.</span>
        </label>
        @error('accept')
            <p class="mb-5 text-sm text-error">{{ $message }}</p>
        @enderror

        <x-button variant="primary" type="submit" class="w-full">Accept and continue</x-button>
    </form>
@endsection
