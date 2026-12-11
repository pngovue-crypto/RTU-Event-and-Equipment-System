@extends('admin.layout')
@section('title', 'Approved Events')
@section('content')
<div class="page-heading">
    <div><h2>Approved Events</h2><p>Published events approved through the existing MISO workflow.</p></div>
    <div class="approved-events-heading-actions">
        <button class="button-secondary" type="button" data-event-history-open data-history-url="{{ route('admin.approved-events.history') }}">History</button>
        <button class="button-primary" type="button" data-admin-report-open
            data-report-url="{{ route('admin.event-request-reports.data') }}"
            data-export-url="{{ route('admin.event-request-reports.export') }}">Event Report</button>
    </div>
</div>
<div class="stats-grid approved-events-stats" aria-label="Event status summary">
    <article class="stat-card approved-event-stat">
        <span class="stat-card-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M8 2v4m8-4v4M3 10h18M5 4h14a2 2 0 0 1 2 2v14H3V6a2 2 0 0 1 2-2Zm4 11 2 2 5-5"/></svg></span>
        <span class="stat-card-copy"><small>Approved Events</small><strong>{{ number_format($eventStats['approved']) }}</strong><span>Published and confirmed</span></span>
    </article>
    <article class="stat-card pending-event-stat">
        <span class="stat-card-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg></span>
        <span class="stat-card-copy"><small>Pending Requests</small><strong>{{ number_format($eventStats['pending']) }}</strong><span>Awaiting MISO review</span></span>
    </article>
    <article class="stat-card upcoming-event-stat">
        <span class="stat-card-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 5h16M4 12h16M4 19h16M8 5v0m0 7v0m0 7v0"/></svg></span>
        <span class="stat-card-copy"><small>Upcoming · 7 Days</small><strong>{{ number_format($eventStats['upcoming']) }}</strong><span>Approved events starting soon</span></span>
    </article>
</div>
<form class="approved-events-search" method="GET" action="{{ route('admin.approved-events') }}" role="search">
    <label class="management-search">
        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></svg>
        <input type="search" name="search" value="{{ $search }}" maxlength="150" placeholder="Search events, departments, or venues" aria-label="Search approved events">
    </label>
    <label>Department<select name="department"><option value="">All departments</option>@foreach ($departments as $eventDepartment)<option value="{{ $eventDepartment }}" @selected($department === $eventDepartment)>{{ $eventDepartment }}</option>@endforeach</select></label>
    <label>Event Type<select name="category"><option value="">All event types</option>@foreach ($categories as $eventCategory)<option value="{{ $eventCategory }}" @selected($category === $eventCategory)>{{ $eventCategory }}</option>@endforeach</select></label>
    <label>Venue<select name="venue"><option value="">All venues</option>@foreach ($venues as $eventVenue)<option value="{{ $eventVenue }}" @selected($venue === $eventVenue)>{{ $eventVenue }}</option>@endforeach</select></label>
    <button class="button-primary" type="submit">Apply Filters</button>
    @if ($search !== '' || $department !== '' || $category !== '' || $venue !== '')
        <a class="button-secondary" href="{{ route('admin.approved-events') }}">Clear filters</a>
    @endif
</form>
<section class="panel dashboard-events-panel">
    <div class="panel-header dashboard-panel-heading">
        <div><h3>Published Event Schedule</h3><p>{{ $events->total() }} approved {{ \Illuminate\Support\Str::plural('event', $events->total()) }}{{ $search !== '' ? ' matching “'.$search.'”' : '' }}</p></div>
    </div>
    <div class="dashboard-table-wrap"><table class="data-table dashboard-events-table">
        <thead><tr><th>Event ID</th><th>Event Name</th><th>Event Type</th><th>Event Date</th><th>Time In</th><th>Time Out</th><th>Status</th><th>Venue</th></tr></thead>
        <tbody>
        @forelse($events as $event)
            <tr>
                <td data-label="Event ID"><strong>EVT-{{ str_pad($event->id, 4, '0', STR_PAD_LEFT) }}</strong></td>
                <td data-label="Event Name">{{ $event->title }}</td>
                <td data-label="Event Type">{{ $event->category }}</td>
                <td data-label="Event Date">{{ $event->starts_at->format('M j, Y') }}</td>
                <td data-label="Time In">{{ $event->starts_at->format('g:i A') }}</td>
                <td data-label="Time Out">{{ $event->ends_at->format('g:i A') }}</td>
                <td data-label="Status">
                    @if ($event->starts_at->lessThanOrEqualTo(now()) && $event->ends_at->greaterThanOrEqualTo(now()))
                        <span class="badge ongoing">Ongoing</span>
                    @else
                        <span class="badge approved">Approved</span>
                    @endif
                </td>
                <td data-label="Venue">{{ $event->venue }}</td>
            </tr>
        @empty
            <tr><td class="dashboard-empty-cell" colspan="8"><span class="empty-calendar-icon" aria-hidden="true">✓</span><strong>{{ $search !== '' ? 'No matching events' : 'No approved events' }}</strong><small>{{ $search !== '' ? 'Try another event, department, or venue.' : 'Approved and published events will appear here.' }}</small></td></tr>
        @endforelse
        </tbody>
    </table></div>
</section>
<div class="approved-events-pagination">{{ $events->links() }}</div>

