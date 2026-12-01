<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('components.layouts.partials.head')
</head>
@php
    $user = auth()->user();
    $hasEmployee = $user->employee !== null;
    $navigation = [
        __('My Workspace') => $hasEmployee ? [
            ['route' => 'dashboard', 'label' => __('Dashboard'), 'icon' => 'home', 'active' => 'dashboard'],
            ['route' => 'my.attendance.index', 'label' => __('My Attendance'), 'icon' => 'clock', 'active' => 'my.attendance.*'],
            ['route' => 'my.leave.index', 'label' => __('My Leave'), 'icon' => 'calendar', 'active' => 'my.leave.*'],
            ['route' => 'my.applications.index', 'label' => __('My Applications'), 'icon' => 'document', 'active' => 'my.applications.*'],
            ['route' => 'my.payslips.index', 'label' => __('My Payslips'), 'icon' => 'banknotes', 'active' => 'my.payslips.*'],
            ['route' => 'notices.feed', 'label' => __('Notices'), 'icon' => 'megaphone', 'active' => 'notices.feed*'],
        ] : [],
        __('Management') => array_filter([
            $user->can('dashboard.admin') ? ['route' => 'admin.dashboard', 'label' => __('Overview'), 'icon' => 'chart', 'active' => 'admin.dashboard'] : null,
            $user->can('employees.view') ? ['route' => 'employees.index', 'label' => __('Employees'), 'icon' => 'users', 'active' => 'employees.*'] : null,
            $user->can('attendance.view') ? ['route' => 'attendance.index', 'label' => __('Attendance'), 'icon' => 'clock', 'active' => 'attendance.*'] : null,
            ($user->can('applications.view_all') || $user->can('applications.review')) ? ['route' => 'applications.index', 'label' => __('Applications'), 'icon' => 'inbox', 'active' => 'applications.*'] : null,
            ($user->can('leave.manage') || $user->can('leave.approve')) ? ['route' => 'leave.requests.index', 'label' => __('Leave'), 'icon' => 'calendar', 'active' => 'leave.*'] : null,
            $user->can('payroll.view') ? ['route' => 'payroll.index', 'label' => __('Payroll'), 'icon' => 'banknotes', 'active' => 'payroll.*'] : null,
            ($user->can('reports.attendance') || $user->can('reports.hr') || $user->can('reports.payroll')) ? ['route' => 'reports.index', 'label' => __('Reports'), 'icon' => 'chart', 'active' => 'reports.*'] : null,
            $user->can('notices.manage') ? ['route' => 'notices.index', 'label' => __('Notices'), 'icon' => 'megaphone', 'active' => 'notices.index'] : null,
        ]),
        __('Configuration') => array_filter([
            $user->can('departments.manage') ? ['route' => 'departments.index', 'label' => __('Departments'), 'icon' => 'building', 'active' => 'departments.*'] : null,
            $user->can('designations.manage') ? ['route' => 'designations.index', 'label' => __('Designations'), 'icon' => 'briefcase', 'active' => 'designations.*'] : null,
            ($user->can('offices.manage') || $user->can('office_networks.manage')) ? ['route' => 'offices.index', 'label' => __('Offices & Networks'), 'icon' => 'wifi', 'active' => 'offices.*'] : null,
            $user->can('shifts.manage') ? ['route' => 'shifts.index', 'label' => __('Shifts'), 'icon' => 'clock', 'active' => 'shifts.*'] : null,
            $user->can('holidays.manage') ? ['route' => 'holidays.index', 'label' => __('Holidays'), 'icon' => 'calendar', 'active' => 'holidays.*'] : null,
            $user->can('leave.manage') ? ['route' => 'leave-types.index', 'label' => __('Leave Types'), 'icon' => 'list', 'active' => 'leave-types.*'] : null,
            $user->can('applications.manage_types') ? ['route' => 'application-types.index', 'label' => __('Application Types'), 'icon' => 'clipboard', 'active' => 'application-types.*'] : null,
            $user->can('salary.manage') ? ['route' => 'salary-components.index', 'label' => __('Salary Components'), 'icon' => 'banknotes', 'active' => 'salary-components.*'] : null,
            $user->can('salary.manage') ? ['route' => 'salary-advances.index', 'label' => __('Advances & Loans'), 'icon' => 'banknotes', 'active' => 'salary-advances.*'] : null,
            $user->can('users.manage') ? ['route' => 'users.index', 'label' => __('Users'), 'icon' => 'user', 'active' => 'users.*'] : null,
            $user->can('roles.manage') ? ['route' => 'roles.index', 'label' => __('Roles & Permissions'), 'icon' => 'shield', 'active' => 'roles.*'] : null,
            $user->can('settings.manage') ? ['route' => 'settings.edit', 'label' => __('Settings'), 'icon' => 'cog', 'active' => 'settings.*'] : null,
            $user->can('audit.view') ? ['route' => 'audit.index', 'label' => __('Audit Logs'), 'icon' => 'shield', 'active' => 'audit.*'] : null,
        ]),
    ];
    $roleLabel = $user->roles->sortBy(fn ($r) => array_search($r->slug, ['super-admin', 'hr-manager', 'accounts-manager', 'department-manager', 'employee']))->first()?->name ?? __('User');
