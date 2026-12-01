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
@endphp
<body class="min-h-screen" x-data="{ sidebar: false }">
    <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-[80] focus:rounded-lg focus:bg-white focus:px-3 focus:py-2">{{ __('Skip to content') }}</a>

    {{-- Mobile overlay --}}
    <div x-show="sidebar" x-cloak class="no-print fixed inset-0 z-30 bg-slate-950/40 backdrop-blur-sm lg:hidden" x-on:click="sidebar = false"></div>

    {{-- Sidebar --}}
    <aside class="no-print glass fixed inset-y-0 left-0 z-40 flex w-72 -translate-x-full flex-col transition-transform lg:translate-x-0"
        :class="sidebar ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'" aria-label="{{ __('Main navigation') }}">
        <div class="flex h-16 items-center gap-3 px-5">
            @if (setting('company.logo_path'))
                <img src="{{ asset('storage/'.setting('company.logo_path')) }}" alt="" class="h-8 w-auto">
            @else
                <span class="grid size-9 place-items-center rounded-xl bg-brand-600 font-bold text-white">{{ mb_substr(setting('company.name', 'HR'), 0, 1) }}</span>
            @endif
            <span class="truncate text-sm font-semibold text-slate-900 dark:text-white">{{ setting('company.name', config('app.name')) }}</span>
            <button type="button" class="btn btn-ghost btn-sm ml-auto lg:hidden" x-on:click="sidebar = false" aria-label="{{ __('Close menu') }}"><x-icon name="x" class="size-4" /></button>
        </div>
        <nav class="flex-1 space-y-6 overflow-y-auto px-3 pb-6">
            @foreach ($navigation as $section => $items)
                @if (count($items))
                    <div>
                        <p class="mb-2 px-3 text-[11px] font-semibold tracking-wider text-slate-400 uppercase">{{ $section }}</p>
                        <ul class="space-y-0.5">
                            @foreach ($items as $item)
                                <li>
                                    <a href="{{ route($item['route']) }}" @class(['nav-link', 'nav-link-active' => request()->routeIs($item['active'])]) @if (request()->routeIs($item['active'])) aria-current="page" @endif>
                                        <x-icon :name="$item['icon']" class="size-[18px]" />
                                        {{ $item['label'] }}
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            @endforeach
        </nav>
    </aside>

    <div class="lg:pl-72">
        {{-- Top bar --}}
        <header class="no-print glass sticky top-0 z-20 flex h-16 items-center gap-3 border-b border-slate-200/60 px-4 sm:px-6 dark:border-slate-800/60">
            <button type="button" class="btn btn-ghost btn-sm lg:hidden" x-on:click="sidebar = true" aria-label="{{ __('Open menu') }}"><x-icon name="menu" /></button>
            <div class="ml-auto flex items-center gap-1">
                <button type="button" class="btn btn-ghost btn-sm" x-on:click="$store.theme.toggle()" :aria-label="$store.theme.dark ? '{{ __('Switch to light theme') }}' : '{{ __('Switch to dark theme') }}'">
                    <x-icon name="moon" x-show="!$store.theme.dark" />
                    <x-icon name="sun" x-show="$store.theme.dark" x-cloak />
                </button>

                <div class="relative" x-data="notificationBell({ count: {{ $unreadNotificationCount }}, countUrl: '{{ route('notifications.count') }}', listUrl: '{{ route('notifications.recent') }}', markAllUrl: '{{ route('notifications.read-all') }}' })" x-on:click.outside="open = false">
                    <button type="button" class="btn btn-ghost btn-sm relative" x-on:click="toggle()" aria-label="{{ __('Notifications') }}" :aria-expanded="open">
                        <x-icon name="bell" />
                        <span x-show="count > 0" x-cloak x-text="count > 99 ? '99+' : count" class="absolute -top-0.5 -right-0.5 min-w-5 rounded-full bg-red-500 px-1 text-[10px] leading-5 font-bold text-white"></span>
                    </button>
                    <div x-show="open" x-cloak x-transition class="card absolute right-0 mt-2 w-[22rem] max-w-[calc(100vw-2rem)] overflow-hidden">
                        <div class="flex items-center justify-between border-b border-slate-100 px-4 py-3 dark:border-slate-800">
                            <p class="card-title">{{ __('Notifications') }}</p>
                            <button type="button" class="text-xs link" x-on:click="markAll()">{{ __('Mark all as read') }}</button>
                        </div>
                        <div class="max-h-96 overflow-y-auto">
                            <template x-if="loading"><div class="space-y-2 p-4"><div class="skeleton h-10"></div><div class="skeleton h-10"></div></div></template>
                            <template x-if="!loading && items.length === 0"><p class="p-6 text-center text-sm muted">{{ __('You are all caught up.') }}</p></template>
                            <template x-for="item in items" :key="item.id">
                                <button type="button" class="block w-full border-b border-slate-50 px-4 py-3 text-left hover:bg-slate-50 dark:border-slate-800 dark:hover:bg-slate-800/60" x-on:click="openItem(item)">
                                    <p class="flex items-center gap-2 text-sm font-medium text-slate-900 dark:text-white"><span x-show="!item.read" class="size-2 rounded-full bg-brand-500"></span><span x-text="item.title"></span></p>
                                    <p class="mt-0.5 text-xs muted" x-text="item.message"></p>
                                    <p class="mt-1 text-[11px] text-slate-400" x-text="item.time"></p>
                                </button>
                            </template>
                        </div>
                        <a href="{{ route('notifications.index') }}" class="block px-4 py-3 text-center text-xs link">{{ __('View all notifications') }}</a>
                    </div>
                </div>

                <div class="relative" x-data="{ open: false }" x-on:click.outside="open = false">
                    <button type="button" class="flex items-center gap-2 rounded-xl px-2 py-1.5 hover:bg-slate-100 dark:hover:bg-slate-800" x-on:click="open = !open" :aria-expanded="open">
                        @if ($user->employee?->photo_path)
                            <img src="{{ route('employees.photo', $user->employee) }}" alt="" class="size-8 rounded-full object-cover">
                        @else
                            <span class="grid size-8 place-items-center rounded-full bg-brand-100 text-xs font-semibold text-brand-700">{{ $user->initials() }}</span>
                        @endif
                        <span class="hidden text-sm font-medium sm:block">{{ $user->name }}</span>
                        <x-icon name="chevron-down" class="size-4 muted" />
                    </button>
                    <div x-show="open" x-cloak x-transition class="card absolute right-0 mt-2 w-56 p-1.5">
                        <a href="{{ route('profile.edit') }}" class="nav-link"><x-icon name="user" class="size-4" />{{ __('My Profile') }}</a>
                        <a href="{{ route('password.change') }}" class="nav-link"><x-icon name="key" class="size-4" />{{ __('Change Password') }}</a>
                        <a href="{{ route('notifications.index') }}" class="nav-link"><x-icon name="bell" class="size-4" />{{ __('Notifications') }}</a>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="nav-link w-full"><x-icon name="logout" class="size-4" />{{ __('Sign out') }}</button>
                        </form>
                    </div>
                </div>
            </div>
        </header>

        <main id="main" class="print-full mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:py-8">
            {{ $slot }}
        </main>
    </div>

    @include('components.layouts.partials.overlays')
</body>
</html>
