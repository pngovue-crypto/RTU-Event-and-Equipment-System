@extends('admin.layout')
@section('title', 'Equipment Requests')
@section('content')
<div class="page-heading equipment-requests-heading">
    <div><p class="dashboard-eyebrow">MISO · BORROWING OPERATIONS</p><h2>Equipment Requests</h2><p>Review new requests, manage scheduled pickup windows, and accept department returns.</p></div>
    <div class="equipment-requests-heading-actions">
        @if (auth()->user()->hasRole('staff'))
            <button class="button-secondary equipment-schedule-open" type="button" data-equipment-schedule-open aria-label="View equipment reservation dates" title="View reservation dates">
                <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/><path d="m8 15 2 2 5-5"/></svg>
                <span>View Reservation Dates</span>
            </button>
        @endif
        <button class="button-primary equipment-request-report-open" type="button" data-equipment-request-report-open>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 19V5m0 14h17M8 15l3-4 3 2 5-7"/></svg>
            <span>View Report</span>
        </button>
        <button class="button-warning equipment-return-requests-open" type="button" data-equipment-return-requests-open data-equipment-return-requests-url="{{ route('staff.equipment-return-requests') }}" aria-label="Open equipment return requests" title="Review and process equipment returns">
            <svg class="equipment-return-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 14 4 9l5-5"/><path d="M4 9h10a6 6 0 0 1 0 12h-2"/></svg>
            <span>Return Records</span>
        </button>
    </div>
</div>
@if (session('status'))<div class="alert-success" role="status">{{ session('status') }}</div>@endif
@if ($errors->any())<div class="alert-danger" role="alert">{{ $errors->first() }}</div>@endif

