@props([
    'title' => null,
])

@php
    $isRelataShop = auth()->user()?->company_id !== null;
@endphp

<header class="sticky top-0 z-50 border-b border-border bg-sidebar/90 backdrop-blur-xl supports-[padding:max(0px)]:pt-[env(safe-area-inset-top)]">
    <div class="flex min-h-16 flex-wrap items-center gap-x-3 gap-y-2.5 px-4 py-2.5 lg:px-8">
        <button
            type="button"
            id="crm-sidebar-toggle"
            class="btn btn-icon crm-sidebar-toggle relative z-[60]"
            aria-controls="crm-sidebar"
            aria-expanded="true"
            aria-label="Hide navigation"
            title="Hide navigation"
        >
            <span class="sr-only">Toggle navigation</span>
            <x-icon name="menu" :size="20" data-sidebar-icon="menu" />
            <x-icon name="x" :size="20" data-sidebar-icon="close" />
            <x-icon name="panel-left-close" :size="20" data-sidebar-icon="expanded" />
            <x-icon name="panel-left-open" :size="20" data-sidebar-icon="collapsed" />
        </button>

        <div class="min-w-0 flex-1">
            @hasSection('page-title')
                <h1 class="truncate font-headline text-lg font-semibold text-primary">@yield('page-title')</h1>
            @elseif ($title)
                <h1 class="truncate font-headline text-lg font-semibold text-primary">{{ $title }}</h1>
            @endif
            @hasSection('breadcrumbs')
                <div class="mt-0.5">@yield('breadcrumbs')</div>
            @endif
        </div>

        @unless ($isRelataShop)
            <div class="relative order-last w-full max-w-md sm:order-none sm:ml-auto sm:w-72 lg:w-80">
                <form action="{{ route('search.index') }}" method="get" role="search" class="relative flex" aria-label="Global search" id="global-search-form">
                    <label for="global-search" class="sr-only">Search</label>
                    <input
                        id="global-search"
                        type="search"
                        name="q"
                        value="{{ request('q') }}"
                        placeholder="Search CRM…"
                        minlength="2"
                        class="crm-input crm-search"
                        autocomplete="off"
                        data-suggest-url="{{ route('search.suggest') }}"
                    >
                    <span class="crm-search-hint" aria-hidden="true">/</span>
                </form>
                <div id="global-search-suggest" class="absolute left-0 right-0 z-40 mt-1 hidden max-h-80 overflow-auto rounded-lg border border-border bg-card text-sm text-text shadow-lg" role="listbox"></div>
            </div>
        @else
            <div class="relative order-last w-full max-w-md sm:order-none sm:ml-auto sm:w-72 lg:w-80">
                <form action="{{ route('orders.index') }}" method="get" role="search" class="relative flex" aria-label="Search orders" id="relata-order-search-form">
                    <label for="relata-order-search" class="sr-only">Search orders</label>
                    <input
                        id="relata-order-search"
                        type="search"
                        name="q"
                        value="{{ request('q') }}"
                        placeholder="Search orders…"
                        class="crm-input crm-search"
                        autocomplete="off"
                    >
                </form>
            </div>
        @endunless

        @auth
            @if ($isRelataShop && ($liveBranches ?? collect())->count() > 1 && auth()->user()?->isShopOwner())
                <form method="post" action="{{ route('branches.switch') }}" class="order-last w-full sm:order-none sm:w-auto">
                    @csrf
                    <label for="relata-branch-switch" class="sr-only">Branch filter</label>
                    <select
                        id="relata-branch-switch"
                        name="branch_id"
                        class="crm-input min-h-11 w-full py-1.5 text-sm sm:w-auto"
                        onchange="this.form.submit()"
                    >
                        <option value="" @selected($activeBranchId === null)>All branches</option>
                        @foreach ($liveBranches as $branch)
                            <option value="{{ $branch->id }}" @selected((int) $activeBranchId === (int) $branch->id)>
                                {{ $branch->name }}
                            </option>
                        @endforeach
                    </select>
                </form>
            @endif
            <div class="hidden items-center gap-1.5 xl:flex">
                @if ($isRelataShop)
                    <x-button variant="primary" :href="route('orders.manual.create')"><x-icon name="plus" :size="16" /> New order</x-button>
                @else
                    @can('create', App\Models\Lead::class)
                        <x-button variant="secondary" :href="route('leads.create')"><x-icon name="plus" :size="16" /> Lead</x-button>
                    @endcan
                    @can('create', App\Models\Opportunity::class)
                        <x-button variant="secondary" :href="route('opportunities.create')"><x-icon name="plus" :size="16" /> Deal</x-button>
                    @endcan
                    @can('create', App\Models\CrmCase::class)
                        <x-button variant="secondary" :href="route('cases.create')"><x-icon name="plus" :size="16" /> Case</x-button>
                    @endcan
                @endif
            </div>

            <div class="flex items-center gap-2">
                <button
                    type="button"
                    id="crm-theme-toggle"
                    class="btn btn-icon"
                    aria-label="Toggle dark mode"
                    title="Toggle theme"
                >
                    <x-icon name="sun" :size="20" class="light:hidden" />
                    <x-icon name="moon" :size="20" class="hidden light:block" />
                </button>

                <details class="relative">
                    <summary class="btn btn-secondary list-none cursor-pointer gap-2 pr-3 [&::-webkit-details-marker]:hidden">
                        <span class="flex size-8 items-center justify-center rounded-full bg-secondary/20 text-xs font-bold text-secondary">
                            {{ strtoupper(substr(auth()->user()->name, 0, 1)) }}
                        </span>
                        <span class="hidden max-w-[8rem] truncate sm:inline">{{ auth()->user()->name }}</span>
                        <x-icon name="chevron-down" :size="16" />
                    </summary>
                    <div class="absolute right-0 z-50 mt-2 w-56 rounded-lg border border-border bg-card py-2 text-sm shadow-lg">
                        <p class="border-b border-border px-3 py-2 text-xs text-muted">
                            {{ auth()->user()->role?->name ?? 'User' }}
                        </p>
                        @can('viewAny', App\Models\User::class)
                            <a href="{{ route('users.index') }}" class="block px-3 py-2 text-text no-underline hover:bg-surface">Users</a>
                        @endcan
                        <a href="{{ route('gdpr.index') }}" class="block px-3 py-2 text-text no-underline hover:bg-surface" title="Export or anonymise personal data for privacy requests">Privacy and my data</a>
                        <p class="border-b border-border px-3 pb-2 text-xs text-muted">Export or anonymise personal data held about you or your customers.</p>
                        <a href="{{ route('mfa.edit') }}" class="block px-3 py-2 text-text no-underline hover:bg-surface">MFA</a>
                        @unless ($isRelataShop)
                            <a href="{{ route('api-tokens.index') }}" class="block px-3 py-2 text-text no-underline hover:bg-surface">API tokens</a>
                            @can('permission', 'leads.create')
                                <a href="{{ route('imports.index') }}" class="block px-3 py-2 text-text no-underline hover:bg-surface">Import / Export</a>
                            @endcan
                        @endunless
                        <form method="post" action="{{ route('logout') }}" class="border-t border-border">
                            @csrf
                            <button type="submit" class="w-full px-3 py-2 text-left text-error hover:bg-surface">Sign out</button>
                        </form>
                    </div>
                </details>
            </div>
        @endauth
    </div>
</header>
