@php
    $brand = $siteSettings->business_name ?? 'In A Swank Way!';
    $user = auth()->user();
    $userInitials = collect(preg_split('/\s+/', trim($user->name ?? 'Admin')))->filter()->take(2)->map(fn ($n) => mb_strtoupper(mb_substr($n, 0, 1)))->implode('');
    $pendingCount = $adminNotifications['pending'] ?? 0;
    $todayList = $adminNotifications['today'] ?? collect();
    $latestPending = $adminNotifications['latestPending'] ?? collect();
    $notifCount = $pendingCount + $todayList->count();
    $nav = [
        'Overview' => [
            ['admin.dashboard', 'layout-dashboard', 'Dashboard', null],
        ],
        'Bookings' => [
            ['admin.appointments', 'mic-vocal', 'Podcast Bookings', $pendingCount ?: null],
            ['admin.studio.bookings', 'door-open', 'Studio Bookings', ($adminNotifications['studioPending'] ?? 0) ?: null],
            ['admin.calendar', 'calendar-days', 'Calendar', null],
            ['admin.guests', 'users', 'Customers & Guests', null],
        ],
        'Setup' => array_values(array_filter([
            ['admin.services', 'mic', 'Podcast Services', null],
            ['admin.timeslots', 'clock', 'Podcast Time Slots', null],
            ($user?->isAdmin() ? ['admin.studios', 'building-2', 'Studios & Availability', null] : null),
            ['admin.payments', 'wallet', 'Payments', null],
            ($user?->isAdmin() ? ['admin.settings', 'settings-2', 'Settings', null] : null),
            ($user?->isAdmin() ? ['admin.team', 'shield-check', 'Team & activity', null] : null),
        ])),
    ];
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <meta name="theme-color" content="#FFF8E5">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard') — {{ $brand }} Admin</title>
    <script>if (localStorage.getItem('theme') === 'dark') document.documentElement.classList.add('dark');</script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Instrument+Serif:ital@0;1&family=Space+Grotesk:wght@400;500;600;700&display=swap">
    <link rel="stylesheet" href="{{ asset('assets/styles.css') }}">
    <script src="{{ asset('assets/vendor/lucide-1.94.0.min.js') }}"></script>
    @yield('styles')