<section class="panel staff-equipment-requests-panel">
    <form class="equipment-staff-filters" method="GET" action="{{ route('staff.equipment-requests') }}" data-equipment-staff-filters>
        <input type="hidden" name="queue" value="{{ $selectedQueue }}" data-equipment-queue-value>
        <label class="management-search"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></svg><input type="search" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Search request, requester, department, or equipment" data-equipment-filter-search></label>
        <label>Category<select name="category"><option value="">All categories</option>@foreach ($categories as $category)<option value="{{ $category }}" @selected(($filters['category'] ?? '') === $category)>{{ $category }}</option>@endforeach</select></label>
        <label>Department<select name="department"><option value="">All departments</option>@foreach ($departments as $department)<option value="{{ $department }}" @selected(($filters['department'] ?? '') === $department)>{{ $department }}</option>@endforeach</select></label>
        <label>Role<select name="role"><option value="">All roles</option>@foreach ($roles as $role)<option value="{{ $role }}" @selected(($filters['role'] ?? '') === $role)>{{ $role }}</option>@endforeach</select></label>
        <label>Status<select name="status" data-equipment-status-filter>
            <option value="" @selected($selectedStatus === '')>All statuses</option>
            <option value="pending" @selected($selectedStatus === 'pending') data-queue-status="pending">Pending approval</option>
            <option value="reserved" @selected($selectedStatus === 'reserved') data-queue-status="active">Reserved</option>
            <option value="borrowed" @selected($selectedStatus === 'borrowed') data-queue-status="active">Borrowed</option>
            <option value="overdue" @selected($selectedStatus === 'overdue') data-queue-status="active">Overdue</option>
            <option value="missed" @selected($selectedStatus === 'missed') data-queue-status="active">Missed pickup</option>
        </select></label>
        @if (filled($filters['search'] ?? null) || filled($filters['category'] ?? null) || filled($filters['department'] ?? null) || filled($filters['role'] ?? null) || filled($selectedStatus))
            <a class="equipment-filter-clear" href="{{ route('staff.equipment-requests') }}">Clear</a>
        @endif
    </form>

    <div class="equipment-request-queue-switcher" role="tablist" aria-label="Equipment request queues">
        <button type="button" role="tab" data-equipment-queue-switch="pending" aria-selected="{{ $selectedQueue === 'pending' ? 'true' : 'false' }}" class="{{ $selectedQueue === 'pending' ? 'is-active' : '' }}">Pending approval</button>
        <button type="button" role="tab" data-equipment-queue-switch="active" aria-selected="{{ $selectedQueue === 'active' ? 'true' : 'false' }}" class="{{ $selectedQueue === 'active' ? 'is-active' : '' }}">Active reservations and borrowings</button>
    </div>

    @foreach ([
        ['title' => 'Pending approvals', 'items' => $requests, 'type' => 'pending', 'empty' => 'No pending equipment requests'],
        ['title' => 'Active reservations and borrowings', 'items' => $activeRequests, 'type' => 'active', 'empty' => 'No active equipment requests'],
    ] as $queue)
        <section class="equipment-request-queue {{ $selectedQueue === $queue['type'] ? 'is-entering' : '' }}" data-equipment-queue-panel="{{ $queue['type'] }}" @if ($selectedQueue !== $queue['type']) hidden @endif>
            <div class="equipment-request-queue-heading">
                <div><h3>{{ $queue['title'] }}</h3><p>{{ $queue['type'] === 'pending' ? 'Approved or rejected requests leave this queue.' : 'Pickup windows, equipment on hand, return approvals, and overdue records.' }}</p></div>
                <span>{{ $queue['items']->total() }} record{{ $queue['items']->total() === 1 ? '' : 's' }}</span>
            </div>
            <div class="management-table-scroll equipment-table-scroll">
                <table class="data-table staff-equipment-request-table">
                    <thead><tr><th>Request ID</th><th>Requester ID</th><th>Requester Name</th><th>Role</th><th>Department</th><th>Equipment</th><th>Qty</th><th>Category</th><th>Status</th><th>Condition</th><th>Purpose</th><th>Schedule / Countdown</th><th>Description</th><th>Actions</th></tr></thead>
                    <tbody>
                    @forelse ($queue['items'] as $equipmentRequest)
                        @php($displayStatus = $equipmentRequest->isOverdue() ? 'overdue' : $equipmentRequest->status)
                        @php($pickupDeadline = $equipmentRequest->pickup_deadline_at ?? $equipmentRequest->starts_at?->copy()->addHour())
                        @php($approvalStart = $equipmentRequest->starts_at ?? $equipmentRequest->needed_on?->copy()->setTime(9, 0))
                        @php($approvalIsLate = $approvalStart?->isPast() ?? false)
                        <tr>
                            <td>BR-{{ str_pad((string) $equipmentRequest->id, 4, '0', STR_PAD_LEFT) }}</td>
                            <td>{{ $equipmentRequest->user?->account_id ?: $equipmentRequest->user?->employee_id ?: '—' }}</td>
                            <td>{{ $equipmentRequest->user?->name ?: 'Unknown requester' }}</td>
                            <td>{{ $equipmentRequest->user?->position ?: $equipmentRequest->user?->user_type ?: ucwords(str_replace('_', ' ', $equipmentRequest->user?->role ?? '')) }}</td>
                            <td>{{ $equipmentRequest->user?->department ?: '—' }}</td>
                            <td><strong>{{ $equipmentRequest->equipment?->name ?: 'Deleted equipment' }}</strong><br><span class="equipment-request-type-badge {{ $equipmentRequest->request_type }}">{{ $equipmentRequest->request_type === 'reserve' ? 'Reservation' : 'Borrow' }}</span></td>
                            <td>{{ $equipmentRequest->quantity }}</td>
                            <td>{{ $equipmentRequest->equipment?->category ?: '—' }}</td>
                            <td><span class="badge {{ $displayStatus }}">{{ ucfirst(str_replace('_', ' ', $displayStatus)) }}</span>@if ($equipmentRequest->return_requested_at)<small class="equipment-return-request-label">Return requested</small>@endif</td>
                            <td>{{ $equipmentRequest->latestReturn?->condition ?: ($equipmentRequest->equipment?->condition ?: '—') }}</td>
                            <td class="equipment-purpose-cell">{{ $equipmentRequest->purpose }}</td>
                            <td>
                                <strong>{{ $equipmentRequest->starts_at?->format('M j, Y') ?: $equipmentRequest->needed_on?->format('M j, Y') }}</strong>
                                <small>{{ $equipmentRequest->starts_at?->format('g:i A') ?: '—' }} – {{ $equipmentRequest->ends_at?->format('g:i A') ?: '—' }}</small>
                                <small>Return: {{ $equipmentRequest->expected_return_at?->format('M j, g:i A') ?: '—' }}</small>
                                @if ($equipmentRequest->status === 'borrowed' && $equipmentRequest->picked_up_at && $equipmentRequest->expected_return_at)
                                    <small class="equipment-return-countdown" data-return-countdown data-deadline="{{ $equipmentRequest->expected_return_at->toIso8601String() }}" aria-live="polite"></small>
                                @endif
                                @if ($equipmentRequest->latestExtension)<small class="equipment-extension-reason">Extension: {{ $equipmentRequest->latestExtension->reason }}</small>@endif
                                @if ($equipmentRequest->schedule_adjustment_note)<small class="equipment-extension-reason">Schedule note: {{ $equipmentRequest->schedule_adjustment_note }}</small>@endif
                            </td>
                            <td class="equipment-request-description-cell">
                                @if ($equipmentRequest->status === 'missed')
                                    <strong>Missed pickup</strong><small>Notice sent · requester may submit a new request</small>
                                @elseif (in_array($equipmentRequest->status, ['reserved', 'borrowed'], true) && $equipmentRequest->picked_up_at === null)
                                    @if ($pickupDeadline?->isPast())
                                        <strong>Pickup window expired</strong><small>Not collected · mark missed and notify the department</small>
                                    @else
                                        <strong>Pickup window</strong><small>Collect from MISO by {{ $pickupDeadline?->format('M j, g:i A') ?: 'the scheduled time' }}</small>
                                    @endif
                                @elseif ($equipmentRequest->status === 'borrowed' && $equipmentRequest->picked_up_at !== null)
                                    <strong>On hand</strong><small>Picked up {{ $equipmentRequest->picked_up_at->format('M j, g:i A') }}</small>
                                    @if ($equipmentRequest->return_requested_at)<small>Return requested · awaiting MISO acceptance</small>@else<small>Waiting for the department to request a return</small>@endif
                                @else
                                    <strong>Awaiting MISO approval</strong><small>The department will be notified after a decision.</small>
                                @endif
                            </td>
                            <td class="equipment-request-action-cell">
                                @if ($queue['type'] === 'pending')
                                    <div class="equipment-request-decision-actions">
                                        @if ($approvalIsLate)
                                            <button class="equipment-decision-icon equipment-approve-icon" type="button" data-late-approval-open data-approval-action="{{ route('staff.equipment-requests.approve', $equipmentRequest) }}" aria-label="Approve late request BR-{{ str_pad((string) $equipmentRequest->id, 4, '0', STR_PAD_LEFT) }}" title="Approve and refresh pickup schedule"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m5 12 4 4L19 6"/></svg></button>
                                        @else
                                            <form method="POST" action="{{ route('staff.equipment-requests.approve', $equipmentRequest) }}">@csrf<button class="equipment-decision-icon equipment-approve-icon" type="submit" aria-label="Approve request BR-{{ str_pad((string) $equipmentRequest->id, 4, '0', STR_PAD_LEFT) }}" title="Approve request"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m5 12 4 4L19 6"/></svg></button></form>
                                        @endif
                                        <button class="equipment-decision-icon equipment-reject-icon" type="button" data-reject-open data-reject-action="{{ route('staff.equipment-requests.reject', $equipmentRequest) }}" aria-label="Reject request BR-{{ str_pad((string) $equipmentRequest->id, 4, '0', STR_PAD_LEFT) }}" title="Reject request"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg></button>
                                    </div>
                                @elseif ($equipmentRequest->status === 'reserved' && $equipmentRequest->pickup_deadline_at === null && $equipmentRequest->starts_at?->isFuture())
                                    <span class="equipment-staff-pickup-deadline">Pickup window begins {{ $equipmentRequest->starts_at?->format('M j, g:i A') ?: 'at the scheduled time' }}</span>
                                @elseif ($equipmentRequest->status === 'missed')
                                    <form method="POST" action="{{ route('staff.equipment-requests.notify-missed', $equipmentRequest) }}" data-confirm-message="Send this missed-pickup notice again by system notification and email?">
                                        @csrf
                                        <button class="equipment-icon-action equipment-resend-missed-icon" type="submit" data-resend-missed-pickup aria-label="Notify department again about missed pickup BR-{{ str_pad((string) $equipmentRequest->id, 4, '0', STR_PAD_LEFT) }}" title="Notify department again">
                                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"/><path d="M10 21h4m-2-13v5m-2.5-2.5h5"/></svg>
                                        </button>
                                    </form>
                                @elseif (in_array($equipmentRequest->status, ['reserved', 'borrowed'], true) && $equipmentRequest->picked_up_at === null)
                                    <div class="equipment-request-action-stack">
                                        <span class="equipment-staff-pickup-deadline">Pickup by {{ $pickupDeadline?->format('M j, g:i A') ?: 'the scheduled time' }}</span>
                                        @if ($pickupDeadline?->isFuture())
                                            <form method="POST" action="{{ route('staff.equipment-requests.handover', $equipmentRequest) }}">@csrf<button class="button-primary equipment-handover-button" type="submit">Confirm pickup</button></form>
                                        @else
                                            <form method="POST" action="{{ route('staff.equipment-requests.no-show', $equipmentRequest) }}" data-confirm-message="Mark this pickup as missed and notify the department by system notice and email?">
                                                @csrf
                                                <button class="equipment-icon-action equipment-no-show-icon" type="submit" data-mark-missed-pickup aria-label="Mark missed and notify department for BR-{{ str_pad((string) $equipmentRequest->id, 4, '0', STR_PAD_LEFT) }}" title="Mark missed and notify department">
                                                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"/><path d="M10 21h4m-2-13v5m-2.5-2.5h5"/></svg>
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                @else
                                    <div class="equipment-request-action-stack">
                                        <div class="equipment-active-actions">
                                            @if (! $equipmentRequest->return_requested_at || $equipmentRequest->isOverdue())
                                                <button class="equipment-icon-action equipment-edit-button equipment-extension-open" type="button"
                                                    data-equipment-extension-open
                                                    data-extension-action="{{ route('staff.equipment-requests.extend', $equipmentRequest) }}"
                                                    data-return-date="{{ $equipmentRequest->expected_return_at?->toDateString() }}"
                                                    data-return-time="{{ $equipmentRequest->expected_return_at?->format('H:i') }}"
                                                    data-return-requested="{{ $equipmentRequest->return_requested_at ? 'true' : 'false' }}"
                                                    data-violation-available="{{ $equipmentRequest->isOverdue() && ! $equipmentRequest->violation_at ? 'true' : 'false' }}"
                                                    data-violation-action="{{ route('staff.equipment-requests.violation', $equipmentRequest) }}"
                                                    aria-label="Edit return schedule for BR-{{ str_pad((string) $equipmentRequest->id, 4, '0', STR_PAD_LEFT) }}"
                                                    title="Edit return schedule">
                                                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m14 5 5 5M4 20l4.3-.9L19 8.4 15.6 5 4.9 15.7 4 20Z"/></svg>
                                                </button>
                                            @endif
                                            @if ($equipmentRequest->return_requested_at)
                                                <button class="equipment-icon-action equipment-done-icon" type="button" data-return-open data-return-action="{{ route('staff.equipment-requests.return', $equipmentRequest) }}" data-return-requested="true" aria-label="Accept return BR-{{ str_pad((string) $equipmentRequest->id, 4, '0', STR_PAD_LEFT) }}" title="Accept return">
                                                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m5 12 4 4L19 6"/></svg>
                                                </button>
                                            @endif
                                        </div>
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td class="management-empty-state" colspan="14"><strong>{{ $queue['empty'] }}</strong><small>{{ $queue['type'] === 'pending' ? 'New department requests will appear here.' : 'Approved pickup windows, missed pickups, and equipment currently on hand will appear here.' }}</small></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <div class="equipment-pagination">{{ $queue['items']->links() }}</div>
        </section>
    @endforeach
