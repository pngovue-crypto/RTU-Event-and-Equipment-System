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
            <button class="button-secondary" type="button" data-staff-event-history-open>History</button>
            <button class="button-primary" type="button" data-report-open
                data-report-url="{{ route('staff.event-reports.data') }}"
                data-export-url="{{ route('staff.event-reports.export') }}">View Reports</button>
        </div>
    </div>

    <div class="staff-event-queue-switcher" role="tablist" aria-label="Event request queues" data-initial-queue="{{ $selectedEventQueue }}">
        <button type="button" role="tab" id="staff-event-pending-tab" aria-controls="staff-event-pending-panel" aria-selected="{{ $selectedEventQueue === 'pending' ? 'true' : 'false' }}" class="{{ $selectedEventQueue === 'pending' ? 'is-active' : '' }}" data-staff-event-queue-switch="pending">Pending Requests</button>
        <button type="button" role="tab" id="staff-event-approved-tab" aria-controls="staff-event-approved-panel" aria-selected="{{ $selectedEventQueue === 'approved' ? 'true' : 'false' }}" class="{{ $selectedEventQueue === 'approved' ? 'is-active' : '' }}" data-staff-event-queue-switch="approved">Approved Events</button>
    </div>

    @if ($errors->any())
        <div class="alert-error" role="alert">{{ $errors->first() }}</div>
    @endif
    @if (session('toast'))
        <div class="alert-success" role="status">{{ session('toast') }}</div>
    @endif

    <section class="staff-event-queue-panel {{ $selectedEventQueue === 'pending' ? 'is-active' : '' }}" id="staff-event-pending-panel" role="tabpanel" aria-labelledby="staff-event-pending-tab" data-staff-event-queue-panel="pending" @if ($selectedEventQueue !== 'pending') hidden @endif>
    <div class="management-toolbar">
        <form class="management-filters event-request-search" method="GET" action="{{ route('staff.events') }}" data-live-search>
            <input type="hidden" name="event_queue" value="pending">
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
            <table class="data-table event-request-list-table">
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
                                    <form method="POST" action="{{ route('staff.events.approve', $eventRequest) }}" data-approval-row-form>
                                        @csrf
                                        <button class="event-icon-action is-approve" type="submit" aria-label="Approve event request" title="Approve request"
                                            data-approval-open
                                            data-approval-url="{{ route('staff.events.approve', $eventRequest) }}"
                                            data-event-id="EVT-{{ str_pad($eventRequest->id, 3, '0', STR_PAD_LEFT) }}"
                                            data-event-name="{{ $eventRequest->title }}">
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
                    <tr><td class="dashboard-empty-cell" colspan="14">No pending event requests.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="event-request-pagination">{{ $requests->links() }}</div>
    </section>
    </section>

    <section class="staff-event-queue-panel {{ $selectedEventQueue === 'approved' ? 'is-active' : '' }}" id="staff-event-approved-panel" role="tabpanel" aria-labelledby="staff-event-approved-tab" data-staff-event-queue-panel="approved" @if ($selectedEventQueue !== 'approved') hidden @endif>
        <form class="staff-approved-event-filters" method="GET" action="{{ route('staff.events') }}">
            <input type="hidden" name="event_queue" value="approved">
            <label class="management-search">
                <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></svg>
                <input type="search" name="approved_search" value="{{ $approvedSearch }}" maxlength="100" placeholder="Search events, departments, or venues" aria-label="Search approved events">
            </label>
            <label>Department
                <select name="approved_department"><option value="">All departments</option>@foreach ($approvedDepartments as $departmentOption)<option value="{{ $departmentOption }}" @selected($approvedDepartment === $departmentOption)>{{ $departmentOption }}</option>@endforeach</select>
            </label>
            <label>Event Type
                <select name="approved_category"><option value="">All event types</option>@foreach ($approvedCategories as $categoryOption)<option value="{{ $categoryOption }}" @selected($approvedCategory === $categoryOption)>{{ $categoryOption }}</option>@endforeach</select>
            </label>
            <label>Venue
                <select name="approved_venue"><option value="">All venues</option>@foreach ($approvedVenues as $venueOption)<option value="{{ $venueOption }}" @selected($approvedVenue === $venueOption)>{{ $venueOption }}</option>@endforeach</select>
            </label>
            <button class="button-primary" type="submit">Apply Filters</button>
            @if ($approvedSearch !== '' || $approvedDepartment !== '' || $approvedCategory !== '' || $approvedVenue !== '')
                <a class="button-secondary" href="{{ route('staff.events', ['event_queue' => 'approved']) }}">Clear filters</a>
            @endif
        </form>
        <section class="panel event-request-panel">
            <div class="event-request-table-wrap">
                <table class="data-table staff-approved-event-table">
                    <thead><tr><th>Event ID</th><th>Event Name</th><th>Event Type</th><th>Department</th><th>Event Date</th><th>Time</th><th>Venue</th><th>Status</th><th>Actions</th></tr></thead>
                    <tbody>
                    @forelse ($approvedEvents as $event)
                        <tr>
                            <td>EVT-{{ str_pad((string) $event->id, 4, '0', STR_PAD_LEFT) }}</td>
                            <td><strong>{{ $event->title }}</strong></td>
                            <td>{{ $event->category }}</td>
                            <td>{{ $event->organizing_department }}</td>
                            <td>{{ $event->starts_at->format('M j, Y') }}</td>
                            <td>{{ $event->starts_at->format('g:i A') }} – {{ $event->ends_at->format('g:i A') }}</td>
                            <td>{{ $event->venue }}</td>
                            <td>
                                @if ($event->starts_at->lessThanOrEqualTo(now()) && $event->ends_at->greaterThanOrEqualTo(now()))
                                    <span class="badge ongoing">Ongoing</span>
                                @else
                                    <span class="badge approved">Approved</span>
                                @endif
                            </td>
                            <td>
                                <button class="event-icon-action staff-event-notify-icon" type="button" data-staff-event-notify-open data-notify-action="{{ route('staff.events.notify-department-users', $event) }}" data-event-name="{{ $event->title }}" aria-label="Notify all department users about {{ $event->title }}" title="Notify all department users">
                                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"/><path d="M10 21h4"/></svg>
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr><td class="dashboard-empty-cell" colspan="9">No active approved events. Finished events are available in History.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <div class="event-request-pagination">{{ $approvedEvents->links() }}</div>
        </section>
    </section>
