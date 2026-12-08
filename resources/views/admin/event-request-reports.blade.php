@extends('admin.layout')

@section('title', 'Event Report')

@section('content')
<div class="page-heading">
    <div><h2>Event Report</h2><p>Review event requests approved or rejected by MISO staff.</p></div>
    <a class="button-secondary" href="{{ route('admin.dashboard') }}">Back to Dashboard</a>
</div>

<section class="panel">
    <form class="toolbar event-admin-report-filters" method="GET" action="{{ route('admin.event-request-reports') }}">
        <input class="search-input" type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Search events, departments, requesters, or approvers">
        <select name="status" aria-label="Filter by decision">
            <option value="">All decisions</option>
            <option value="approved" @selected(($filters['status'] ?? '') === 'approved')>Approved</option>
            <option value="rejected" @selected(($filters['status'] ?? '') === 'rejected')>Rejected</option>
        </select>
        <label>From <input type="date" name="from_date" value="{{ $filters['from_date'] ?? '' }}"></label>
        <label>To <input type="date" name="to_date" value="{{ $filters['to_date'] ?? '' }}"></label>
        <button class="button-primary" type="submit">Filter</button>
        <a class="button-secondary" href="{{ route('admin.event-request-reports.export', request()->query()) }}">Save CSV</a>
    </form>

    @if ($errors->any())
        <div class="alert-error" role="alert">{{ $errors->first() }}</div>
    @endif
    <div class="event-request-table-wrap">
        <table class="data-table">
            <thead>
            <tr><th>Reference</th><th>Event</th><th>Requester</th><th>Approver</th><th>Department</th><th>Status / Reason</th><th>Venue &amp; Schedule</th><th>Requested</th><th>Processed</th></tr>
            </thead>
            <tbody>
            @forelse ($requests as $eventRequest)
                <tr>
                    <td data-label="Reference">EVT-{{ str_pad($eventRequest->id, 3, '0', STR_PAD_LEFT) }}</td>
                    <td data-label="Event"><strong>{{ $eventRequest->title }}</strong><br><small>{{ $eventRequest->category }}</small></td>
                    <td data-label="Requester">{{ $eventRequest->user?->name ?? 'Unknown' }}</td>
                    <td data-label="Approver">{{ $eventRequest->processor?->name ?? 'Unknown' }}</td>
                    <td data-label="Department">{{ $eventRequest->department }}</td>
                    <td data-label="Status / Reason"><span class="badge {{ $eventRequest->status }}">{{ ucfirst($eventRequest->status) }}</span><br>{{ $eventRequest->remarks ?: '—' }}</td>
                    <td data-label="Venue & Schedule">{{ $eventRequest->venue }}<br>{{ $eventRequest->starts_at->format('M j, Y g:i A') }} – {{ $eventRequest->ends_at->format('g:i A') }}</td>
                    <td data-label="Requested">{{ $eventRequest->created_at->format('M j, Y g:i A') }}</td>
                    <td data-label="Processed">{{ $eventRequest->processed_at?->format('M j, Y g:i A') ?? '—' }}</td>
                </tr>
            @empty
                <tr><td class="dashboard-empty-cell" colspan="9">No processed event requests match these filters.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="event-request-pagination">{{ $requests->links() }}</div>
</section>
@endsection