</section>

<div class="management-modal equipment-return-requests-modal" data-equipment-return-requests-modal hidden aria-hidden="true">
    <button class="management-modal-backdrop" type="button" data-equipment-return-requests-close aria-label="Close return requests"></button>
    <section class="management-dialog equipment-return-requests-dialog" role="dialog" aria-modal="true" aria-labelledby="equipment-return-requests-title">
        <header class="management-dialog-header">
            <div><p>RETURN OPERATIONS</p><h2 id="equipment-return-requests-title">Return Records</h2><span>Review requested returns, accepted returns, and overdue penalties.</span></div>
            <button class="icon-button" type="button" data-equipment-return-requests-close aria-label="Close">&times;</button>
        </header>
        <form class="equipment-return-request-filters" data-equipment-return-request-filters>
            <label>Search<input type="search" name="search" placeholder="Request, requester, department, or equipment"></label>
            <label>Status<select name="status"><option value="">All statuses</option><option value="return_requested">Return requested</option><option value="overdue">Overdue</option><option value="returned">Returned</option><option value="fee_due">Fee due</option></select></label>
            <label>From<input type="date" name="from"></label>
            <label>To<input type="date" name="to"></label>
            <button class="button-primary" type="submit">Apply</button>
        </form>
        <div class="equipment-return-requests-list" data-equipment-return-requests-list aria-live="polite">
            <p class="equipment-modal-empty">Loading return requests…</p>
        </div>
        <div class="equipment-return-requests-pagination" data-equipment-return-requests-pagination></div>
    </section>
