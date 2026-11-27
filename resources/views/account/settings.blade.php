@extends('layouts.app')

@section('title', 'My settings · '.config('app.name'))

@section('content')
    <div class="mx-auto max-w-3xl space-y-6">
        <header>
            <h1 class="text-2xl font-semibold">My settings</h1>
            <p class="mt-1 text-sm text-secondary">Update your personal profile and account security.</p>
        </header>

        @if (session('success'))<p class="rounded-lg bg-success/10 px-4 py-3 text-sm text-success" role="status">{{ session('success') }}</p>@endif

        <section class="rounded-xl border border-border bg-surface p-5">
            <h2 class="font-semibold">Personal information</h2>
            <form method="post" action="{{ route('account.settings.profile.update') }}" class="mt-4 space-y-4">
                @csrf @method('put')
                <div><label class="form-label" for="name">Name</label><input class="crm-input" id="name" name="name" value="{{ old('name', $user->name) }}" required maxlength="120">@error('name')<p class="form-error">{{ $message }}</p>@enderror</div>
                <div><label class="form-label" for="email">Email</label><input class="crm-input opacity-75" id="email" value="{{ $user->email }}" readonly><p class="mt-1 text-xs text-muted">Contact the shop owner if your email address needs to change.</p></div>
                <button class="btn btn-primary" type="submit">Save name</button>
            </form>
        </section>

        <section class="rounded-xl border border-border bg-surface p-5">
            <h2 class="font-semibold">Password</h2>
            <p class="mt-1 text-sm text-secondary">Choose a new password you have not used recently.</p>
            <form method="post" action="{{ route('account.settings.password.update') }}" class="mt-4 space-y-4">
                @csrf @method('put')
                <div><label class="form-label" for="current_password">Current password</label><input class="crm-input" id="current_password" name="current_password" type="password" autocomplete="current-password" required>@error('current_password')<p class="form-error">{{ $message }}</p>@enderror</div>
                <div><label class="form-label" for="password">New password</label><input class="crm-input" id="password" name="password" type="password" autocomplete="new-password" required>@error('password')<p class="form-error">{{ $message }}</p>@enderror</div>
                <div><label class="form-label" for="password_confirmation">Confirm new password</label><input class="crm-input" id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required></div>
                <button class="btn btn-primary" type="submit">Change password</button>
            </form>
        </section>

        <section class="rounded-xl border border-border bg-surface p-5">
            <h2 class="font-semibold">Account security</h2>
            <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2">
                <div><dt class="text-muted">Multi-factor authentication</dt><dd class="mt-1">{{ $user->mfa_enabled ? 'Enabled' : 'Disabled' }}</dd></div>
                <div><dt class="text-muted">Email verification</dt><dd class="mt-1">{{ $user->hasVerifiedEmail() ? 'Verified' : 'Not verified' }}</dd></div>
                <div><dt class="text-muted">Account created</dt><dd class="mt-1">{{ $user->created_at?->timezone('Africa/Accra')->format('j M Y') }}</dd></div>
                <div><dt class="text-muted">Password last changed</dt><dd class="mt-1">{{ $passwordChangedAt ? \Illuminate\Support\Carbon::parse($passwordChangedAt)->timezone('Africa/Accra')->format('j M Y') : 'No change recorded' }}</dd></div>
            </dl>
            <a class="btn mt-4" href="{{ route('mfa.edit') }}">Manage MFA and backup codes</a>
        </section>

        <section class="rounded-xl border border-border bg-surface p-5">
            <h2 class="font-semibold">Sign out</h2>
            <form method="post" action="{{ route('logout') }}" class="mt-3">@csrf<button class="btn" type="submit">Log out</button></form>
        </section>
    </div>
@endsection
