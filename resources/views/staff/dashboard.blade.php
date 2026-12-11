@extends('admin.layout')

@section('title', 'MISO Staff Operations')

@section('content')
    @php
        $user = auth()->user();
        $greeting = now()->hour < 12 ? 'Good morning' : (now()->hour < 17 ? 'Good afternoon' : 'Good evening');
        $firstName = $user->first_name ?: explode(' ', trim($user->name), 2)[0];
    @endphp

    @if (session('status'))
        <div class="alert-success">{{ session('status') }}</div>
    @endif

    <div class="page-heading dashboard-heading" data-default-dashboard-view="{{ $personalPreferences['dashboard']['default_view'] }}">
        <div>
            <p class="dashboard-eyebrow">EVENTORA · MISO STAFF</p>
            <h2>{{ $greeting }}, {{ $firstName }}</h2>
            <p>Review incoming requests, recent approvals, and the event schedule.</p>
        </div>
        <time class="dashboard-today" datetime="{{ now()->toDateString() }}">{{ now()->format($personalPreferences['display']['date_format']) }}</time>
    </div>

    @if ($personalPreferences['dashboard']['quick_access'] !== [])
        <nav class="dashboard-quick-access" aria-label="Quick access">
            @foreach ($personalPreferences['dashboard']['quick_access'] as $shortcut)
                @if ($shortcut === 'events' && $canReviewEvents)<a href="{{ route('staff.events') }}">Event requests</a>@endif
                @if ($shortcut === 'equipment' && $canManageEquipment)<a href="{{ route('staff.equipment-requests') }}">Equipment requests</a>@endif
                @if ($shortcut === 'reports' && (auth()->user()->hasPermission('events.review') || auth()->user()->hasPermission('equipment.manage')))<a href="{{ route('staff.reports') }}">Reports</a>@endif
            @endforeach
        </nav>
    @endif

    @if (in_array('stats', $personalPreferences['dashboard']['widgets'], true))
    <div class="stats-grid">
        <article class="stat-card dashboard-stat-card stat-events">
            <span class="stat-card-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M8 2v4m8-4v4M3 10h18M5 4h14a2 2 0 0 1 2 2v14H3V6a2 2 0 0 1 2-2Z"/></svg></span>
            <span class="stat-card-copy"><small>Pending Event Requests</small><strong class="stat-value" data-count="{{ $stats['pending_events'] }}">{{ number_format($stats['pending_events']) }}</strong><span>Waiting for staff review</span></span>
            <span class="stat-card-arrow" aria-hidden="true">↗</span>
        </article>
        <article class="stat-card dashboard-stat-card stat-equipment">
            <span class="stat-card-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m3 7 9-4 9 4-9 4-9-4Zm0 0v10l9 4 9-4V7M12 11v10"/></svg></span>
            <span class="stat-card-copy"><small>Pending Equipment Requests</small><strong class="stat-value" data-count="{{ $stats['pending_equipment'] }}">{{ number_format($stats['pending_equipment']) }}</strong><span>Borrowing requests to process</span></span>
            <span class="stat-card-arrow" aria-hidden="true">↗</span>
        </article>
        <article class="stat-card dashboard-stat-card stat-staff">
            <span class="stat-card-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m5 12 4 4L19 6"/></svg></span>
            <span class="stat-card-copy"><small>Events You Approved</small><strong class="stat-value" data-count="{{ $stats['approved_events'] }}">{{ number_format($stats['approved_events']) }}</strong><span>Your approved event requests</span></span>
            <span class="stat-card-arrow" aria-hidden="true">↗</span>
        </article>
        <article class="stat-card dashboard-stat-card stat-departments">
            <span class="stat-card-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m5 12 4 4L19 6M4 4h16v16H4z"/></svg></span>
            <span class="stat-card-copy"><small>Equipment You Approved</small><strong class="stat-value" data-count="{{ $stats['approved_equipment'] }}">{{ number_format($stats['approved_equipment']) }}</strong><span>Active approved borrowings</span></span>
            <span class="stat-card-arrow" aria-hidden="true">↗</span>
        </article>
    </div>
    @endif

    <div class="dashboard-main-grid staff-dashboard-main-grid">
        <div class="staff-dashboard-request-stack">
            @if ($canReviewEvents && in_array('pending_requests', $personalPreferences['dashboard']['widgets'], true))
                <section class="panel dashboard-events-panel">
                    <div class="panel-header dashboard-panel-heading">
                        <div><h3>Pending Event Requests</h3><p>The latest requests awaiting a decision</p></div>
                        <a href="{{ route('staff.events') }}">View all <span aria-hidden="true">↗</span></a>
                    </div>
                    <div class="dashboard-table-wrap">
                        <table class="data-table dashboard-events-table">
                            <thead><tr><th>Reference</th><th>Event</th><th>Requester</th><th>Event Date</th><th>Status</th></tr></thead>
                            <tbody>
                                @forelse ($pendingEvents as $eventRequest)
                                    <tr>
                                        <td>EVT-{{ str_pad((string) $eventRequest->id, 3, '0', STR_PAD_LEFT) }}</td>
                                        <td><strong>{{ $eventRequest->title }}</strong><br><small>{{ $eventRequest->department }}</small></td>
                                        <td>{{ $eventRequest->user?->name ?? 'Unknown requester' }}</td>
                                        <td>{{ $eventRequest->starts_at->format($personalPreferences['display']['date_format']) }}<br><small>{{ $eventRequest->starts_at->format($personalPreferences['display']['time_format'] === '24h' ? 'H:i' : 'g:i A') }} – {{ $eventRequest->ends_at->format($personalPreferences['display']['time_format'] === '24h' ? 'H:i' : 'g:i A') }}</small></td>
                                        <td><span class="badge pending">Pending</span></td>
                                    </tr>
                                @empty
                                    <tr><td class="dashboard-empty-cell" colspan="5"><strong>No pending event requests</strong><small>New event requests will appear here.</small></td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </section>
            @endif

            @if ($canManageEquipment && in_array('pending_requests', $personalPreferences['dashboard']['widgets'], true))
                <section class="panel dashboard-events-panel">
                    <div class="panel-header dashboard-panel-heading">
                        <div><h3>Pending Equipment Requests</h3><p>The latest borrowing requests to process</p></div>
                        <a href="{{ route('staff.equipment-requests') }}">View all <span aria-hidden="true">↗</span></a>
                    </div>
                    <div class="dashboard-table-wrap">
                        <table class="data-table dashboard-events-table">
                            <thead><tr><th>Request</th><th>Equipment</th><th>Requester</th><th>Needed On</th><th>Status</th></tr></thead>
                            <tbody>
                                @forelse ($pendingEquipment as $equipmentRequest)
                                    <tr>
                                        <td>BR-{{ str_pad((string) $equipmentRequest->id, 3, '0', STR_PAD_LEFT) }}</td>
                                        <td><strong>{{ $equipmentRequest->equipment?->name ?? 'Unavailable item' }}</strong><br><small>Quantity: {{ $equipmentRequest->quantity }}</small></td>
                                        <td>{{ $equipmentRequest->user?->name ?? 'Unknown requester' }}</td>
                                        <td>{{ $equipmentRequest->needed_on->format($personalPreferences['display']['date_format']) }}</td>
                                        <td><span class="badge pending">Pending</span></td>
                                    </tr>
                                @empty
                                    <tr><td class="dashboard-empty-cell" colspan="5"><strong>No pending equipment requests</strong><small>New borrowing requests will appear here.</small></td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </section>
            @endif
        </div>

        @if (in_array('calendar', $personalPreferences['dashboard']['widgets'], true))
        <section class="panel dashboard-calendar-panel" data-calendar-widget data-initial-month="{{ $currentMonth->format('Y-m') }}" data-default-view="{{ $personalPreferences['display']['calendar_view'] }}" data-events-url="{{ route('staff.dashboard.calendar-events') }}">
            <div class="panel-header dashboard-panel-heading">
                <div><h3>Event Calendar</h3><p>Approved schedules and pending requests</p></div>
                <button class="icon-button calendar-expand-button" type="button" data-calendar-open aria-label="Expand event calendar" title="Expand calendar"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 3H5a2 2 0 0 0-2 2v3m13-5h3a2 2 0 0 1 2 2v3M3 16v3a2 2 0 0 0 2 2h3m13-5v3a2 2 0 0 1-2 2h-3"/></svg></button>
            </div>
            <div class="dashboard-calendar-content">
                <div class="calendar-month-bar">
                    <button class="icon-button" type="button" data-month-step="-1" aria-label="Previous month"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg></button>
                    <h4 data-month-label="mini"></h4>
                    <button class="icon-button" type="button" data-month-step="1" aria-label="Next month"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg></button>
                </div>
                <div class="calendar-weekdays" aria-hidden="true"><span>Su</span><span>Mo</span><span>Tu</span><span>We</span><span>Th</span><span>Fr</span><span>Sa</span></div>
                <div class="calendar-day-grid calendar-day-grid-mini" data-calendar-grid="mini" aria-label="Monthly calendar"></div>
                <div class="calendar-legend"><span><i class="calendar-legend-dot today-dot"></i>Today</span><span><i class="calendar-legend-dot event-dot"></i>Approved Events</span><span><i class="calendar-legend-dot pending-dot"></i>Pending Requests</span></div>
            </div>
        </section>
        @endif
    </div>

    @if (in_array('recent_approvals', $personalPreferences['dashboard']['widgets'], true))
    <section class="staff-dashboard-approvals">
        @if ($canReviewEvents)
            <section class="panel dashboard-events-panel">
                <div class="panel-header dashboard-panel-heading"><div><h3>Recently Approved Events</h3><p>Event requests you approved</p></div></div>
                <div class="dashboard-table-wrap">
                    <table class="data-table dashboard-events-table">
                        <thead><tr><th>Event</th><th>Department</th><th>Schedule</th><th>Approved</th></tr></thead>
                        <tbody>
                            @forelse ($approvedEvents as $eventRequest)
                                <tr>
                                    <td><strong>{{ $eventRequest->title }}</strong><br><small>EVT-{{ str_pad((string) $eventRequest->id, 3, '0', STR_PAD_LEFT) }}</small></td>
                                    <td>{{ $eventRequest->department }}</td>
                                    <td>{{ $eventRequest->starts_at->format($personalPreferences['display']['date_format']) }}<br><small>{{ $eventRequest->starts_at->format($personalPreferences['display']['time_format'] === '24h' ? 'H:i' : 'g:i A') }} – {{ $eventRequest->ends_at->format($personalPreferences['display']['time_format'] === '24h' ? 'H:i' : 'g:i A') }}</small></td>
                                    <td>{{ $eventRequest->processed_at?->format($personalPreferences['display']['date_format'].' '.($personalPreferences['display']['time_format'] === '24h' ? 'H:i' : 'g:i A')) ?? '—' }}<br><small>{{ $eventRequest->user?->name ?? 'Unknown requester' }}</small></td>
                                </tr>
                            @empty
                                <tr><td class="dashboard-empty-cell" colspan="4"><strong>No event approvals yet</strong><small>Your approved event requests will appear here.</small></td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        @endif

        @if ($canManageEquipment)
            <section class="panel dashboard-events-panel">
                <div class="panel-header dashboard-panel-heading"><div><h3>Recently Approved Equipment</h3><p>Borrowings you approved</p></div></div>
                <div class="dashboard-table-wrap">
                    <table class="data-table dashboard-events-table">
                        <thead><tr><th>Equipment</th><th>Requester</th><th>Quantity</th><th>Approved</th><th>Status</th></tr></thead>
                        <tbody>
                            @forelse ($approvedEquipment as $equipmentRequest)
                                <tr>
                                    <td><strong>{{ $equipmentRequest->equipment?->name ?? 'Unavailable item' }}</strong><br><small>BR-{{ str_pad((string) $equipmentRequest->id, 3, '0', STR_PAD_LEFT) }}</small></td>
                                    <td>{{ $equipmentRequest->user?->name ?? 'Unknown requester' }}</td>
                                    <td>{{ $equipmentRequest->quantity }}</td>
                                    <td>{{ $equipmentRequest->processed_at?->format($personalPreferences['display']['date_format'].' '.($personalPreferences['display']['time_format'] === '24h' ? 'H:i' : 'g:i A')) ?? '—' }}</td>
                                    <td><span class="badge {{ $equipmentRequest->status === 'reserved' ? 'pending' : 'approved' }}">{{ ucfirst($equipmentRequest->status) }}</span></td>
                                </tr>
                            @empty
                                <tr><td class="dashboard-empty-cell" colspan="5"><strong>No equipment approvals yet</strong><small>Your approved borrowings will appear here.</small></td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        @endif
    </section>
    @endif

    <div class="calendar-modal" data-calendar-modal hidden aria-hidden="true">
        <button class="calendar-modal-backdrop" type="button" data-calendar-close aria-label="Close calendar"></button>
        <section class="calendar-dialog" role="dialog" aria-modal="true" aria-labelledby="calendar-dialog-title">
            <header class="calendar-dialog-header">
                <div><p>EVENTORA SCHEDULE</p><h2 id="calendar-dialog-title">MISO Staff Event Calendar</h2></div>
                <button class="icon-button calendar-close-button" type="button" data-calendar-close aria-label="Close expanded calendar"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m18 6-12 12M6 6l12 12"/></svg></button>
            </header>
            <div class="calendar-expanded-layout">
                <div class="calendar-expanded-month">
                    <div class="calendar-month-bar">
                        <button class="icon-button" type="button" data-month-step="-1" aria-label="Previous month"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg></button>
                        <h3 data-month-label="expanded"></h3>
                        <button class="icon-button" type="button" data-month-step="1" aria-label="Next month"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg></button>
                    </div>
                    <div class="calendar-weekdays" aria-hidden="true"><span title="Sunday">Sun</span><span title="Monday">Mon</span><span title="Tuesday">Tue</span><span title="Wednesday">Wed</span><span title="Thursday">Thu</span><span title="Friday">Fri</span><span title="Saturday">Sat</span></div>
                    <div class="calendar-day-grid calendar-day-grid-expanded" data-calendar-grid="expanded" aria-label="Expanded monthly calendar"></div>
                    <div class="calendar-legend"><span><i class="calendar-legend-dot today-dot"></i>Today</span><span><i class="calendar-legend-dot event-dot"></i>Approved Events</span><span><i class="calendar-legend-dot pending-dot"></i>Pending Requests</span></div>
                </div>
                <aside class="calendar-event-detail" aria-live="polite">
                    <p class="calendar-detail-eyebrow">SELECTED DATE</p>
                    <h3 data-selected-date></h3>
                    <p class="calendar-load-error" data-calendar-error role="alert" hidden></p>
                    <div data-selected-events></div>
                </aside>
            </div>
        </section>
    </div>

    <script type="application/json" id="dashboard-calendar-data">{!! json_encode($calendarEvents, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!}</script>
    @push('scripts')
        <script src="{{ asset('js/admin-dashboard.js') }}" defer></script>
    @endpush
@endsection