</div>

<div class="event-workflow-modal equipment-penalty-modal" data-equipment-penalty-modal hidden aria-hidden="true">
    <section class="event-workflow-dialog" role="dialog" aria-modal="true" aria-labelledby="equipment-penalty-title">
        <header><div><p class="dashboard-eyebrow">RETURN PENALTY</p><h2 id="equipment-penalty-title">Record equipment penalty</h2><p data-equipment-penalty-details></p><p>The requester will receive an in-system notification and email.</p></div><button type="button" data-equipment-penalty-close aria-label="Close">&times;</button></header>
        <form class="equipment-action-modal-form" method="POST" action="" data-equipment-penalty-form>
            @csrf
            <label>Penalty reason<select name="reason" required><option value="">Select reason</option><option value="Overdue return">Overdue return</option><option value="Damaged or missing equipment">Damaged or missing equipment</option><option value="Late pickup">Late pickup</option><option value="Other">Other</option></select></label>
            <label>Note <span>(optional)</span><textarea name="note" maxlength="1000" rows="3" placeholder="Add details about the penalty"></textarea></label>
            <label>Borrowing suspension<select name="suspension_days"><option value="">No suspension</option><option value="1">1 day</option><option value="3">3 days</option><option value="7">7 days</option></select></label>
            <input type="hidden" name="suspension_until">
            <label>Fee amount <span>(optional)</span><input type="number" name="penalty_fee" min="0" max="999999.99" step="0.01" placeholder="0.00"></label>
            <footer><button class="button-secondary" type="button" data-equipment-penalty-close>Cancel</button><button class="button-warning equipment-return-action-highlight" type="submit">Record penalty</button></footer>
        </form>
    </section>
