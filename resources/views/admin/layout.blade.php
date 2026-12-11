<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Admin') · {{ $systemSettings['general']['system_name'] }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('css/theme.css') }}">
</head>
<body class="admin-body {{ request()->routeIs('admin.dashboard') || request()->routeIs('staff.dashboard') || request()->routeIs('department.dashboard') ? 'admin-dashboard' : '' }} {{ request()->routeIs('staff.dashboard') ? 'staff-dashboard' : '' }} {{ request()->routeIs('department.*') ? 'department-dashboard' : '' }}" data-app-theme="{{ $activeTheme }}" style="--system-primary: {{ $systemSettings['appearance']['primary_color'] }}; --system-secondary: {{ $systemSettings['appearance']['secondary_color'] }}">
<div class="admin-shell">
    <aside class="admin-sidebar" id="admin-sidebar">
        <a class="admin-brand" href="{{ auth()->user()->hasRole('admin') ? route('admin.dashboard') : (auth()->user()->hasRole('department_user') ? route('department.dashboard') : (auth()->user()->hasPermission('staff.dashboard.view') ? route('staff.dashboard') : route('staff.equipment'))) }}">
            <span class="admin-brand-mark">@if ($systemSettings['appearance']['logo_path'])<img src="{{ asset('storage/'.$systemSettings['appearance']['logo_path']) }}" alt="">@else E @endif</span>
            <span class="admin-brand-name">@if (strtoupper($systemSettings['general']['system_name']) === 'EVENTORA')EVENT<span>ORA</span>@else{{ $systemSettings['general']['system_name'] }}@endif</span>
        </a>
        <div class="university"><span class="university-mark">RTU</span><span>{{ $systemSettings['general']['institution_name'] }}<br>MISO</span></div>
        <a class="admin-sidebar-user" href="{{ route('profile.settings') }}">
            <x-user-avatar :user="auth()->user()" size="small" />
            <span><strong>{{ auth()->user()->name }}</strong><small>Profile Settings</small></span>
        </a>
        @if (auth()->user()->hasRole('admin'))
        <nav class="admin-nav" aria-label="Admin navigation">
            <a class="{{ request()->routeIs('admin.dashboard') ? 'active' : '' }}" href="{{ route('admin.dashboard') }}" title="Dashboard"><svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="8" height="8" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="11" width="7" height="10" rx="1.5"/><rect x="3" y="14" width="8" height="7" rx="1.5"/></svg><span class="nav-label">Dashboard</span></a>
            <a class="{{ request()->routeIs('admin.users.staff') ? 'active' : '' }}" href="{{ route('admin.users.staff') }}" title="MISO Staff"><svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm13 10v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg><span class="nav-label">MISO Staff</span></a>
            <a class="{{ request()->routeIs('admin.users.departments') ? 'active' : '' }}" href="{{ route('admin.users.departments') }}" title="Department Users"><svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 21h18M5 21V7l7-4 7 4v14M9 10h.01M15 10h.01M9 14h.01M15 14h.01M10 21v-4h4v4"/></svg><span class="nav-label">Department Users</span></a>
            <a class="{{ request()->routeIs('admin.equipment*') ? 'active' : '' }}" href="{{ route('admin.equipment') }}" title="Equipment"><svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="m3 7 9-4 9 4-9 4-9-4Zm0 0v10l9 4 9-4V7M12 11v10"/></svg><span class="nav-label">Equipment</span>@if ($unreadEquipmentNotificationCount > 0)<span class="admin-nav-badge admin-nav-badge-notification" aria-label="{{ $unreadEquipmentNotificationCount }} new equipment updates">{{ min($unreadEquipmentNotificationCount, 99) }}</span>@endif @if ($pendingEquipmentConditionReportCount > 0)<span class="admin-nav-badge" aria-label="{{ $pendingEquipmentConditionReportCount }} pending equipment reports">{{ min($pendingEquipmentConditionReportCount, 99) }}</span>@endif</a>
            <a class="{{ request()->routeIs('admin.approved-events') ? 'active' : '' }}" href="{{ route('admin.approved-events') }}" title="Approved Events"><svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M8 2v4m8-4v4M3 10h18M5 4h14a2 2 0 0 1 2 2v14H3V6a2 2 0 0 1 2-2Zm4 11 2 2 5-5"/></svg><span class="nav-label">Approved Events</span>@if ($unreadEventNotificationCount > 0)<span class="admin-nav-badge admin-nav-badge-notification" aria-label="{{ $unreadEventNotificationCount }} unread event updates">{{ min($unreadEventNotificationCount, 99) }}</span>@endif</a>
            <a class="{{ request()->routeIs('admin.reports*') ? 'active' : '' }}" href="{{ route('admin.reports') }}" title="Reports"><svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 3v18h18M8 16v-5m5 5V6m5 10v-8"/></svg><span class="nav-label">Reports</span></a>
            <a class="{{ request()->routeIs('admin.settings*') ? 'active' : '' }}" href="{{ route('admin.settings') }}" title="System Settings"><svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 8a4 4 0 1 0 0 8 4 4 0 0 0 0-8Zm0-5v2m0 14v2m9-9h-2M5 12H3m15.36-6.36-1.42 1.42M7.06 16.94l-1.42 1.42m12.72 0-1.42-1.42M7.06 7.06 5.64 5.64"/><circle cx="12" cy="12" r="9"/></svg><span class="nav-label">System Settings</span></a>
        </nav>
        @elseif (auth()->user()->hasRole('department_user'))
        <nav class="admin-nav" aria-label="Department navigation">
            <a class="{{ request()->routeIs('department.dashboard') ? 'active' : '' }}" href="{{ route('department.dashboard') }}" title="Dashboard"><svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="8" height="8" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="11" width="7" height="10" rx="1.5"/><rect x="3" y="14" width="8" height="7" rx="1.5"/></svg><span class="nav-label">Dashboard</span></a>
            <a class="{{ request()->routeIs('department.approved-events') ? 'active' : '' }}" href="{{ route('department.approved-events') }}" title="Approved Events"><svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M8 2v4m8-4v4M3 10h18M5 4h14a2 2 0 0 1 2 2v14H3V6a2 2 0 0 1 2-2Zm4 11 2 2 5-5"/></svg><span class="nav-label">Approved Events</span>@if ($unreadEventNotificationCount > 0)<span class="admin-nav-badge admin-nav-badge-notification" aria-label="{{ $unreadEventNotificationCount }} unread event updates">{{ min($unreadEventNotificationCount, 99) }}</span>@endif</a>
            <a class="{{ request()->routeIs('department.equipment*') ? 'active' : '' }}" href="{{ route('department.equipment') }}" title="Equipment"><svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="m3 7 9-4 9 4-9 4-9-4Zm0 0v10l9 4 9-4V7M12 11v10"/></svg><span class="nav-label">Equipment</span>@if ($unreadEquipmentNotificationCount > 0)<span class="admin-nav-badge" aria-label="{{ $unreadEquipmentNotificationCount }} new equipment updates">{{ min($unreadEquipmentNotificationCount, 99) }}</span>@endif</a>
        </nav>
        @else
        <nav class="admin-nav" aria-label="Staff navigation">
            @if (auth()->user()->hasPermission('staff.dashboard.view'))
                <a class="{{ request()->routeIs('staff.dashboard') ? 'active' : '' }}" href="{{ route('staff.dashboard') }}" title="Dashboard"><svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="8" height="8" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="11" width="7" height="10" rx="1.5"/><rect x="3" y="14" width="8" height="7" rx="1.5"/></svg><span class="nav-label">Dashboard</span></a>
            @endif
            @if (auth()->user()->hasPermission('events.review'))
                <a class="{{ request()->routeIs('staff.events') ? 'active' : '' }}" href="{{ route('staff.events') }}" title="Event Requests"><svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M8 2v4m8-4v4M3 10h18M5 4h14a2 2 0 0 1 2 2v14H3V6a2 2 0 0 1 2-2Z"/></svg><span class="nav-label">Event Requests</span>@if ($pendingEventRequestCount > 0)<span class="admin-nav-badge" aria-label="{{ $pendingEventRequestCount }} pending requests">{{ min($pendingEventRequestCount, 99) }}</span>@endif @if ($unreadEventNotificationCount > 0)<span class="admin-nav-badge admin-nav-badge-notification" aria-label="{{ $unreadEventNotificationCount }} unread event updates">{{ min($unreadEventNotificationCount, 99) }}</span>@endif</a>
            @endif
            @if (auth()->user()->hasPermission('equipment.manage'))
                <a class="{{ request()->routeIs('staff.equipment*') ? 'active' : '' }}" href="{{ route('staff.equipment') }}" title="Equipment"><svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="m3 7 9-4 9 4-9 4-9-4Zm0 0v10l9 4 9-4V7M12 11v10"/></svg><span class="nav-label">Equipment</span>@if ($unreadEquipmentNotificationCount > 0)<span class="admin-nav-badge" aria-label="{{ $unreadEquipmentNotificationCount }} new equipment updates">{{ min($unreadEquipmentNotificationCount, 99) }}</span>@endif</a>
                <a class="{{ request()->routeIs('staff.equipment-requests*') ? 'active' : '' }}" href="{{ route('staff.equipment-requests') }}" title="Equipment Requests"><svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5.5A2.5 2.5 0 0 1 6.5 3h11A2.5 2.5 0 0 1 20 5.5v9a2.5 2.5 0 0 1-2.5 2.5H10l-5 4v-4.5a2.5 2.5 0 0 1-1-2v-9Z"/><path d="M8 8h8M8 12h5"/></svg><span class="nav-label">Equipment Requests</span></a>
            @endif
            @if (auth()->user()->hasPermission('events.review') || auth()->user()->hasPermission('equipment.manage'))
                <a class="{{ request()->routeIs('staff.reports') ? 'active' : '' }}" href="{{ route('staff.reports') }}" title="Reports"><svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 3v18h18M8 16v-5m5 5V6m5 10v-8"/></svg><span class="nav-label">Reports</span></a>
            @endif
        </nav>
        @endif
        <div class="sidebar-bottom">
            <nav class="admin-nav">
                <button type="button" title="Sign out" data-nav-logout-open><svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M10 17l5-5-5-5m5 5H3m9-9h6a3 3 0 0 1 3 3v12a3 3 0 0 1-3 3h-6"/></svg><span class="nav-label">Sign Out</span></button>
            </nav>
        </div>
    </aside>
    <button class="admin-sidebar-backdrop" type="button" data-sidebar-close aria-label="Close navigation" hidden></button>
    <main class="admin-main">
        <header class="admin-topbar">
            <div class="admin-topbar-leading"><button class="icon-button sidebar-toggle" type="button" data-sidebar-toggle aria-label="Collapse navigation" title="Collapse navigation"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg></button><h1>@yield('title', 'Admin')</h1></div>
            <div class="admin-topbar-actions">
                <div class="admin-notification" data-notification-container>
                    <button class="admin-notification-toggle" type="button" aria-label="Open notifications" aria-expanded="false" aria-controls="admin-notification-panel" data-notification-toggle>
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9m-8 12h4"/></svg>
                        @if ($unreadNotificationCount > 0)
                            <span class="admin-notification-count" aria-label="{{ $unreadNotificationCount }} unread notifications">{{ min($unreadNotificationCount, 99) }}</span>
                        @endif
                    </button>
                    <section class="admin-notification-panel" id="admin-notification-panel" aria-labelledby="admin-notification-title" data-notification-panel hidden>
                        <header>
                            <div>
                                <h2 id="admin-notification-title">Notifications</h2>
                                <p>{{ $unreadNotificationCount }} unread</p>
                            </div>
                            <div class="admin-notification-panel-header-actions">
                                @if ($unreadNotificationCount > 0)
                                    <form method="POST" action="{{ route('notifications.read-all') }}">
                                        @csrf
                                        <button class="admin-notification-mark-all" type="submit">Mark all read</button>
                                    </form>
                                @endif
                                <button class="admin-notification-close" type="button" aria-label="Close notifications" data-notification-close>&times;</button>
                            </div>
                        </header>
                        <div class="admin-notification-list">
                            @forelse ($headerNotifications as $notification)
                                <article class="admin-notification-item {{ $notification->read_at === null ? 'is-unread' : '' }}">
                                    <div class="admin-notification-item-heading">
                                        <strong>{{ data_get($notification->data, 'title', data_get($notification->data, 'event_id', 'EVENTORA update')) }}</strong>
                                        <time datetime="{{ $notification->created_at?->toIso8601String() }}">{{ $notification->created_at?->diffForHumans() }}</time>
                                    </div>
                                    <p>{{ data_get($notification->data, 'message', 'You have a new notification.') }}</p>
                                    @if ($notification->read_at === null)
                                        <form method="POST" action="{{ route('notifications.read', $notification->id) }}">
                                            @csrf
                                            <button type="submit">Mark read</button>
                                        </form>
                                    @endif
                                </article>
                            @empty
                                <p class="admin-notification-empty">You're all caught up.</p>
                            @endforelse
                        </div>
                    </section>
                </div>
                <a class="admin-profile-link" href="{{ route('profile.settings') }}">
                    <x-user-avatar :user="auth()->user()" size="small" />
                    <span class="admin-profile"><strong>{{ auth()->user()->name }}</strong><span>{{ ucwords(str_replace('_', ' ', auth()->user()->role)) }}</span></span>
                </a>
            </div>
        </header>
        <div class="admin-content">
            @if (filled($systemSettings['notifications']['announcement']))
                <div class="system-announcement" role="status">{{ $systemSettings['notifications']['announcement'] }}</div>
            @endif
            @yield('content')
        </div>
    </main>
</div>
@if (session('toast'))
    <div class="admin-feedback-toast" role="status" aria-live="polite" data-admin-feedback-toast>
        <span class="admin-feedback-toast-icon" aria-hidden="true">✓</span>
        <span>{{ session('toast') }}</span>
        <button type="button" aria-label="Dismiss notification" data-admin-feedback-toast-close>&times;</button>
    </div>
@endif
<dialog class="profile-dialog profile-confirm-dialog" aria-labelledby="confirm-nav-logout-title" data-nav-logout-dialog>
    <div class="profile-confirm-content">
        <span class="profile-confirm-icon" aria-hidden="true">!</span>
        <h2 id="confirm-nav-logout-title">Log out of this device?</h2>
        <p>You will need to sign in again to access your account.</p>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <footer>
                <button class="profile-button profile-button-light" type="button" data-nav-logout-cancel>Stay Signed In</button>
                <button class="profile-button profile-button-danger" type="submit">Logout</button>
            </footer>
        </form>
    </div>
</dialog>
<script src="{{ asset('js/admin-layout.js') }}" defer></script>
<script src="{{ asset('js/theme.js') }}" defer></script>
@stack('scripts')
</body>
</html>