<div class="event-workflow-modal approved-event-history-modal" data-event-history-modal data-history-url="{{ route('admin.approved-events.history') }}" hidden aria-hidden="true">
    <section class="event-workflow-dialog approved-event-history-dialog" role="dialog" aria-modal="true" aria-labelledby="approved-event-history-title">
        <header><div><h2 id="approved-event-history-title">Completed Events History</h2><p>Finished events are kept here and no longer appear in the active schedule.</p></div><button type="button" data-event-history-close aria-label="Close event history">&times;</button></header>
        <form class="approved-event-history-filters" data-event-history-filters>
            <label>Search<input type="search" name="search" maxlength="150" placeholder="Event, department, or venue"></label>
            <label>Department<select name="department"><option value="">All departments</option>@foreach ($departments as $eventDepartment)<option value="{{ $eventDepartment }}">{{ $eventDepartment }}</option>@endforeach</select></label>
            <label>Event Type<select name="category"><option value="">All event types</option>@foreach ($categories as $eventCategory)<option value="{{ $eventCategory }}">{{ $eventCategory }}</option>@endforeach</select></label>
            <label>Venue<select name="venue"><option value="">All venues</option>@foreach ($venues as $eventVenue)<option value="{{ $eventVenue }}">{{ $eventVenue }}</option>@endforeach</select></label>
            <button class="button-primary" type="submit">Filter History</button>
        </form>
        <p class="event-history-summary" role="status" aria-live="polite" data-event-history-error></p>
        <div class="approved-event-history-table-wrap">
            <table class="data-table"><thead><tr><th>Event ID</th><th>Event</th><th>Event Type</th><th>Department</th><th>Schedule</th><th>Venue</th></tr></thead>
                <tbody data-event-history-records><tr><td colspan="6">Open history to load completed events.</td></tr></tbody>
            </table>
        </div>
        <div class="approved-event-history-pagination" data-event-history-pagination></div>
    </section>
</div>

<div class="event-workflow-modal" data-admin-report-modal hidden>
    <section class="event-workflow-dialog approved-event-report-dialog" role="dialog" aria-modal="true" aria-labelledby="admin-event-report-title">
        <header>
            <div><h2 id="admin-event-report-title">Event Request Report</h2><p>Review approved and rejected department requests.</p></div>
            <button type="button" aria-label="Close event report" data-admin-report-close>&times;</button>
        </header>
        <form class="event-report-filters" data-admin-report-filters>
            <label>Period
                <select name="period"><option value="daily" selected>Daily</option><option value="weekly">Weekly</option><option value="monthly">Monthly</option><option value="yearly">Yearly</option></select>
            </label>
            <label>Search<input type="search" name="q" maxlength="100" placeholder="Event, requester, department, or venue"></label>
            <label>Status
                <select name="status"><option value="">All decisions</option><option value="approved">Approved</option><option value="rejected">Rejected</option></select>
            </label>
            <label>From<input type="date" name="from_date"></label>
            <label>To<input type="date" name="to_date"></label>
            <button class="button-primary" type="submit">Apply</button>
        </form>
        <div class="event-report-stats">
            <span>Approved <strong data-admin-report-approved>0</strong></span>
            <span>Rejected <strong data-admin-report-rejected>0</strong></span>
            <button class="event-report-chart-toggle" type="button" aria-label="Show report graphs" aria-expanded="false" aria-controls="admin-event-report-charts" data-report-charts-toggle>
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 19V5m0 14h17M8 16v-5m5 5V7m5 9v-8"/></svg>
            </button>
        </div>
        <p class="event-history-error" role="status" aria-live="polite" data-admin-report-error></p>
        <div class="approved-event-report-table-wrap">
            <section class="event-report-comparison" aria-label="Request comparison">
                <article class="event-report-comparison-card">
                    <small data-report-current-label>Today</small>
                    <strong data-report-current-count>0</strong>
                    <span>Requests received</span>
                </article>
                <article class="event-report-comparison-card previous">
                    <small data-report-previous-label>Yesterday</small>
                    <strong data-report-previous-count>0</strong>
                    <span data-report-change>No change from the previous period</span>
                </article>
            </section>
            <section class="event-report-charts" id="admin-event-report-charts" data-report-charts hidden aria-label="Event request graphs">
                <h3>Event Request Insights</h3>
                <div class="event-report-chart-grid">
                    <article class="event-report-chart-card"><h4>Decision outcomes</h4><div data-report-decisions></div></article>
                    <article class="event-report-chart-card"><h4>Requests by role</h4><div data-report-roles></div></article>
                    <article class="event-report-chart-card"><h4>Requests by event type</h4><div data-report-event-types></div></article>
                </div>
            </section>
            <table class="data-table">
                <thead><tr><th>Event ID</th><th>Event Name</th><th>Type</th><th>Department</th><th>Requester</th><th>Status</th><th>Venue</th><th>Schedule</th><th>Decision Date</th></tr></thead>
                <tbody data-admin-report-records><tr><td colspan="9">Loading report…</td></tr></tbody>
            </table>
        </div>
        <footer class="event-report-actions">
            <button class="button-secondary" type="button" data-admin-report-print>Print Report</button>
            <button class="button-primary" type="button" data-admin-report-export>Save CSV</button>
        </footer>
    </section>
</div>
@push('scripts')
    <script src="{{ asset('js/admin-approved-events.js') }}" defer></script>
    <script src="{{ asset('js/event-report-charts.js') }}" defer></script>
    <script src="{{ asset('js/admin-event-reports.js') }}" defer></script>
@endpush
@endsection