</div>

<div class="event-workflow-modal equipment-pickup-confirm-modal" data-pickup-confirm-modal hidden aria-hidden="true">
    <section class="event-workflow-dialog" role="dialog" aria-modal="true" aria-labelledby="pickup-confirm-title">
        <header><div><p class="dashboard-eyebrow">PICKUP NOTICE</p><h2 id="pickup-confirm-title">Confirm notification</h2><p data-pickup-confirm-message></p></div><button type="button" data-pickup-confirm-close aria-label="Close">&times;</button></header>
        <footer><button class="button-secondary" type="button" data-pickup-confirm-close>Cancel</button><button class="button-primary" type="button" data-pickup-confirm-submit>Confirm</button></footer>
    </section>
</div>

<div class="event-workflow-modal equipment-late-approval-modal" data-late-approval-modal hidden aria-hidden="true">
    <section class="event-workflow-dialog" role="dialog" aria-modal="true" aria-labelledby="equipment-late-approval-title">
        <header><div><p class="dashboard-eyebrow">LATE APPROVAL</p><h2 id="equipment-late-approval-title">Refresh pickup schedule?</h2><p>The requested pickup time has already passed.</p></div><button type="button" data-action-modal-close aria-label="Close">&times;</button></header>
        <div class="equipment-action-modal-copy"><p>Approving now starts a new one-hour pickup window from the current time and moves the return deadline by the same amount, preserving the original borrowing duration.</p><p>The department user will receive an in-app and email notice. If the new timing does not work, they will be asked to submit a new request.</p></div>
        <form method="POST" action="" data-late-approval-form>@csrf<footer><button class="button-secondary" type="button" data-action-modal-close>Cancel</button><button class="button-primary" type="submit">Confirm and notify</button></footer></form>
    </section>
