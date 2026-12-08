@extends('admin.layout')
@section('title', 'Approved Events')
@section('content')
<div class="page-heading"><div><h2>Approved Events</h2><p>Published events approved through the existing MISO workflow.</p></div><a class="button-primary" href="{{ route('admin.event-request-reports') }}">Event Report</a></div>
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
<form class="approved-events-search" method="GET" action="{{ route('admin.approved-events') }}" role="search" data-live-search>
    <label class="management-search">
        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></svg>
        <input type="search" name="search" value="{{ $search }}" maxlength="150" placeholder="Search events, departments, or venues" aria-label="Search approved events" data-live-search-input>
    </label>
    @if ($search !== '')
        <a class="button-secondary" href="{{ route('admin.approved-events') }}">Clear search</a>
    @endif
</form>
<section class="panel dashboard-events-panel">
    <div class="panel-header dashboard-panel-heading">
        <div><h3>Published Event Schedule</h3><p>{{ $events->total() }} approved {{ \Illuminate\Support\Str::plural('event', $events->total()) }}{{ $search !== '' ? ' matching “'.$search.'”' : '' }}</p></div>
    </div>
    <div class="dashboard-table-wrap"><table class="data-table dashboard-events-table">
        <thead><tr><th>Event ID</th><th>Event Type</th><th>Event Date</th><th>Time In</th><th>Time Out</th><th>Status</th><th>Venue</th></tr></thead>
        <tbody>
        @forelse($events as $event)
            <tr>
                <td data-label="Event ID"><strong>EVT-{{ str_pad($event->id, 4, '0', STR_PAD_LEFT) }}</strong><br><small>{{ $event->title }}</small></td>
                <td data-label="Event Type">{{ $event->category }}</td>
                <td data-label="Event Date">{{ $event->starts_at->format('M j, Y') }}</td>
                <td data-label="Time In">{{ $event->starts_at->format('g:i A') }}</td>
                <td data-label="Time Out">{{ $event->ends_at->format('g:i A') }}</td>
                <td data-label="Status"><span class="badge approved">Approved</span></td>
                <td data-label="Venue">{{ $event->venue }}</td>
            </tr>
        @empty
            <tr><td class="dashboard-empty-cell" colspan="7"><span class="empty-calendar-icon" aria-hidden="true">✓</span><strong>{{ $search !== '' ? 'No matching events' : 'No approved events' }}</strong><small>{{ $search !== '' ? 'Try another event, department, or venue.' : 'Approved and published events will appear here.' }}</small></td></tr>
        @endforelse
        </tbody>
    </table></div>
</section>
<div class="approved-events-pagination">{{ $events->links() }}</div>
@endsection
