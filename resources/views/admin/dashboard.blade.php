@extends('admin.layout')
@section('title', 'Dashboard')
@section('content')
@php($greeting = now()->hour < 12 ? 'Good morning' : (now()->hour < 17 ? 'Good afternoon' : 'Good evening'))
<div class="page-heading dashboard-heading">
    <div><p class="dashboard-eyebrow">EVENTORA · HEAD ADMINISTRATOR</p><h2>{{ $greeting }}, Admin</h2><p>Your event and equipment overview for today.</p></div>
    <time class="dashboard-today" datetime="{{ now()->toDateString() }}">{{ now()->format('l, F j, Y') }}</time>
</div>
@if (session('status')) <div class="alert-success">{{ session('status') }}</div> @endif
<div class="stats-grid">
    <a class="stat-card dashboard-stat-card stat-departments" href="{{ route('admin.users.departments') }}">
        <span class="stat-card-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm13 10v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg></span>
        <span class="stat-card-copy"><small>Department Users</small><strong class="stat-value" data-count="{{ $stats['department_users'] }}">{{ number_format($stats['department_users']) }}</strong><span>Registered accounts</span></span>
        <span class="stat-card-arrow" aria-hidden="true">↗</span>
    </a>
    <a class="stat-card dashboard-stat-card stat-staff" href="{{ route('admin.users.staff') }}">
        <span class="stat-card-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm13 10v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg></span>
        <span class="stat-card-copy"><small>MISO Staff</small><strong class="stat-value" data-count="{{ $stats['staff'] }}">{{ number_format($stats['staff']) }}</strong><span>Operational accounts</span></span>
        <span class="stat-card-arrow" aria-hidden="true">↗</span>
    </a>
    <a class="stat-card dashboard-stat-card stat-equipment" href="{{ route('staff.equipment') }}">
        <span class="stat-card-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m3 7 9-4 9 4-9 4-9-4Zm0 0v10l9 4 9-4V7M12 11v10M7.5 5l9 4"/></svg></span>
        <span class="stat-card-copy"><small>Available Equipment</small><strong class="stat-value" data-count="{{ $stats['available_equipment'] }}">{{ number_format($stats['available_equipment']) }}</strong><span>Units ready to reserve</span></span>
        <span class="stat-card-arrow" aria-hidden="true">↗</span>
    </a>
    <a class="stat-card dashboard-stat-card stat-events" href="{{ route('admin.approved-events') }}">
        <span class="stat-card-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M8 2v4m8-4v4M3 10h18M5 4h14a2 2 0 0 1 2 2v14H3V6a2 2 0 0 1 2-2Zm4 11 2 2 5-5"/></svg></span>
        <span class="stat-card-copy"><small>Approved Events</small><strong class="stat-value" data-count="{{ $stats['approved_events'] }}">{{ number_format($stats['approved_events']) }}</strong><span>Published and confirmed</span></span>
        <span class="stat-card-arrow" aria-hidden="true">↗</span>
    </a>
</div>
<div class="dashboard-main-grid">
    <section class="panel dashboard-events-panel">
        <div class="panel-header dashboard-panel-heading"><div><h3>Upcoming Events</h3><p>Approved events on the calendar</p></div><a href="{{ route('admin.approved-events') }}">View all <span aria-hidden="true">↗</span></a></div>
        <div class="dashboard-table-wrap">
            <table class="data-table dashboard-events-table">
                <thead><tr><th>Event</th><th>Date &amp; time</th><th>Venue</th><th>Status</th></tr></thead>
                <tbody>
                @forelse($upcomingEvents as $event)
                    <tr><td><strong>{{ $event->title }}</strong><br><small>{{ $event->organizing_department }}</small></td><td>{{ $event->starts_at->format('M j, Y') }}<br><small>{{ $event->starts_at->format('g:i A') }} – {{ $event->ends_at->format('g:i A') }}</small></td><td>{{ $event->venue }}</td><td><span class="badge {{ ! $event->starts_at->isFuture() && ! $event->ends_at->isPast() ? 'ongoing' : 'approved' }}">{{ ! $event->starts_at->isFuture() && ! $event->ends_at->isPast() ? 'Ongoing' : 'Approved' }}</span></td></tr>
                @empty
                    <tr><td class="dashboard-empty-cell" colspan="4"><span class="empty-calendar-icon" aria-hidden="true">✓</span><strong>No upcoming events</strong><small>Approved events will appear here when scheduled.</small></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>
    <section class="panel dashboard-calendar-panel" data-calendar-widget data-initial-month="{{ $currentMonth->format('Y-m') }}" data-events-url="{{ route('admin.dashboard.calendar-events') }}">
        <div class="panel-header dashboard-panel-heading"><div><h3>Event Calendar</h3><p>Approved schedules</p></div><button class="icon-button calendar-expand-button" type="button" data-calendar-open aria-label="Expand event calendar" title="Expand calendar"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 3H5a2 2 0 0 0-2 2v3m13-5h3a2 2 0 0 1 2 2v3M3 16v3a2 2 0 0 0 2 2h3m13-5v3a2 2 0 0 1-2 2h-3"/></svg></button></div>
        <div class="dashboard-calendar-content">
            <div class="calendar-month-bar"><button class="icon-button" type="button" data-month-step="-1" data-calendar-target="mini" aria-label="Previous month"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg></button><h4 data-month-label="mini"></h4><button class="icon-button" type="button" data-month-step="1" data-calendar-target="mini" aria-label="Next month"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg></button></div>
            <div class="calendar-weekdays" aria-hidden="true"><span>Su</span><span>Mo</span><span>Tu</span><span>We</span><span>Th</span><span>Fr</span><span>Sa</span></div>
            <div class="calendar-day-grid calendar-day-grid-mini" data-calendar-grid="mini" aria-label="Monthly calendar"></div>
            <div class="calendar-legend"><span><i class="calendar-legend-dot today-dot"></i>Today</span><span><i class="calendar-legend-dot event-dot"></i>Approved Events</span><span><i class="calendar-legend-dot pending-dot"></i>Pending Requests</span></div>
        </div>
    </section>