</div>

<div class="event-workflow-modal staff-event-history-modal" data-staff-event-history-modal data-history-url="{{ route('staff.events.history') }}" hidden aria-hidden="true">
    <section class="event-workflow-dialog staff-event-history-dialog" role="dialog" aria-modal="true" aria-labelledby="staff-event-history-title">
        <header><div><h2 id="staff-event-history-title">Completed Events History</h2>        <p>Events you approved are listed here once they finish.</p></div><button type="button" data-staff-event-history-close aria-label="Close event history">&times;</button></header>
        <form class="staff-event-history-filters" data-staff-event-history-filters><label>Search<input type="search" name="search" maxlength="150" placeholder="Event, department, or venue"></label><button class="button-primary" type="submit">Search</button></form>
        <p class="event-history-summary" role="status" aria-live="polite" data-staff-event-history-error></p>
        <div class="event-history-table-wrap"><table class="data-table"><thead><tr><th>Event ID</th><th>Event Name</th><th>Department</th><th>Event Type</th><th>Schedule</th><th>Venue</th></tr></thead><tbody data-staff-event-history-records><tr><td colspan="6">Open history to load completed events.</td></tr></tbody></table></div>
        <div class="staff-event-history-pagination" data-staff-event-history-pagination></div>
    </section>
</div>

