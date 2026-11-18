@props([
    'brand' => config('app.name', 'Relata'),
])

@php
    use App\Enums\RoleSlug;
    use App\Services\Entitlements\EntitlementService;

    $user = auth()->user();
    $isRelataShop = $user?->company_id !== null;
    $isOwner = $user?->isShopOwner() ?? false;
    $hasGrowth = $isRelataShop && $user?->company
        ? app(EntitlementService::class)->hasGrowth($user->company)
        : false;

    $homeItem = $isRelataShop
        ? ['label' => 'Today', 'route' => 'today', 'match' => 'today', 'icon' => 'home']
        : ['label' => 'Home', 'route' => 'welcome', 'match' => 'welcome', 'icon' => 'home'];

    if ($isRelataShop && $hasGrowth) {
        if ($user->hasRole(RoleSlug::BranchManager)) {
            $homeItem = ['label' => 'My branch', 'route' => 'growth.branch', 'match' => 'growth.branch', 'icon' => 'home'];
        } elseif ($user->hasRole(RoleSlug::Designer)) {
            $homeItem = ['label' => 'My jobs', 'route' => 'growth.design', 'match' => 'growth.design', 'icon' => 'home'];
        } elseif ($user->hasRole(RoleSlug::Production)) {
            $homeItem = ['label' => 'Production', 'route' => 'growth.production', 'match' => 'growth.production', 'icon' => 'home'];
        } elseif ($user->hasRole(RoleSlug::Cashier)) {
            $homeItem = ['label' => 'Cashier', 'route' => 'growth.cashier', 'match' => 'growth.cashier', 'icon' => 'home'];
        } elseif ($isOwner) {
            $homeItem = ['label' => 'Growth home', 'route' => 'growth.dashboard', 'match' => 'growth.dashboard', 'icon' => 'home'];
        }
    }

    $isBranchManager = $user?->hasRole(RoleSlug::BranchManager) ?? false;
    $canViewInsights = $isOwner || ($hasGrowth && $isBranchManager);
    $canOpenTeam = $hasGrowth && ($isOwner || $isBranchManager);
    $canOpenUsers = $isOwner && ! $hasGrowth;
    $isShopAssistant = $user?->hasRole(RoleSlug::ShopAssistant) ?? false;
    $canViewCustomers = $isOwner || $isShopAssistant || ($hasGrowth && ($isBranchManager || $user?->hasRole(RoleSlug::Designer) || $user?->hasRole(RoleSlug::Production) || $user?->hasRole(RoleSlug::Cashier)));
    $canOpenPayments = ! $hasGrowth && ($isOwner || $isShopAssistant);

    $navGroups = $isRelataShop
        ? [
            'Shop' => array_values(array_filter([
                ['label' => 'Orders', 'route' => 'orders.index', 'match' => 'orders.*', 'icon' => 'package'],
                $canViewCustomers ? ['label' => 'Customers', 'route' => 'customers.index', 'match' => 'customers.*', 'icon' => 'contacts'] : null,
                $canOpenPayments ? ['label' => 'Payments', 'route' => 'payments.index', 'match' => 'payments.*', 'icon' => 'credit-card'] : null,
                $canOpenPayments ? ['label' => 'History', 'route' => 'history.index', 'match' => 'history.*', 'icon' => 'clock'] : null,
                $canViewInsights ? ['label' => 'Insights', 'route' => 'insights.index', 'match' => 'insights.*', 'icon' => 'reports'] : null,
                $canOpenUsers ? ['label' => 'Users', 'route' => 'users.index', 'match' => 'users.*', 'icon' => 'users'] : null,
                $canOpenTeam ? ['label' => 'Team', 'route' => 'team.index', 'match' => 'team.*', 'icon' => 'users', 'growth' => true] : null,
                $isOwner ? ['label' => 'Branches', 'route' => 'branches.index', 'match' => 'branches.*', 'icon' => 'git-branch'] : null,
                $hasGrowth && $isOwner
                    ? ['label' => 'Quotations', 'route' => 'quotations.index', 'match' => 'quotations.*', 'icon' => 'file-text', 'growth' => true]
                    : null,
                $hasGrowth && $isOwner
                    ? ['label' => 'Invoices', 'route' => 'invoices.index', 'match' => 'invoices.*', 'icon' => 'receipt', 'growth' => true]
                    : null,
                $isOwner ? ['label' => 'Billing', 'route' => 'billing.index', 'match' => 'billing.*', 'icon' => 'credit-card'] : null,
                $isOwner ? ['label' => 'Settings', 'route' => 'shop.settings.edit', 'match' => ['shop.settings.*', 'setup.wizard*', 'price-list.*'], 'icon' => 'settings'] : null,
                $isShopAssistant && ! $hasGrowth ? ['label' => 'Settings', 'route' => 'account.settings.edit', 'match' => 'account.settings.*', 'icon' => 'settings'] : null,
            ])),
        ]
        : [
            'Sales' => [
                ['label' => 'Leads', 'route' => 'leads.index', 'match' => 'leads.*', 'icon' => 'leads'],
                ['label' => 'Accounts', 'route' => 'accounts.index', 'match' => 'accounts.*', 'icon' => 'accounts'],
                ['label' => 'Contacts', 'route' => 'contacts.index', 'match' => 'contacts.*', 'icon' => 'contacts'],
                ['label' => 'Opportunities', 'route' => 'opportunities.index', 'match' => 'opportunities.*', 'icon' => 'opportunities'],
            ],
            'Service' => [
                ['label' => 'Cases', 'route' => 'cases.index', 'match' => 'cases.*', 'icon' => 'cases'],
                ['label' => 'Tasks', 'route' => 'tasks.index', 'match' => 'tasks.*', 'icon' => 'tasks'],
                ['label' => 'Calendar', 'route' => 'calendar.index', 'match' => ['calendar.*', 'events.*'], 'icon' => 'calendar'],
            ],
            'Analytics' => [
                ['label' => 'Reports', 'route' => 'reports.index', 'match' => ['reports.*', 'saved-reports.*', 'subscriptions.*'], 'icon' => 'reports'],
                ['label' => 'Dashboards', 'route' => 'dashboards.index', 'match' => 'dashboards.*', 'icon' => 'dashboards'],
            ],
        ];

    $isActive = function (array|string $match): bool {
        foreach ((array) $match as $pattern) {
            if (request()->routeIs($pattern)) {
                return true;
            }
        }

        return false;
    };

    $openTaskCount = $openTaskCount ?? 0;
