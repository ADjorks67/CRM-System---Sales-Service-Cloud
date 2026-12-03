@extends('layouts.app')

@section('title', 'Team — '.config('app.name'))

@section('content')
    <div class="mb-6">
        <p class="text-xs uppercase tracking-wide text-muted">People</p>
        <h1 class="text-2xl font-semibold">Team</h1>
        <p class="mt-2 text-sm text-secondary">
            Staff seats used: {{ $staffUsed }} / {{ $staffLimit }}
            @if (! $hasGrowth)
                · Starter invites Shop Assistants only
            @endif
        </p>
    </div>

    <section class="form-section mb-6">
        <header class="form-section__header">
            <h2>Invite staff</h2>
            <p>They receive an email to set their own password. Relata shops prefer invites over temporary passwords.</p>
        </header>

        <form method="post" action="{{ route('team.invitations.store') }}" class="grid max-w-3xl gap-4 md:grid-cols-2">
            @csrf
            <x-form-field name="name" label="Name" :value="old('name')" required />
            <x-form-field name="email" label="Email" type="email" :value="old('email')" required />
            <x-form-field
                name="role_id"
                label="Role"
                :value="old('role_id')"
                :options="$roles->mapWithKeys(fn ($role) => [$role->id => $role->name])->all()"
                required
            />
            <x-form-field
                name="branch_id"
                label="Preferred branch (optional)"
                :value="old('branch_id')"
                :options="$branches->mapWithKeys(fn ($b) => [$b->id => $b->name])->prepend('—', '')->all()"
            />
            <div class="md:col-span-2">
                <x-button variant="primary" type="submit">Send invitation</x-button>
            </div>
        </form>
    </section>

    <section class="form-section mb-6">
        <header class="form-section__header">
            <h2>Pending invitations</h2>
        </header>
        @if ($pending->isEmpty())
            <p class="text-sm text-secondary">No open invitations.</p>
        @else
            <div class="overflow-x-auto">
                <table class="crm-table-cards w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-border text-muted">
                            <th class="py-2 pr-3">Name</th>
                            <th class="py-2 pr-3">Email</th>
                            <th class="py-2 pr-3">Role</th>
                            <th class="py-2 pr-3">Expires</th>
                            <th class="py-2">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($pending as $invite)
                            <tr class="border-b border-border">
                                <td class="py-2 pr-3" data-label="Name">{{ $invite->name }}</td>
                                <td class="py-2 pr-3" data-label="Email">{{ $invite->email }}</td>
                                <td class="py-2 pr-3" data-label="Role">{{ $invite->role?->name }}</td>
                                <td class="py-2 pr-3" data-label="Expires">{{ $invite->expires_at?->timezone('Africa/Accra')->format('j M Y') }}</td>
                                <td class="py-2" data-label="Actions">
                                    <div class="flex flex-wrap gap-2">
                                        <form method="post" action="{{ route('team.invitations.resend', $invite) }}">
                                            @csrf
                                            <button type="submit" class="btn btn-secondary min-h-11">Resend</button>
                                        </form>
                                        <form method="post" action="{{ route('team.invitations.destroy', $invite) }}" onsubmit="return confirm('Revoke this invitation?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-danger min-h-11">Revoke</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    @if ($billingSummary)
        <section class="form-section mb-6">
            <header class="form-section__header">
                <h2>Per-branch staff charges</h2>
                <p>Allowances are calculated independently per live branch. Unused seats never offset another branch.</p>
            </header>
            <p class="mb-3 text-sm">
                Estimated monthly: base GH₵{{ number_format($billingSummary['base_monthly_ghs'], 2) }}
                + branches GH₵{{ number_format($billingSummary['extra_branches_monthly_ghs'], 2) }}
                + staff GH₵{{ number_format($billingSummary['extra_staff_monthly_ghs'], 2) }}
                = <strong>GH₵{{ number_format($billingSummary['subscription_monthly_ghs'], 2) }}</strong>
            </p>
            <div class="overflow-x-auto">
                <table class="crm-table-cards w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-border text-muted">
                            <th class="py-2 pr-3">Branch</th>
                            <th class="py-2 pr-3">Role</th>
                            <th class="py-2 pr-3">Included</th>
                            <th class="py-2 pr-3">Active</th>
                            <th class="py-2 pr-3">Chargeable</th>
                            <th class="py-2">Monthly</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($billingSummary['rows'] as $row)
                            <tr class="border-b border-border">
                                <td class="py-2 pr-3" data-label="Branch">{{ $row['branch_name'] }}</td>
                                <td class="py-2 pr-3" data-label="Role">{{ $row['role_slug'] }}</td>
                                <td class="py-2 pr-3" data-label="Included">{{ $row['included'] }}</td>
                                <td class="py-2 pr-3" data-label="Active">{{ $row['active'] }}</td>
                                <td class="py-2 pr-3" data-label="Chargeable">{{ $row['chargeable'] }}</td>
                                <td class="py-2" data-label="Monthly">GH₵{{ number_format($row['monthly_ghs'], 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    @if ($inactiveAssignments->isNotEmpty())
        <section class="form-section mb-6">
            <header class="form-section__header">
                <h2>Awaiting add-on payment</h2>
                <p>These assignments stay inactive until Paystack verifies the extra seat charge.</p>
            </header>
            <ul class="divide-y divide-border text-sm">
                @foreach ($inactiveAssignments as $assignment)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-3">
                        <div>
                            <p class="font-medium">{{ $assignment->user?->name }}</p>
                            <p class="text-muted">{{ $assignment->role?->name }} · {{ $assignment->branch?->name }}</p>
                        </div>
                        @if (auth()->user()?->isShopOwner())
                            <form method="post" action="{{ route('team.assignments.pay', $assignment) }}">
                                @csrf
                                <x-button type="submit" variant="primary">Pay to activate</x-button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <section class="form-section mb-6">
        <header class="form-section__header">
            <h2>Active members</h2>
        </header>
        <ul class="divide-y divide-border text-sm">
            @foreach ($members as $member)
                <li class="flex flex-wrap items-center justify-between gap-2 py-3">
                    <div>
                        <p class="font-medium">{{ $member->name }}</p>
                        <p class="text-muted">{{ $member->email }} · {{ $member->role?->name }}</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-3">
                        @if (in_array($member->role?->slug, ['shop_assistant', 'cashier'], true) && auth()->user()->can('managePaymentPermissions', $member))
                            <form method="post" action="{{ route('users.payment-permissions', $member) }}" class="flex flex-wrap items-center gap-3">
                                @csrf
                                @method('PUT')
                                <label class="flex items-center gap-1.5 text-xs text-secondary">
                                    <input type="checkbox" name="can_decide_payments" value="1" class="size-4 rounded border-border" @checked($member->can_decide_payments)>
                                    Decide claims
                                </label>
                                <label class="flex items-center gap-1.5 text-xs text-secondary">
                                    <input type="checkbox" name="can_reverse_payments" value="1" class="size-4 rounded border-border" @checked($member->can_reverse_payments)>
                                    Reverse payments
                                </label>
                                <button type="submit" class="btn btn-secondary min-h-11">Save</button>
                            </form>
                        @endif
                        <span class="text-xs uppercase tracking-wide {{ $member->is_active ? 'text-accent' : 'text-error' }}">
                            {{ $member->is_active ? 'Active' : 'Inactive' }}
                        </span>
                    </div>
                </li>
            @endforeach
        </ul>
    </section>

    <section class="form-section">
        <header class="form-section__header">
            <h2>Relata roles</h2>
            <p>Growth includes the full staff role set. Platform Administrator stays separate from shop tenancy.</p>
        </header>
        <ul class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($displayRoles as $role)
                <li class="rounded border border-border px-3 py-2 text-sm">{{ $role->label() }}</li>
            @endforeach
        </ul>
    </section>
@endsection
