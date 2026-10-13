@props([
    'brand' => config('app.name', 'CRM System'),
])

@php
    $homeItem = ['label' => 'Home', 'route' => 'welcome', 'match' => 'welcome', 'icon' => 'home'];
    $navGroups = [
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
        <a href="{{ route('welcome') }}" class="relata-header-link" aria-label="Relata, home">
            <x-logo size="sm" theme="dark" />
        </a>
    </div>

    <nav class="sidebar-nav" aria-label="Primary">
        <div class="nav-section">
            <p class="crm-nav-label">Core</p>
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
                                @if ($item['icon'] === 'tasks' && $openTaskCount > 0)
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
        <span>Enterprise CRM</span>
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
