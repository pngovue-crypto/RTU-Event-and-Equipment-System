@extends('admin.layout')

@section('title', 'Event Requests')

@section('content')
<div class="event-workflow-page">
    <div class="page-heading">
        <div>
            <h2>Event Requests</h2>
            <p>Review and decide on department event reservations.</p>
        </div>
        <div class="event-workflow-actions">
            <button class="button-primary" type="button" data-report-open
                data-report-url="{{ route('staff.event-reports.data') }}"
                data-export-url="{{ route('staff.event-reports.export') }}">View Reports</button>
        </div>
    </div>

    @if (session('status'))
        <div class="alert-success" role="status">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert-error" role="alert">{{ $errors->first() }}</div>
    @endif

    <div class="management-toolbar">
        <form class="management-filters event-request-search" method="GET" action="{{ route('staff.events') }}" data-live-search>
            <label class="management-search">
                <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></svg>
                <input type="search" name="search" value="{{ $search }}" placeholder="Search events by title, ID, requester, department, or venue..." aria-label="Search event requests" data-live-search-input>
            </label>
            <label class="event-request-filter">
                Role
                <select name="requester_role" aria-label="Filter by requester role">
                    <option value="">All roles</option>
                    @foreach ($requesterRoles as $role)
                        <option value="{{ $role }}" @selected($requesterRole === $role)>{{ $role }}</option>
                    @endforeach
                </select>
            </label>
            <label class="event-request-filter">
                Department
                <select name="department" aria-label="Filter by department">
                    <option value="">All departments</option>
                    @foreach ($departments as $departmentOption)
                        <option value="{{ $departmentOption }}" @selected($department === $departmentOption)>{{ $departmentOption }}</option>
                    @endforeach
                </select>
            </label>
            @if ($search !== '' || $requesterRole !== '' || $department !== '')
                <a class="button-secondary" href="{{ route('staff.events') }}">Clear filters</a>
            @endif
        </form>
    </div>

    <section class="panel event-request-panel">
        <div class="event-request-table-wrap">
            <table class="data-table">
                <thead>
                <tr><th>Event ID</th><th>Event Name</th><th>Description</th><th>Expected Participants</th><th>Equipment Requirements</th><th>Request Remarks</th><th>Supporting Documents</th><th>Requester</th><th>Department</th><th>Event Type</th><th>Schedule</th><th>Venue</th><th>Status</th><th>Actions</th></tr>
                </thead>
                <tbody>
                @forelse ($requests as $eventRequest)
                    <tr>
                        <td data-label="Event ID">EVT-{{ str_pad($eventRequest->id, 3, '0', STR_PAD_LEFT) }}</td>
                        <td data-label="Event Name"><strong>{{ $eventRequest->title }}</strong></td>
                        <td data-label="Description">
                            <button class="event-view-button" type="button" data-description-open data-event-name="{{ $eventRequest->title }}" data-event-description="{{ $eventRequest->description }}">View description</button>
                        </td>
                        <td data-label="Expected Participants">{{ $eventRequest->expected_participants ?: '—' }}</td>
                        <td data-label="Equipment Requirements">{{ filled($eventRequest->equipment_requirements) ? implode(', ', $eventRequest->equipment_requirements) : '—' }}</td>
                        <td data-label="Request Remarks">{{ $eventRequest->requester_remarks ?: '—' }}</td>
                        <td data-label="Supporting Documents">
                            @foreach ($eventRequest->supporting_files ?? [] as $documentIndex => $document)
                                <div class="event-document-row">
                                    <span>{{ $document['name'] }}</span>
                                    <button
                                        class="event-view-button"
                                        type="button"
                                        data-document-open
                                        data-document-name="{{ $document['name'] }}"
                                        data-preview-url="{{ route('staff.events.documents.preview', ['eventRequest' => $eventRequest, 'documentIndex' => $documentIndex]) }}"
                                        data-download-url="{{ route('staff.events.documents.download', ['eventRequest' => $eventRequest, 'documentIndex' => $documentIndex]) }}"
                                    >View</button>
                                </div>
                            @endforeach
                            @if (empty($eventRequest->supporting_files))
                                <span>—</span>
                            @endif
                        </td>
                        <td data-label="Requester">{{ $eventRequest->user?->name ?? 'Unknown' }}</td>
                        <td data-label="Department">{{ $eventRequest->department }}</td>
                        <td data-label="Event Type">{{ $eventRequest->category }}</td>
                        <td data-label="Schedule">{{ $eventRequest->starts_at->format('M j, Y g:i A') }}<br>to {{ $eventRequest->ends_at->format('M j, Y g:i A') }}</td>
                        <td data-label="Venue">{{ $eventRequest->venue }}</td>
                        <td data-label="Status"><span class="badge {{ $eventRequest->status }}">{{ ucfirst($eventRequest->status) }}</span></td>
                        <td class="actions" data-label="Actions">
                            @if ($eventRequest->status === 'pending')
                                <div class="event-decision-actions">
                                    <form method="POST" action="{{ route('staff.events.approve', $eventRequest) }}">
                                        @csrf
                                        <button class="event-icon-action is-approve" type="submit" aria-label="Approve event request" title="Approve request">
                                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m5 12 4 4L19 6"/></svg>
                                        </button>
                                    </form>
                                    <button
                                        class="event-icon-action is-reject"
                                        type="button"
                                        aria-label="Reject event request"
                                        title="Reject request"
                                        data-reject-open
                                        data-reject-url="{{ route('staff.events.reject', $eventRequest) }}"
                                        data-request-id="{{ $eventRequest->id }}"
                                        data-event-id="EVT-{{ str_pad($eventRequest->id, 3, '0', STR_PAD_LEFT) }}"
                                    >
                                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg>
                                    </button>
                                </div>
                            @else
                                <span>{{ $eventRequest->remarks ?: 'No additional notes.' }}</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td class="dashboard-empty-cell" colspan="14">No event requests yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="event-request-pagination">{{ $requests->links() }}</div>
    </section>