</div>

<div class="event-workflow-modal equipment-return-modal" data-equipment-return-modal hidden aria-hidden="true">
    <section class="event-workflow-dialog" role="dialog" aria-modal="true" aria-labelledby="equipment-return-modal-title">
        <header><div><p class="dashboard-eyebrow">EQUIPMENT RETURN</p><h2 id="equipment-return-modal-title">Confirm equipment return</h2><p data-return-modal-note>Confirm the item has been returned and record its condition.</p></div><button type="button" data-action-modal-close aria-label="Close">&times;</button></header>
        <form class="equipment-action-modal-form" method="POST" action="" data-equipment-return-form>
            @csrf
            <label>Condition received<select name="condition" required><option value="Good">Good</option><option value="Needs Maintenance">Needs Maintenance</option><option value="Damaged">Damaged</option></select></label>
            <label>MISO inspection note <span>(optional)</span><textarea name="remarks" rows="3" maxlength="1000" placeholder="Add a note about the returned equipment"></textarea></label>
            <footer><button class="button-secondary" type="button" data-action-modal-close>Cancel</button><button class="button-primary" type="submit">Confirm return</button></footer>
        </form>
    </section>
</div>

<div class="event-workflow-modal equipment-violation-modal" data-equipment-violation-modal hidden aria-hidden="true">
    <section class="event-workflow-dialog" role="dialog" aria-modal="true" aria-labelledby="equipment-violation-modal-title">
        <header><div><p class="dashboard-eyebrow">OVERDUE EQUIPMENT</p><h2 id="equipment-violation-modal-title">Record violation</h2><p>Add the reason for the overdue violation.</p></div><button type="button" data-action-modal-close aria-label="Close">&times;</button></header>
        <form class="equipment-action-modal-form" method="POST" action="" data-equipment-violation-form>
            @csrf
            <label>Violation reason<textarea name="reason" minlength="5" maxlength="1000" rows="4" required placeholder="Describe the overdue violation"></textarea></label>
            <footer><button class="button-secondary" type="button" data-action-modal-close>Cancel</button><button class="button-primary" type="submit">Save violation</button></footer>
        </form>
    </section>
