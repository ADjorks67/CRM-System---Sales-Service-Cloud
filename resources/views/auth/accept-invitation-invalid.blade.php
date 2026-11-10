@extends('layouts.guest')

@section('title', 'Invitation unavailable — '.config('app.name'))

@section('content')
    <h1 class="mb-4">Invitation unavailable</h1>
    <p class="mb-6 text-sm text-muted">
        @if ($invitation->isAccepted())
            This invitation has already been accepted.
        @elseif ($invitation->isRevoked())
            This invitation was revoked by the shop.
        @else
            This invitation has expired. Ask your shop admin to send a new one.
        @endif
    </p>
    <a href="{{ route('login') }}" class="text-sm text-accent underline">Sign in</a>
@endsection