@endphp
<body class="min-h-screen" x-data="{ sidebar: false }">
    <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-[80] focus:rounded-lg focus:bg-white focus:px-3 focus:py-2">{{ __('Skip to content') }}</a>

    {{-- Mobile overlay --}}
    <div x-show="sidebar" x-cloak x-transition.opacity class="no-print fixed inset-0 z-30 bg-ink-950/60 backdrop-blur-sm lg:hidden" x-on:click="sidebar = false"></div>

    {{-- Sidebar --}}
    <aside class="no-print honeycomb-dark fixed inset-y-0 left-0 z-40 flex w-[17rem] -translate-x-full flex-col bg-ink-950 text-ink-300 transition-transform duration-200 lg:translate-x-0"
        :class="sidebar ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'" aria-label="{{ __('Main navigation') }}">
        <div class="pointer-events-none absolute inset-x-0 top-0 h-48 bg-gradient-to-b from-brand-500/10 to-transparent"></div>

        <div class="relative flex h-[4.5rem] items-center gap-3 px-5">
            <a href="{{ route('dashboard') }}" class="min-w-0">
                <x-brand.wordmark tone="light" />
            </a>
            <button type="button" class="btn btn-sm ml-auto text-ink-300 hover:bg-white/10 hover:text-white lg:hidden" x-on:click="sidebar = false" aria-label="{{ __('Close menu') }}"><x-icon name="x" class="size-4" /></button>
        </div>

        @if (setting('company.name'))
            <div class="relative mx-4 mb-4 flex items-center gap-3 rounded-2xl border border-white/[0.06] bg-white/[0.03] px-3 py-2.5">
                @if (setting('company.logo_path'))
                    <img src="{{ asset('storage/'.setting('company.logo_path')) }}" alt="" class="size-8 rounded-lg bg-white object-contain p-0.5">
                @else
                    <span class="grid size-8 place-items-center rounded-lg bg-white/10 font-display text-sm font-bold text-white">{{ mb_substr(setting('company.name'), 0, 1) }}</span>
                @endif
                <div class="min-w-0">
                    <p class="truncate text-[13px] font-bold text-white">{{ setting('company.name') }}</p>
                    <p class="truncate text-[11px] text-ink-400">{{ $roleLabel }}</p>
                </div>
            </div>
        @endif

        <nav class="relative flex-1 space-y-6 overflow-y-auto px-3 pb-6 [scrollbar-width:thin]">
            @foreach ($navigation as $section => $items)
                @if (count($items))
                    <div>
                        <p class="mb-2 px-3 text-[10.5px] font-bold tracking-[0.16em] text-ink-500 uppercase">{{ $section }}</p>
                        <ul class="space-y-0.5">
                            @foreach ($items as $item)
                                @php $active = request()->routeIs($item['active']); @endphp
                                <li>
                                    <a href="{{ route($item['route']) }}" @class(['nav-link', 'nav-link-active' => $active]) @if ($active) aria-current="page" @endif>
                                        <x-icon :name="$item['icon']" class="size-[18px] shrink-0 {{ $active ? 'text-brand-400' : 'text-ink-400' }}" />
                                        {{ $item['label'] }}
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            @endforeach
        </nav>

        <div class="relative border-t border-white/[0.06] p-3">
            <div class="flex items-center gap-3 rounded-2xl px-2 py-2">
                @if ($user->employee?->photo_path)
                    <img src="{{ route('employees.photo', $user->employee) }}" alt="" class="size-9 rounded-xl object-cover ring-2 ring-brand-400/40">
                @else
                    <span class="hex grid size-9 place-items-center bg-brand-400 font-display text-xs font-extrabold text-ink-950">{{ $user->initials() }}</span>
                @endif
                <div class="min-w-0 flex-1">
                    <p class="truncate text-[13px] font-bold text-white">{{ $user->name }}</p>
                    <p class="truncate text-[11px] text-ink-400">{{ $user->email }}</p>
                </div>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="rounded-lg p-2 text-ink-400 transition hover:bg-white/10 hover:text-white" aria-label="{{ __('Sign out') }}" title="{{ __('Sign out') }}"><x-icon name="logout" class="size-[18px]" /></button>
                </form>
            </div>
        </div>
    </aside>

    <div class="lg:pl-[17rem]">
        {{-- Top bar --}}
        <header class="no-print sticky top-0 z-20 flex h-16 items-center gap-3 border-b border-ink-900/[0.06] bg-cream/80 px-4 backdrop-blur-xl sm:px-6 lg:px-8 dark:border-white/[0.06] dark:bg-ink-950/80">
            <button type="button" class="btn btn-ghost btn-sm lg:hidden" x-on:click="sidebar = true" aria-label="{{ __('Open menu') }}"><x-icon name="menu" /></button>
            <a href="{{ route('dashboard') }}" class="lg:hidden"><x-brand.mark class="size-8" /></a>
            <p class="hidden text-sm font-semibold text-ink-400 sm:block">{{ now()->setTimezone(setting('company.timezone'))->translatedFormat('l, j F Y') }}</p>

            <div class="ml-auto flex items-center gap-1.5">
                <button type="button" class="grid size-10 place-items-center rounded-xl text-ink-500 transition hover:bg-ink-900/5 hover:text-ink-900 dark:text-ink-300 dark:hover:bg-white/5 dark:hover:text-white" x-on:click="$store.theme.toggle()" :aria-label="$store.theme.dark ? '{{ __('Switch to light theme') }}' : '{{ __('Switch to dark theme') }}'">
                    <x-icon name="moon" x-show="!$store.theme.dark" />
                    <x-icon name="sun" x-show="$store.theme.dark" x-cloak />
                </button>

                <div class="relative" x-data="notificationBell({ count: {{ $unreadNotificationCount }}, countUrl: '{{ route('notifications.count') }}', listUrl: '{{ route('notifications.recent') }}', markAllUrl: '{{ route('notifications.read-all') }}' })" x-on:click.outside="open = false">
                    <button type="button" class="relative grid size-10 place-items-center rounded-xl text-ink-500 transition hover:bg-ink-900/5 hover:text-ink-900 dark:text-ink-300 dark:hover:bg-white/5 dark:hover:text-white" x-on:click="toggle()" aria-label="{{ __('Notifications') }}" :aria-expanded="open">
                        <x-icon name="bell" />
                        <span x-show="count > 0" x-cloak x-text="count > 99 ? '99+' : count" class="absolute top-1 right-1 grid min-w-[1.15rem] place-items-center rounded-full bg-brand-400 px-1 text-[10px] leading-[1.15rem] font-extrabold text-ink-950 ring-2 ring-cream dark:ring-ink-950"></span>
                    </button>
                    <div x-show="open" x-cloak x-transition.origin.top.right class="card absolute right-0 mt-2 w-[23rem] max-w-[calc(100vw-2rem)] overflow-hidden">
                        <div class="flex items-center justify-between border-b border-ink-900/[0.06] px-4 py-3 dark:border-white/[0.06]">
                            <p class="card-title">{{ __('Notifications') }}</p>
                            <button type="button" class="text-xs link" x-on:click="markAll()">{{ __('Mark all as read') }}</button>
                        </div>
                        <div class="max-h-96 overflow-y-auto">
                            <template x-if="loading"><div class="space-y-2 p-4"><div class="skeleton h-12"></div><div class="skeleton h-12"></div></div></template>
                            <template x-if="!loading && items.length === 0">
                                <div class="flex flex-col items-center gap-2 p-8 text-center"><x-brand.mark class="size-10 opacity-60" /><p class="text-sm muted">{{ __('All caught up. Buzz-free!') }}</p></div>
                            </template>
                            <template x-for="item in items" :key="item.id">
                                <button type="button" class="flex w-full gap-3 border-b border-ink-900/[0.04] px-4 py-3 text-left transition hover:bg-brand-50/60 dark:border-white/[0.04] dark:hover:bg-white/[0.03]" x-on:click="openItem(item)">
                                    <span class="mt-1.5 size-2 shrink-0 rounded-full" :class="item.read ? 'bg-ink-200 dark:bg-ink-700' : 'bg-brand-400'"></span>
                                    <span class="min-w-0">
                                        <span class="block text-sm font-bold text-ink-900 dark:text-white" x-text="item.title"></span>
                                        <span class="block text-xs muted" x-text="item.message"></span>
                                        <span class="mt-1 block text-[11px] text-ink-300" x-text="item.time"></span>
                                    </span>
                                </button>
                            </template>
                        </div>
                        <a href="{{ route('notifications.index') }}" class="block bg-ink-50/60 px-4 py-3 text-center text-xs link dark:bg-white/[0.02]">{{ __('View all notifications') }}</a>
                    </div>
                </div>

                <div class="relative" x-data="{ open: false }" x-on:click.outside="open = false">
                    <button type="button" class="flex items-center gap-2 rounded-xl py-1 pr-2 pl-1 transition hover:bg-ink-900/5 dark:hover:bg-white/5" x-on:click="open = !open" :aria-expanded="open" aria-label="{{ __('Account menu') }}">
                        @if ($user->employee?->photo_path)
                            <img src="{{ route('employees.photo', $user->employee) }}" alt="" class="size-8 rounded-lg object-cover">
                        @else
                            <span class="hex grid size-8 place-items-center bg-ink-900 font-display text-[11px] font-extrabold text-brand-300 dark:bg-brand-400 dark:text-ink-950">{{ $user->initials() }}</span>
                        @endif
                        <x-icon name="chevron-down" class="size-4 text-ink-400" />
                    </button>
                    <div x-show="open" x-cloak x-transition.origin.top.right class="card absolute right-0 mt-2 w-60 p-1.5">
                        <div class="px-3 py-2">
                            <p class="truncate text-sm font-bold text-ink-900 dark:text-white">{{ $user->name }}</p>
                            <p class="truncate text-xs muted">{{ $roleLabel }}</p>
                        </div>
                        <div class="my-1 border-t border-ink-900/[0.06] dark:border-white/[0.06]"></div>
                        <a href="{{ route('profile.edit') }}" class="menu-link"><x-icon name="user" class="size-4" />{{ __('My Profile') }}</a>
                        <a href="{{ route('password.change') }}" class="menu-link"><x-icon name="key" class="size-4" />{{ __('Change Password') }}</a>
                        <a href="{{ route('notifications.index') }}" class="menu-link"><x-icon name="bell" class="size-4" />{{ __('Notifications') }}</a>
                        <div class="my-1 border-t border-ink-900/[0.06] dark:border-white/[0.06]"></div>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="menu-link text-red-600 hover:text-red-700 dark:text-red-400"><x-icon name="logout" class="size-4" />{{ __('Sign out') }}</button>
                        </form>
                    </div>
                </div>
            </div>
        </header>

        <main id="main" class="print-full mx-auto max-w-[88rem] px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
            {{ $slot }}
        </main>

        <footer class="no-print mx-auto max-w-[88rem] px-4 pb-8 text-xs text-ink-300 sm:px-6 lg:px-8 dark:text-ink-500">
            {{ config('hr.brand') }} · {{ __('Times shown in :tz', ['tz' => setting('company.timezone')]) }}
        </footer>
    </div>

    @include('components.layouts.partials.overlays')
</body>
</html>