</head>
<body class="role-{{ $user?->isAdmin() ? 'admin' : 'staff' }}">
<div class="admin-shell">
    <div class="sidebar-overlay" onclick="toggleSidebar()"></div>

    <aside class="sidebar" aria-label="Admin navigation">
        <a href="{{ route('admin.dashboard') }}" class="brand">
            <span class="brand-mark"><i data-lucide="mic-vocal"></i></span>
            <span>
                <span class="brand-name">{{ $brand }}</span>
                <span class="brand-sub">Podcast bookings</span>
            </span>
        </a>

        @foreach($nav as $group => $items)
            <nav class="nav-group" aria-label="{{ $group }}">
                <div class="nav-label">{{ $group }}</div>
                @foreach($items as [$route, $icon, $label, $count])
                    @php $active = request()->routeIs($route) || request()->routeIs($route . '.*'); @endphp
                    <a href="{{ route($route) }}" class="nav-link {{ $active ? 'active' : '' }}" @if($active) aria-current="page" @endif>
                        <i data-lucide="{{ $icon }}"></i>{{ $label }}
                        @if($count)<span class="badge-count" title="{{ $count }} pending">{{ $count }}</span>@endif
                    </a>
                @endforeach
            </nav>
        @endforeach

        <div class="sidebar-foot">
            <a href="{{ route('admin.account') }}" class="nav-link {{ request()->routeIs('admin.account') ? 'active' : '' }}"><i data-lucide="user-round-cog"></i>My account</a>
            <a href="{{ route('booking.index') }}" class="nav-link" target="_blank" rel="noopener"><i data-lucide="external-link"></i>Customer booking page</a>
            <form action="{{ route('logout') }}" method="POST">
                @csrf
                <button type="submit" class="nav-link"><i data-lucide="log-out"></i>Log out</button>
            </form>
        </div>
    </aside>

    <div class="main" id="main">
        <header class="topbar">
            <div class="topbar-left">
                <button class="btn btn-ghost btn-icon" onclick="toggleSidebar()" id="hamb" aria-label="Open menu"><i data-lucide="menu"></i></button>
                <div style="min-width:0">
                    <div class="crumb">@yield('crumb', $brand)</div>
                    <h1 class="page-title">@yield('page_title', 'Dashboard')</h1>
                </div>
            </div>
            <div class="topbar-right">
                <div class="dropdown no-print">
                    <button type="button" class="btn btn-primary" data-dropdown aria-expanded="false">
                        <i data-lucide="plus"></i><span class="hide-sm">New booking</span><i data-lucide="chevron-down" class="hide-sm"></i>
                    </button>
                    <div class="dropdown-menu" role="menu" style="width:260px">
                        <div class="list">
                            <button type="button" class="list-item" onclick="openNewBooking()">
                                <span class="type-tag type-podcast">Podcast</span><span class="grow"><span class="title" style="display:block">Podcast booking</span><span class="sub" style="display:block">A guest on one of your shows</span></span>
                            </button>
                            @if(\Illuminate\Support\Facades\Schema::hasTable('studios'))
                            <button type="button" class="list-item" onclick="openNewStudio()">
                                <span class="type-tag type-studio">Studio</span><span class="grow"><span class="title" style="display:block">Studio booking</span><span class="sub" style="display:block">Hire of a recording studio</span></span>
                            </button>
                            @endif
                        </div>
                    </div>
                </div>

                <div class="dropdown">
                    <button type="button" class="btn btn-ghost btn-icon bell" data-dropdown aria-expanded="false" aria-label="Notifications ({{ $notifCount }})">
                        <i data-lucide="bell"></i>
                        @if($notifCount)<span class="pip"></span>@endif
                    </button>
                    <div class="dropdown-menu" role="menu">
                        <div class="dropdown-head">
                            <strong style="font-size:.9rem">Notifications</strong>
                            <span class="muted small">{{ now()->format('D, j M') }}</span>
                        </div>
                        <div style="max-height:420px;overflow-y:auto">
                            @if($todayList->isNotEmpty())
                                <div class="nav-label" style="padding:.75rem 1.1rem .25rem">Today’s sessions</div>
                                <div class="list">
                                    @foreach($todayList as $a)
                                        <button type="button" class="list-item" onclick='openBooking(@json($a->toAdminPayload()))'>
                                            <span class="avatar avatar-sm">{{ $a->initials }}</span>
                                            <span class="grow">
                                                <span class="title" style="display:block">{{ $a->appointment_time }} · {{ $a->customer_name }}</span>
                                                <span class="sub" style="display:block">{{ $a->service->name ?? '—' }}</span>
                                            </span>
                                            <x-admin.status :status="$a->status" />
                                        </button>
                                    @endforeach
                                </div>
                            @endif
                            @if($latestPending->isNotEmpty())
                                <div class="nav-label" style="padding:.75rem 1.1rem .25rem">Awaiting approval ({{ $pendingCount }})</div>
                                <div class="list">
                                    @foreach($latestPending as $a)
                                        <button type="button" class="list-item" onclick='openBooking(@json($a->toAdminPayload()))'>
                                            <span class="avatar avatar-sm">{{ $a->initials }}</span>
                                            <span class="grow">
                                                <span class="title" style="display:block">{{ $a->customer_name }}</span>
                                                <span class="sub" style="display:block">{{ \Carbon\Carbon::parse($a->appointment_date)->format('j M') }}, {{ $a->appointment_time }} · requested {{ $a->created_at?->diffForHumans() }}</span>
                                            </span>
                                        </button>
                                    @endforeach
                                </div>
                            @endif
                            @if($todayList->isEmpty() && $latestPending->isEmpty())
                                <x-admin.empty icon="bell-off" title="All caught up" compact>No sessions today and no requests waiting.</x-admin.empty>
                            @endif
                        </div>
                        @if($pendingCount)
                            <div class="card-foot" style="justify-content:center">
                                <a href="{{ route('admin.appointments', ['status' => 'pending']) }}" class="btn btn-ghost btn-sm">Review pending requests</a>
                            </div>
                        @endif
                    </div>
                </div>

                <button class="btn btn-ghost btn-icon" onclick="toggleTheme()" aria-label="Toggle dark mode" title="Toggle dark mode"><i data-lucide="moon"></i></button>
                <a href="{{ route('admin.account') }}" class="avatar avatar-ink" title="{{ $user->name ?? 'Admin' }} · {{ \App\Models\User::ROLES[$user->role ?? 'staff'] ?? 'Staff' }}" aria-label="My account">{{ $userInitials ?: 'AD' }}</a>
            </div>
        </header>

        <main class="content fade-in">
            @if(!\App\Models\Appointment::supports('notes') || !\App\Models\Appointment::supports('completed') || !\App\Support\PaymentGateway::storable())
                <div class="alert alert-info" role="status">
                    <i data-lucide="database"></i>
                    <span><strong>Database update pending.</strong> Run <code class="kbd">php artisan migrate</code> to turn on the “Completed” status, booking notes and payment settings. Everything else works as normal.</span>
                </div>
            @endif
            <x-admin.flash />
            @yield('content')
        </main>
    </div>
</div>

{{-- Styled confirmation used by any <form data-confirm="…"> --}}
<div class="modal-backdrop" id="confirmModal" role="dialog" aria-modal="true" aria-labelledby="confirmTitle">
    <div class="modal modal-sm">
        <div class="modal-body" style="text-align:center;padding-top:1.75rem">
            <div class="empty-icon" style="margin:0 auto 1rem;color:var(--danger);border-color:currentColor"><i data-lucide="alert-triangle"></i></div>
            <h3 id="confirmTitle" class="serif" style="font-size:1.6rem">Are you sure?</h3>
            <p class="muted" data-confirm-text style="margin:.5rem 0 0"></p>
        </div>
        <div class="modal-foot" style="justify-content:center">
            <button type="button" class="btn btn-ghost" data-close-modal="confirmModal">Keep it</button>
            <button type="button" class="btn btn-danger-solid" data-confirm-ok onclick="confirmAccept()">Delete</button>
        </div>
    </div>
</div>

@include('admin.partials.booking-modals')
@if(\Illuminate\Support\Facades\Schema::hasTable('studios'))
    @include('admin.partials.studio-modals')
@endif

<style>@media (max-width: 640px) { .hide-sm { display: none } }</style>
<script src="{{ asset('assets/app.js') }}"></script>
@yield('scripts')
<script>lucide.createIcons();</script>
</body>
</html>