</div>

<div class="event-workflow-modal equipment-extension-modal" data-equipment-extension-modal hidden aria-hidden="true">
    <section class="event-workflow-dialog" role="dialog" aria-modal="true" aria-labelledby="equipment-extension-title">
        <header><div><p class="dashboard-eyebrow">RETURN SCHEDULE</p><h2 id="equipment-extension-title">Edit return schedule</h2><p>Update the return deadline and share the reason with the department.</p></div><button type="button" data-equipment-extension-close aria-label="Close">&times;</button></header>
        <form class="equipment-extension-form" method="POST" action="" data-equipment-extension-form>
            @csrf
            <p class="equipment-return-requested-note" data-return-requested-note hidden>The department has already requested this return. The return schedule cannot be changed while it is awaiting acceptance.</p>
            <label data-extension-schedule-field>New return date<input type="date" name="expected_return_on" min="{{ today()->toDateString() }}" required></label>
            <label data-extension-schedule-field>New return time<input type="time" name="expected_return_time" required></label>
            <label data-extension-schedule-field>Reason<textarea name="reason" minlength="5" maxlength="1000" rows="3" required placeholder="Reason shown to department users"></textarea></label>
            <label data-extension-schedule-field>Schedule note <span>(optional)</span><textarea name="schedule_note" minlength="5" maxlength="1000" rows="2" placeholder="Add pickup or timing guidance"></textarea></label>
            <footer><button class="button-secondary" type="button" data-equipment-extension-close>Cancel</button><button class="equipment-icon-action equipment-violation-icon" type="button" data-extension-violation-open aria-label="Mark violation" title="Mark violation" hidden><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3 2.8 19h18.4L12 3Z"/><path d="M12 9v4m0 3h.01"/></svg></button><button class="button-primary" type="submit" data-extension-save>Save extension</button></footer>
        </form>
    </section>
</div>

<div class="event-workflow-modal equipment-rejection-modal" data-equipment-rejection-modal hidden aria-hidden="true">
    <section class="event-workflow-dialog" role="dialog" aria-modal="true" aria-labelledby="equipment-rejection-title">
        <header><div><p class="dashboard-eyebrow">REQUEST DECISION</p><h2 id="equipment-rejection-title">Reject Equipment Request</h2><p>Choose the reason that will be sent to the requester by email.</p></div><button type="button" data-equipment-rejection-close aria-label="Close">&times;</button></header>
        <form class="equipment-rejection-form" method="POST" action="" data-equipment-rejection-form>
            @csrf
            <label>Rejection reason<select name="reason" required><option value="">Select a reason</option>@foreach (\App\Models\EquipmentRequest::REJECTION_REASONS as $reason)<option value="{{ $reason }}">{{ $reason }}</option>@endforeach</select></label>
            <label>Note <span>(optional)</span><textarea name="note" rows="4" maxlength="1000" placeholder="Add context or next steps for the department user"></textarea></label>
            <footer><button class="button-secondary" type="button" data-equipment-rejection-close>Cancel</button><button class="button-primary" type="submit">Confirm Rejection</button></footer>
        </form>
    </section>
</div>