<div class="event-workflow-modal staff-event-notify-modal" data-staff-event-notify-modal hidden aria-hidden="true">
    <section class="event-workflow-dialog" role="dialog" aria-modal="true" aria-labelledby="staff-event-notify-title">
        <header><div><p class="dashboard-eyebrow">EVENT ANNOUNCEMENT</p><h2 id="staff-event-notify-title">Notify all department users?</h2><p data-staff-event-notify-copy></p></div><button type="button" data-staff-event-notify-close aria-label="Close">&times;</button></header>
        <p class="event-approval-message">Active department users will receive a system notification and an email.</p>
        <form method="POST" action="" data-staff-event-notify-form class="event-approval-actions">@csrf<button class="button-secondary" type="button" data-staff-event-notify-close>Cancel</button><button class="button-primary" type="submit">Confirm and notify</button></form>
    </section>
</div>

<div class="event-workflow-modal" data-approval-modal hidden>
    <section class="event-workflow-dialog event-approval-dialog" role="dialog" aria-modal="true" aria-labelledby="event-approval-title">
        <header>
            <div><h2 id="event-approval-title">Confirm Event Approval</h2><p>Review this decision before notifying the department.</p></div>
            <button type="button" aria-label="Close approval confirmation" data-approval-close>&times;</button>
        </header>
        <div class="event-approval-summary">
            <span class="event-approval-check" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m5 12 4 4L19 6"/></svg></span>
            <div><span class="event-approval-status">APPROVED</span><strong data-approval-event-name></strong><small data-approval-event-id></small></div>
        </div>
        <p class="event-approval-message">This event will be added to the approved schedule, and the requester will receive an email update.</p>
        <form method="POST" action="#" class="event-approval-actions" data-approval-form>
            @csrf
            <button class="button-secondary" type="button" data-approval-close>Cancel</button>
            <button class="button-primary event-approval-confirm" type="submit">Confirm Approval</button>
        </form>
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
            <div><h2 id="event-report-title">MISO Event Performance</h2><p>Decisions are grouped by processing date. Choose a wider period to revisit earlier approvals.</p></div>
            <button type="button" aria-label="Close reports" data-report-close>&times;</button>
        </header>
        <form class="event-report-filters" data-report-filters>
            <label>Period
                <select name="period">
                    <option value="daily" selected>Daily</option><option value="weekly">Weekly</option><option value="monthly">Monthly</option><option value="yearly">Yearly</option>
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
            <button class="event-report-chart-toggle" type="button" aria-label="Show report graphs" aria-expanded="false" aria-controls="staff-event-report-charts" data-report-charts-toggle>
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 19V5m0 14h17M8 16v-5m5 5V7m5 9v-8"/></svg>
            </button>
        </div>
        <p class="event-history-error" role="status" data-report-error></p>
        <div class="event-history-table-wrap">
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
            <section class="event-report-charts" id="staff-event-report-charts" data-report-charts hidden aria-label="Event request graphs">
                <h3>Event Request Insights</h3>
                <div class="event-report-chart-grid">
                    <article class="event-report-chart-card"><h4>Decision outcomes</h4><div data-report-decisions></div></article>
                    <article class="event-report-chart-card"><h4>Requests by role</h4><div data-report-roles></div></article>
                    <article class="event-report-chart-card"><h4>Requests by event type</h4><div data-report-event-types></div></article>
                </div>
            </section>
            <table class="data-table">
                <thead><tr><th>Requester ID</th><th>Requester Name</th><th>Role</th><th>MISO Staff Details</th><th>Event Type</th><th>Event</th><th>Status</th><th>Event Date</th><th>Time In</th><th>Time Out</th></tr></thead>
                <tbody data-report-records><tr><td colspan="10">Choose a period to load the report.</td></tr></tbody>
            </table>
        </div>
        <footer class="event-report-actions">
            <button class="button-secondary" type="button" data-report-print>Print Report</button>
            <button class="button-primary" type="button" data-report-export>Save CSV</button>
        </footer>
    </section>
</div>
@push('scripts')
    <script src="{{ asset('js/event-report-charts.js') }}" defer></script>
    <script src="{{ asset('js/staff-event-requests.js') }}" defer></script>
@endpush
@endsection