@endphp

<aside
    id="crm-sidebar"
    class="crm-sidebar fixed inset-y-0 left-0 z-40 flex w-[var(--sidebar-width)] -translate-x-full flex-col border-r border-border bg-sidebar text-sidebar-text transition-transform duration-200 lg:translate-x-0"
    aria-label="Application"
    tabindex="-1"
>
    <div class="sidebar-brand">
        <a href="{{ $isRelataShop ? \App\Support\RelataHome::url($user) : route('welcome') }}" class="relata-header-link" aria-label="Relata, home">
            <x-logo size="sm" theme="dark" />
        </a>
    </div>

    <nav class="sidebar-nav" aria-label="Primary">
        <div class="nav-section">
            <p class="crm-nav-label">Workspace</p>
            <ul>
                @php $homeActive = $isActive($homeItem['match']); @endphp
                <li>
                    <a
                        href="{{ route($homeItem['route']) }}"
                        @class(['crm-nav-link', 'is-active' => $homeActive])
                        @if ($homeActive) aria-current="page" @endif
                    >
                        <x-icon :name="$homeItem['icon']" :size="20" />
                        <span class="nav-label">{{ $homeItem['label'] }}</span>
                    </a>
                </li>
                @if ($isRelataShop && $hasGrowth && $homeItem['route'] !== 'today')
                    <li>
                        <a
                            href="{{ route('today') }}"
                            @class(['crm-nav-link', 'is-active' => $isActive('today')])
                            @if ($isActive('today')) aria-current="page" @endif
                        >
                            <x-icon name="calendar" :size="20" />
                            <span class="nav-label">Today</span>
                        </a>
                    </li>
                @endif
            </ul>
        </div>
        @foreach ($navGroups as $group => $items)
            <div class="nav-section">
                <p class="crm-nav-label">{{ $group }}</p>
                <ul>
                    @foreach ($items as $item)
                        @php $active = $isActive($item['match']); @endphp
                        <li>
                            <a
                                href="{{ route($item['route']) }}"
                                @class(['crm-nav-link', 'is-active' => $active])
                                @if ($active) aria-current="page" @endif
                            >
                                <x-icon :name="$item['icon']" :size="20" />
                                <span class="nav-label">{{ $item['label'] }}</span>
                                @if (! empty($item['growth']))
                                    <span class="nav-count" title="Growth plan">Growth</span>
                                @endif
                                @if (! $isRelataShop && $item['icon'] === 'tasks' && $openTaskCount > 0)
                                    <span class="nav-count">{{ $openTaskCount }}</span>
                                @endif
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endforeach
    </nav>

    <div class="sidebar-footer">
        <span>{{ $isRelataShop ? 'Relata' : 'Enterprise CRM' }}</span>
    </div>
</aside>

<button
    type="button"
    id="crm-sidebar-backdrop"
    class="sidebar-backdrop fixed inset-0 z-30 hidden lg:hidden"
    aria-label="Close navigation"
    aria-hidden="true"
    tabindex="-1"
></button>