@if (auth()->user()->hasRole('staff'))
<div class="event-workflow-modal equipment-reservation-calendar-modal" data-equipment-schedule-modal data-events-url="{{ route('staff.equipment-schedule') }}" data-csrf-token="{{ csrf_token() }}" hidden aria-hidden="true">
    <section class="event-workflow-dialog equipment-reservation-calendar-dialog" role="dialog" aria-modal="true" aria-labelledby="equipment-reservation-calendar-title">
        <header>
            <div><p class="dashboard-eyebrow">MISO · EQUIPMENT SCHEDULE</p><h2 id="equipment-reservation-calendar-title">Equipment Reservation Dates</h2><p>See department reservations and borrowings, confirm collected equipment, and record no-shows.</p></div>
            <button type="button" data-equipment-schedule-close aria-label="Close reservation calendar">&times;</button>
        </header>
        <div class="equipment-reservation-calendar-content">
            <section class="equipment-reservation-calendar-panel" aria-label="Equipment reservation and borrowing calendar">
                <div class="calendar-month-bar">
                    <button class="icon-button" type="button" data-equipment-schedule-step="-1" aria-label="Previous month"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg></button>
                    <h3 data-equipment-schedule-month></h3>
                    <button class="icon-button" type="button" data-equipment-schedule-step="1" aria-label="Next month"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg></button>
                </div>
                <div class="calendar-weekdays" aria-hidden="true"><span>Su</span><span>Mo</span><span>Tu</span><span>We</span><span>Th</span><span>Fr</span><span>Sa</span></div>
                <div class="calendar-day-grid equipment-reservation-calendar-grid" data-equipment-schedule-grid aria-label="Monthly equipment reservation calendar"></div>
                <div class="calendar-legend"><span><i class="calendar-legend-dot today-dot"></i>Today</span><span><i class="calendar-legend-dot event-dot"></i>Reservations / Borrowing</span></div>
            </section>
            <section class="equipment-reservation-day-panel" aria-live="polite">
                <h3 data-equipment-schedule-selected-date></h3>
                <div class="equipment-reservation-day-list" data-equipment-schedule-events></div>
            </section>
        </div>
        <p class="equipment-reservation-calendar-error" data-equipment-schedule-error role="alert" hidden></p>
    </section>
</div>
@endif

<div class="event-workflow-modal equipment-report-modal equipment-request-report-modal" data-equipment-request-report-modal hidden aria-hidden="true"
    data-report-url="{{ route('staff.equipment-requests.report-data') }}"
    data-export-url="{{ route('staff.equipment-requests.report-export') }}">
    <section class="event-workflow-dialog equipment-report-dialog" role="dialog" aria-modal="true" aria-labelledby="equipment-request-report-title">
        <header><div><p class="dashboard-eyebrow">MISO · REQUEST ANALYTICS</p><h2 id="equipment-request-report-title">Equipment Request Report</h2><p>Compare request activity and inspect equipment borrowing records by department and role.</p></div><button type="button" aria-label="Close report" data-equipment-request-report-close>&times;</button></header>
        <form class="equipment-report-filters equipment-request-report-filters" data-equipment-request-report-filters>
            <label>Period<select name="period"><option value="daily">Daily</option><option value="weekly">Weekly</option><option value="monthly" selected>Monthly</option><option value="yearly">Annual</option></select></label>
            <label>Search<input type="search" name="search" placeholder="Search requester, department, equipment, or request ID"></label>
            <label>Department<select name="department"><option value="">All departments</option>@foreach ($departments as $department)<option value="{{ $department }}">{{ $department }}</option>@endforeach</select></label>
            <label>Role<select name="role"><option value="">All roles</option>@foreach ($roles as $role)<option value="{{ $role }}">{{ $role }}</option>@endforeach</select></label>
            <label>From<input type="date" name="from"></label>
            <label>To<input type="date" name="to"></label>
            <button class="button-primary" type="submit">Apply</button>
        </form>
        <div class="equipment-report-content" data-equipment-request-report-content><p class="equipment-report-loading">Choose a period or date range to load request analytics.</p></div>
        <footer class="equipment-report-actions equipment-request-report-actions"><a class="button-secondary" href="#" data-equipment-request-report-export>Save CSV</a><button class="button-primary" type="button" data-equipment-request-report-print>Print Report</button></footer>
    </section>
</div>

@push('scripts')
    <script src="{{ asset('js/staff-equipment-requests.js') }}" defer></script>
    <script src="{{ asset('js/equipment-management.js') }}" defer></script>
    <script src="{{ asset('js/equipment-request-report.js') }}" defer></script>
@endpush
@endsection