</div>

<div class="event-workflow-modal" data-description-modal hidden>
    <section class="event-workflow-dialog event-description-dialog" role="dialog" aria-modal="true" aria-labelledby="event-description-title">
        <header>
            <div><h2 id="event-description-title" data-description-title>Event Description</h2><p>Details submitted by the department requester.</p></div>
            <button type="button" aria-label="Close event description" data-description-close>&times;</button>
        </header>
        <div class="event-description-content" data-description-content></div>
    </section>
</div>

<div class="event-workflow-modal" data-document-modal hidden>
    <section class="event-workflow-dialog event-document-dialog" role="dialog" aria-modal="true" aria-labelledby="event-document-title">
        <header>
            <div><h2 id="event-document-title" data-document-title>Supporting Document</h2><p>Private file preview for MISO review.</p></div>
            <button type="button" aria-label="Close document preview" data-document-close>&times;</button>
        </header>
        <iframe title="Supporting document preview" class="event-document-frame" data-document-frame src="about:blank"></iframe>
        <footer class="event-document-actions">
            <a class="button-primary" href="#" data-document-download>Download</a>
            <button class="button-secondary" type="button" data-document-close>Close</button>
        </footer>
    </section>
</div>

<div class="event-workflow-modal" data-rejection-modal @if (old('reject_event_request_id')) @else hidden @endif>
    <section class="event-workflow-dialog event-rejection-dialog" role="dialog" aria-modal="true" aria-labelledby="event-rejection-title">
        <header>
            <div><h2 id="event-rejection-title" data-rejection-title>Reject Event Request</h2><p>Choose the reason that will be sent to the requester.</p></div>
            <button type="button" aria-label="Close rejection form" data-rejection-close>&times;</button>
        </header>
        <form
            method="POST"
            action="{{ old('reject_event_request_id') ? route('staff.events.reject', ['eventRequest' => old('reject_event_request_id')]) : '#' }}"
            class="event-rejection-form"
            data-rejection-form
        >
            @csrf
            <input type="hidden" name="reject_event_request_id" value="{{ old('reject_event_request_id') }}" data-rejection-request-id>
            <label>Rejection reason *
                <select name="reason" required aria-label="Rejection reason" data-rejection-reason>
                    <option value="">Choose rejection reason</option>
                    <option @selected(old('reason') === 'Schedule conflict')>Schedule conflict</option>
                    <option @selected(old('reason') === 'Venue unavailable')>Venue unavailable</option>
                    <option @selected(old('reason') === 'Incomplete event details')>Incomplete event details</option>
                    <option @selected(old('reason') === 'Event requirements need revision')>Event requirements need revision</option>
                    <option @selected(old('reason') === 'Other')>Other</option>
                </select>
            </label>
            <label data-other-reason-label @if (old('reason') !== 'Other') hidden @endif>Describe the reason *
                <input type="text" name="other_reason" maxlength="1000" minlength="3" placeholder="Please describe the reason" value="{{ old('other_reason') }}" data-other-reason @required(old('reason') === 'Other')>
            </label>
            <label>Additional guidance
                <textarea name="remarks" maxlength="1000" placeholder="Optional details for the requester">{{ old('remarks') }}</textarea>
            </label>
            <footer class="event-rejection-actions">
                <button class="button-secondary" type="button" data-rejection-close>Cancel</button>
                <button class="button-primary" type="submit">Reject Request</button>
            </footer>
        </form>
    </section>
</div>

<div class="event-workflow-modal" data-report-modal hidden>
    <section class="event-workflow-dialog event-report-dialog" role="dialog" aria-modal="true" aria-labelledby="event-report-title">
        <header>
            <div><h2 id="event-report-title">MISO Event Performance</h2><p>Requesters and event schedules for the decisions made by your account.</p></div>
            <button type="button" aria-label="Close reports" data-report-close>&times;</button>
        </header>
        <form class="event-report-filters" data-report-filters>
            <label>Period
                <select name="period">
                    <option value="daily">Daily</option><option value="weekly" selected>Weekly</option><option value="monthly">Monthly</option><option value="yearly">Yearly</option>
                </select>
            </label>
            <label>Search<input type="search" name="q" placeholder="Event, requester, or role"></label>
            <label>From<input type="date" name="from_date"></label>
            <label>To<input type="date" name="to_date"></label>
            <button class="button-primary" type="submit">Apply</button>
        </form>
        <div class="event-report-stats">
            <span>Approved <strong data-report-approved>0</strong></span>
            <span>Rejected <strong data-report-rejected>0</strong></span>
        </div>
        <p class="event-history-error" role="status" data-report-error></p>
        <div class="event-history-table-wrap">
            <table class="data-table">
                <thead><tr><th>Requester ID</th><th>Requester Name</th><th>Role</th><th>Event Type</th><th>Event</th><th>Status</th><th>Event Date</th><th>Time In</th><th>Time Out</th></tr></thead>
                <tbody data-report-records><tr><td colspan="9">Choose a period to load the report.</td></tr></tbody>
            </table>
        </div>
        <footer class="event-report-actions">
            <button class="button-secondary" type="button" data-report-print>Print Report</button>
            <button class="button-primary" type="button" data-report-export>Save CSV</button>
        </footer>
    </section>
</div>
@push('scripts')
    <script src="{{ asset('js/staff-event-requests.js') }}" defer></script>
@endpush
@endsection