</div>
<section class="panel dashboard-equipment-panel">
    <div class="panel-header dashboard-panel-heading"><div><h3>Recently Added Equipment</h3><p>The five newest items in the equipment inventory</p></div><a href="{{ route('staff.equipment') }}">View all equipment <span aria-hidden="true">↗</span></a></div>
    @if($recentEquipment->isNotEmpty())
        <div class="recent-equipment-list">
            @foreach($recentEquipment as $equipment)
                <article class="recent-equipment-item">
                    <div class="equipment-thumbnail">
                        @if($equipment->image_path)
                            <img src="{{ asset('storage/'.$equipment->image_path) }}" alt="{{ $equipment->name }}" loading="lazy">
                        @else
                            <svg viewBox="0 0 48 48" aria-hidden="true"><path d="m6 15 18-9 18 9-18 9-18-9Zm0 0v19l18 9 18-9V15M24 24v19"/></svg>
                        @endif
                    </div>
                    <div class="equipment-item-details"><h4>{{ $equipment->name }}</h4><p>{{ $equipment->category ?: 'Uncategorized' }} <span>·</span> Qty {{ $equipment->quantity }}</p><small>Added {{ $equipment->created_at?->format('M j, Y') ?: 'Date unavailable' }}</small></div>
                    <span class="badge equipment-status {{ $equipment->availability_status }}">{{ $equipment->availability_status === 'available' ? 'Available' : ucwords(str_replace('_', ' ', $equipment->availability_status)) }} · {{ $equipment->available_quantity }} units</span>
                </article>
            @endforeach
        </div>
    @else
        <div class="dashboard-empty-state"><span class="empty-calendar-icon" aria-hidden="true">◇</span><strong>No equipment added yet</strong><p>New equipment records will appear here.</p><a href="{{ route('staff.equipment') }}">Open equipment management</a></div>
    @endif
</section>

<div class="calendar-modal" data-calendar-modal hidden aria-hidden="true">
    <button class="calendar-modal-backdrop" type="button" data-calendar-close aria-label="Close calendar"></button>
    <section class="calendar-dialog" role="dialog" aria-modal="true" aria-labelledby="calendar-dialog-title">
        <header class="calendar-dialog-header"><div><p>EVENTORA SCHEDULE</p><h2 id="calendar-dialog-title">Approved Events Calendar</h2></div><button class="icon-button calendar-close-button" type="button" data-calendar-close aria-label="Close expanded calendar"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m18 6-12 12M6 6l12 12"/></svg></button></header>
        <div class="calendar-expanded-layout">
            <div class="calendar-expanded-month">
                <div class="calendar-month-bar"><button class="icon-button" type="button" data-month-step="-1" data-calendar-target="expanded" aria-label="Previous month"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg></button><h3 data-month-label="expanded"></h3><button class="icon-button" type="button" data-month-step="1" data-calendar-target="expanded" aria-label="Next month"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg></button></div>
                <div class="calendar-weekdays" aria-hidden="true"><span title="Sunday">Sun</span><span title="Monday">Mon</span><span title="Tuesday">Tue</span><span title="Wednesday">Wed</span><span title="Thursday">Thu</span><span title="Friday">Fri</span><span title="Saturday">Sat</span></div>
                <div class="calendar-day-grid calendar-day-grid-expanded" data-calendar-grid="expanded" aria-label="Expanded monthly calendar"></div>
                <div class="calendar-legend"><span><i class="calendar-legend-dot today-dot"></i>Today</span><span><i class="calendar-legend-dot event-dot"></i>Approved Events</span><span><i class="calendar-legend-dot pending-dot"></i>Pending Requests</span></div>
            </div>
            <aside class="calendar-event-detail" aria-live="polite"><p class="calendar-detail-eyebrow">SELECTED DATE</p><h3 data-selected-date></h3><p class="calendar-load-error" data-calendar-error role="alert" hidden></p><div data-selected-events></div></aside>
        </div>
    </section>
</div>
<script type="application/json" id="dashboard-calendar-data">{!! json_encode($calendarEvents, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!}</script>
@push('scripts')<script src="{{ asset('js/admin-dashboard.js') }}" defer></script>@endpush
@endsection
