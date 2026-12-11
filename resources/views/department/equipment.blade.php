@extends('admin.layout')
@section('title', 'Equipment')
@section('content')
<div class="page-heading department-equipment-heading">
    <div><p class="dashboard-eyebrow">EVENTORA · DEPARTMENT EQUIPMENT</p><h2>Equipment</h2><p>Browse inventory, request a time slot, and review department reservations.</p></div>
    <div class="department-equipment-page-actions">
        <button class="button-secondary department-equipment-float-action" type="button" data-equipment-list-open="reservations" aria-label="View reservations" title="Reservations">
            <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/></svg><span>Reservations</span>
        </button>
        <button class="button-primary department-equipment-my-requests-button department-equipment-float-action" type="button" data-equipment-list-open="requests" aria-label="View my requests" title="My Requests">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/></svg><span>My Requests</span>
        </button>
    </div>
</div>
@if ($errors->any())<div class="alert-danger" role="alert" data-equipment-request-errors>{{ $errors->first() }}</div>@endif
@if ($equipmentSuspendedUntil)<div class="alert-danger" role="alert">Equipment borrowing is suspended until {{ $equipmentSuspendedUntil->format($personalPreferences['display']['date_format'].' '.($personalPreferences['display']['time_format'] === '24h' ? 'H:i' : 'g:i A')) }}.</div>@endif
@if ($departmentHasOverdueEquipment)<div class="equipment-overdue-department-alert" role="alert">Your department has overdue equipment. Borrowing and reservations are blocked until MISO accepts its return.</div>@endif
<section class="equipment-policy-notice" aria-label="Equipment request policies">
    <strong>Request policies</strong>
    <p>{{ $equipmentReturnPolicy }}</p>
    <p>{{ $equipmentAvailabilityRules }}</p>
    <small>Maximum duration: {{ $maximumBorrowingDurationDays }} days · Maximum quantity: {{ $maximumEquipmentRequestQuantity }} units per request</small>
</section>
@if (session('status') && ! session('equipment_success_modal'))
    <div class="management-toast equipment-feedback-toast" role="status" aria-live="polite" data-equipment-toast>
        <span class="admin-feedback-toast-icon" aria-hidden="true">✓</span>
        <span>{{ session('status') }}</span>
        <button type="button" aria-label="Dismiss notification" data-equipment-toast-close>&times;</button>
    </div>
@endif
<div class="management-toast equipment-overdue-block-toast" role="alert" aria-live="assertive" data-equipment-overdue-toast hidden>
    <span class="admin-feedback-toast-icon" aria-hidden="true">!</span>
    <span>Your department has overdue equipment. Return it and wait for MISO to accept the return before borrowing or reserving again.</span>
    <button type="button" aria-label="Dismiss overdue notice" data-equipment-overdue-toast-close>&times;</button>
</div>

<section class="panel department-equipment-browser">
    <div class="panel-header dashboard-panel-heading"><div><h3>Available Equipment</h3><p>Returned equipment stays unavailable during its 30-minute inspection.</p></div></div>
    <form class="equipment-department-filters" method="GET" action="{{ route('department.equipment') }}" data-department-equipment-filters>
        <label class="management-search"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></svg><input name="search" value="{{ request('search') }}" type="search" placeholder="Search equipment..." aria-label="Search equipment" data-department-equipment-search></label>
        <label>Category<select name="category" data-equipment-auto-filter><option value="">All categories</option>@foreach ($categories as $category)<option value="{{ $category }}" @selected(request('category') === $category)>{{ $category }}</option>@endforeach</select></label>
        <label>Condition<select name="condition" data-equipment-auto-filter><option value="">All conditions</option>@foreach (['Good', 'Needs Maintenance', 'Damaged'] as $condition)<option value="{{ $condition }}" @selected(request('condition') === $condition)>{{ $condition }}</option>@endforeach</select></label>
        <label>Availability<select name="availability" data-equipment-auto-filter><option value="">All statuses</option>@foreach (['available' => 'Available', 'borrowed' => 'Borrowed', 'reserved' => 'Reserved', 'maintenance' => 'Maintenance', 'unavailable' => 'Unavailable'] as $value => $label)<option value="{{ $value }}" @selected(request('availability') === $value)>{{ $label }}</option>@endforeach</select></label>
        <label>Favorites<select name="favorites" data-equipment-auto-filter><option value="">All equipment</option><option value="1" @selected(request('favorites') === '1')>Favorites only</option></select></label>
        @if (request()->hasAny(['search', 'category', 'condition', 'availability', 'favorites']))<a class="equipment-department-filter-clear" href="{{ route('department.equipment') }}">Clear</a>@endif
    </form>
    <div class="department-equipment-grid">
        @forelse ($equipment as $item)
            @php($hasReservations = $reservations->contains(fn ($reservation) => $reservation->equipment_id === $item->id))
            @php($inspectionQuantity = (int) ($item->inspection_quantity ?? 0))
            @php($bookableAvailableQuantity = max(0, $item->available_quantity - $inspectionQuantity))
            @php($isUnderInspection = $bookableAvailableQuantity === 0 && $inspectionQuantity > 0)
            @php($canReserveAfterInspection = $isUnderInspection && $item->quantity > $item->maintenance_quantity)
            @php($inspectionDeadline = $item->next_inspection_returned_at ? \Illuminate\Support\Carbon::parse($item->next_inspection_returned_at)->addMinutes(30) : null)
            @php($departmentRemainingLimit = max(0, 5 - $departmentActiveUnits))
            @php($departmentBorrowMax = min($bookableAvailableQuantity, $departmentRemainingLimit))
            @php($departmentReserveMax = min(max(0, $item->quantity - $item->maintenance_quantity), $departmentRemainingLimit))
            <article class="department-equipment-card department-equipment-inventory-card">
                <div class="department-equipment-image">
                    @if ($item->image_path)
                        <img src="{{ asset('storage/'.$item->image_path) }}" alt="{{ $item->name }}" loading="lazy" data-department-equipment-image>
                        <div class="equipment-no-image" data-department-no-image hidden><svg viewBox="0 0 48 48" aria-hidden="true"><path d="m6 15 18-9 18 9-18 9-18-9Zm0 0v19l18 9 18-9V15M24 24v19"/></svg><span>No image</span></div>
                    @else
                        <div class="equipment-no-image"><svg viewBox="0 0 48 48" aria-hidden="true"><path d="m6 15 18-9 18 9-18 9-18-9Zm0 0v19l18 9 18-9V15M24 24v19"/></svg><span>No image</span></div>
                    @endif
                    @php($isFavorite = in_array($item->id, $favoriteEquipmentIds, true))
                    <form method="POST" action="{{ route('department.equipment.favorites.toggle', $item) }}" class="department-equipment-favorite-form">
                        @csrf
                        <button class="department-equipment-favorite {{ $isFavorite ? 'is-favorite' : '' }}" type="submit" aria-label="{{ $isFavorite ? 'Remove '.$item->name.' from favorites' : 'Add '.$item->name.' to favorites' }}" aria-pressed="{{ $isFavorite ? 'true' : 'false' }}" title="{{ $isFavorite ? 'Remove from favorites' : 'Add to favorites' }}">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1.1-1.1a5.5 5.5 0 0 0-7.8 7.8l1.1 1.1L12 21l7.8-7.5 1.1-1.1a5.5 5.5 0 0 0-.1-7.8Z"/></svg>
                        </button>
                    </form>
                    <span class="department-equipment-status status-{{ $isUnderInspection ? 'inspection' : $item->availability_status }}">{{ $isUnderInspection ? 'Under inspection' : ucwords(str_replace('_', ' ', $item->availability_status)) }}</span>
                </div>
                <div class="department-equipment-details">
                    <span class="department-equipment-category">{{ $item->category }}</span>
                    <h4>{{ $item->name }}</h4>
                    <p>{{ $item->description ?: 'No description provided.' }}</p>
                    <div class="department-equipment-facts"><span>{{ $bookableAvailableQuantity }} unit{{ $bookableAvailableQuantity === 1 ? '' : 's' }} currently available</span><span>Condition: <strong>{{ $item->condition }}</strong></span></div>
                    @if ($inspectionQuantity > 0 && $inspectionDeadline)
                        <span class="department-equipment-inspection-countdown" data-inspection-countdown data-quantity="{{ $inspectionQuantity }}" data-deadline="{{ $inspectionDeadline->toIso8601String() }}">Inspection in progress</span>
                    @endif
                    @if ($item->maintenance_quantity > 0)<span class="department-equipment-maintenance-count">{{ $item->maintenance_quantity }} unit{{ $item->maintenance_quantity === 1 ? '' : 's' }} under maintenance</span>@endif
                    @if ($hasReservations)<span class="department-equipment-booking-hint">Has reservations on {{ $selectedDate->format($personalPreferences['display']['date_format']) }} · select a different time if needed</span>@endif
                </div>
                <div class="department-equipment-actions">
                    <button class="button-primary department-equipment-action department-equipment-borrow-action" type="button" data-request-open data-request-type="borrow" data-request-url="{{ route('department.equipment.requests.store', $item) }}" data-equipment-id="{{ $item->id }}" data-equipment-name="{{ $item->name }}" data-max-quantity="{{ $departmentBorrowMax }}" data-overdue-blocked="{{ $departmentHasOverdueEquipment ? 'true' : 'false' }}" @disabled($equipmentSuspendedUntil !== null || in_array($item->availability_status, ['maintenance', 'unavailable'], true) || ($departmentBorrowMax === 0 && ! $departmentHasOverdueEquipment))>Borrow</button>
                    <button class="button-secondary department-equipment-action department-equipment-reserve-action" type="button" data-request-open data-request-type="reserve" data-request-url="{{ route('department.equipment.requests.store', $item) }}" data-equipment-id="{{ $item->id }}" data-equipment-name="{{ $item->name }}" data-max-quantity="{{ $departmentReserveMax }}" data-overdue-blocked="{{ $departmentHasOverdueEquipment ? 'true' : 'false' }}" @disabled($equipmentSuspendedUntil !== null || (in_array($item->availability_status, ['maintenance', 'unavailable'], true) && ! $canReserveAfterInspection) || ($departmentReserveMax === 0 && ! $departmentHasOverdueEquipment))>Reserve</button>
                </div>
            </article>
        @empty
            <div class="dashboard-empty-state department-equipment-empty"><span class="empty-calendar-icon" aria-hidden="true">◇</span><strong>No equipment found</strong><p>Change your search or filters to see available inventory.</p></div>
        @endforelse
    </div>
    <div class="equipment-pagination">{{ $equipment->links() }}</div>
</section>

<div class="event-workflow-modal department-equipment-list-modal" data-equipment-list-modal="reservations" hidden aria-hidden="true">
<section class="event-workflow-dialog equipment-list-dialog" role="dialog" aria-modal="true" aria-labelledby="department-reservations-title">
<header><div><p class="dashboard-eyebrow">EQUIPMENT SCHEDULE</p><h2 id="department-reservations-title">Reservations</h2><p>See scheduled use and inspection blocks for the selected date.</p></div><button type="button" data-equipment-list-close aria-label="Close reservations">&times;</button></header>
<section class="panel department-equipment-reservations">
    <div class="panel-header dashboard-panel-heading"><div><h3>Reservations for {{ $selectedDate->format($personalPreferences['display']['date_format']) }}</h3><p>Department and MISO can see scheduled use; personal requester details remain private.</p></div></div>
    <form class="department-reservation-date" method="GET" action="{{ route('department.equipment') }}">
        @foreach (request()->except(['date', 'page', 'modal']) as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
        <input type="hidden" name="modal" value="reservations">
        <input id="department-equipment-date" type="date" name="date" value="{{ $selectedDate->toDateString() }}" aria-label="Select reservation date" required><button class="button-secondary" type="submit">View date</button>
    </form>
    <div class="management-table-scroll equipment-table-scroll">
        <table class="data-table department-reservations-table">
            <thead><tr><th>Equipment</th><th>Category</th><th>Department</th><th>Use period</th><th>Expected return</th><th>Status</th><th>Extension note</th></tr></thead>
            <tbody>
            @if ($reservations->isEmpty() && $inspectionBlocks->isEmpty())
                <tr><td class="management-empty-state" colspan="7"><strong>No reservations on this date</strong><small>Available time slots remain subject to MISO approval and inspection.</small></td></tr>
            @endif
            @foreach ($reservations as $reservation)
                <tr>
                    <td data-label="Equipment">{{ $reservation->equipment?->name }}</td><td data-label="Category">{{ $reservation->equipment?->category }}</td><td data-label="Department">{{ $reservation->user?->department ?: 'Department' }}</td>
                    <td data-label="Use period">{{ $reservation->starts_at?->format($personalPreferences['display']['time_format'] === '24h' ? 'H:i' : 'g:i A') }} – {{ $reservation->ends_at?->format($personalPreferences['display']['time_format'] === '24h' ? 'H:i' : 'g:i A') }}</td>
                    <td data-label="Expected return">{{ $reservation->expected_return_at?->format($personalPreferences['display']['date_format'].' '.($personalPreferences['display']['time_format'] === '24h' ? 'H:i' : 'g:i A')) }}</td>
                    <td data-label="Status"><span class="badge {{ $reservation->status }}">{{ ucfirst($reservation->status) }}</span></td>
                    <td data-label="Extension note">{{ $reservation->latestExtension?->reason ?: '—' }}</td>
                </tr>
            @endforeach
            @foreach ($inspectionBlocks as $inspectionBlock)
                @php($inspectionStartsAt = $inspectionBlock->returned_at->max($selectedDate->startOfDay()))
                @php($inspectionEndsAt = $inspectionBlock->returned_at->copy()->addHour()->min($selectedDate->endOfDay()))
                <tr class="equipment-inspection-row">
                    <td data-label="Equipment">{{ $inspectionBlock->equipment?->name }}</td><td data-label="Category">{{ $inspectionBlock->equipment?->category }}</td><td data-label="Department">MISO condition check</td>
                    <td data-label="Use period">{{ $inspectionStartsAt->format($personalPreferences['display']['time_format'] === '24h' ? 'H:i' : 'g:i A') }} – {{ $inspectionEndsAt->format($personalPreferences['display']['time_format'] === '24h' ? 'H:i' : 'g:i A') }}</td>
                    <td data-label="Expected return">1 hour after return</td><td data-label="Status"><span class="badge pending">Inspection</span></td><td data-label="Extension note">Equipment checked before the next reservation</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</section>
</section>
</div>

<div class="event-workflow-modal department-equipment-list-modal" data-equipment-list-modal="requests" hidden aria-hidden="true">
<section class="event-workflow-dialog equipment-list-dialog department-own-requests-dialog" role="dialog" aria-modal="true" aria-labelledby="department-own-requests-title">
<header><div><p class="dashboard-eyebrow">REQUEST TRACKING</p><h2 id="department-own-requests-title">My Equipment Requests</h2><p>View pickup windows, equipment currently with your department, and request history.</p></div><button type="button" data-equipment-list-close aria-label="Close my requests">&times;</button></header>
<section class="panel department-own-equipment-requests">
    <div class="department-own-request-tabs" role="tablist" aria-label="Equipment request sections">
        <button class="is-active" type="button" role="tab" aria-selected="true" data-own-request-tab="current">Current items</button>
        <button type="button" role="tab" aria-selected="false" data-own-request-tab="history">History</button>
    </div>
    <div class="department-equipment-request-list" data-own-request-panel="current">
        @if ($pickupRequests->isNotEmpty())
            <section class="department-request-group">
                <div class="department-request-group-heading"><h3>Pickup windows</h3><p>Collect approved equipment from MISO before the one-hour deadline.</p></div>
                @foreach ($pickupRequests as $equipmentRequest)
                    @php($pickupDeadline = $equipmentRequest->pickup_deadline_at ?? $equipmentRequest->starts_at?->copy()->addHour())
                    <article class="department-own-equipment-request pickup-window-request" data-own-request-status="reserved">
                        <div class="department-own-request-main">
                            <div><span class="equipment-request-reference">BR-{{ str_pad((string) $equipmentRequest->id, 4, '0', STR_PAD_LEFT) }}</span><span class="badge reserved">Pickup window</span></div>
                            <h4>{{ $equipmentRequest->equipment?->name ?: 'Equipment' }} <small>× {{ $equipmentRequest->quantity }}</small></h4>
                            <p><span class="equipment-request-type-badge {{ $equipmentRequest->request_type }}">{{ $equipmentRequest->request_type === 'reserve' ? 'Reservation' : 'Borrow' }}</span></p>
                            <div class="department-own-request-meta pickup-window-details">
                                <span><small>Pick up</small><strong>{{ $equipmentRequest->starts_at?->format($personalPreferences['display']['date_format']) ?: '—' }} · {{ $equipmentRequest->starts_at?->format($personalPreferences['display']['time_format'] === '24h' ? 'H:i' : 'g:i A') ?: '—' }}</strong></span>
                                <span><small>Collect by</small><strong>{{ $pickupDeadline?->format($personalPreferences['display']['date_format'].' '.($personalPreferences['display']['time_format'] === '24h' ? 'H:i' : 'g:i A')) ?: '—' }}</strong></span>
                                <span><small>Expected return</small><strong>{{ $equipmentRequest->expected_return_at?->format($personalPreferences['display']['date_format'].' '.($personalPreferences['display']['time_format'] === '24h' ? 'H:i' : 'g:i A')) ?: '—' }}</strong></span>
                                @if ($equipmentRequest->schedule_adjustment_note)<span class="equipment-extension-reason">MISO update: {{ $equipmentRequest->schedule_adjustment_note }}</span>@endif
                            </div>
                        </div>
                        <div class="equipment-pickup-countdown" data-pickup-countdown data-deadline="{{ $pickupDeadline?->toIso8601String() }}">Pickup window ends {{ $pickupDeadline?->diffForHumans() ?: 'soon' }}</div>
                    </article>
                @endforeach
            </section>
        @endif

        <section class="department-request-group">
            <div class="department-request-group-heading"><h3>Current borrowed items</h3><p>Items currently with your department and awaiting MISO return acceptance.</p></div>
            @forelse ($currentItems as $equipmentRequest)
                @php($displayStatus = $equipmentRequest->isOverdue() ? 'overdue' : ($equipmentRequest->return_requested_at ? 'return requested' : 'borrowed'))
                <article class="department-own-equipment-request {{ $equipmentRequest->isOverdue() ? 'is-overdue' : '' }}" data-own-request-status="{{ $equipmentRequest->isOverdue() ? 'overdue' : ($equipmentRequest->return_requested_at ? 'return requested' : 'borrowed') }}">
                    <div class="department-own-request-main">
                        <div><span class="equipment-request-reference">BR-{{ str_pad((string) $equipmentRequest->id, 4, '0', STR_PAD_LEFT) }}</span><span class="badge {{ str_replace(' ', '-', $displayStatus) }}">{{ ucfirst($displayStatus) }}</span></div>
                        <h4>{{ $equipmentRequest->equipment?->name ?: 'Equipment' }} <small>× {{ $equipmentRequest->quantity }}</small></h4>
                        <p><span class="equipment-request-type-badge {{ $equipmentRequest->request_type }}">{{ $equipmentRequest->request_type === 'reserve' ? 'Reservation' : 'Borrow' }}</span> · Collected {{ $equipmentRequest->picked_up_at?->format('M j, Y g:i A') ?: '—' }}</p>
                        <div class="department-own-request-meta">
                            <span>Expected return: <strong>{{ $equipmentRequest->expected_return_at?->format('M j, Y g:i A') ?: '—' }}</strong></span>
                            @if ($equipmentRequest->expected_return_at)<span class="equipment-return-countdown" data-return-countdown data-deadline="{{ $equipmentRequest->expected_return_at->toIso8601String() }}"></span>@endif
                            @if ($equipmentRequest->isOverdue())<span class="equipment-overdue-alert" role="alert">Return overdue by {{ intdiv($equipmentRequest->expected_return_at->diffInMinutes(now()), 60) }}h {{ $equipmentRequest->expected_return_at->diffInMinutes(now()) % 60 }}m</span>@endif
                            @if ($equipmentRequest->return_requested_at)<span class="equipment-return-request-label">Return requested {{ $equipmentRequest->return_requested_at->diffForHumans() }} · waiting for MISO acceptance</span>@endif
                            @if ($equipmentRequest->latestExtension)<span class="equipment-extension-reason">MISO extension: {{ $equipmentRequest->latestExtension->reason }}</span>@endif
                            @if ($equipmentRequest->violation_at)<span class="equipment-violation-reason">Violation: {{ $equipmentRequest->violation_reason }}</span>@endif
                            @foreach ($equipmentRequest->issueReports as $issueReport)<span>Condition report: {{ ucfirst($issueReport->status) }} — {{ $issueReport->description }}</span>@endforeach
                        </div>
                    </div>
                    <div class="department-own-request-actions">
                        @if (! $equipmentRequest->return_requested_at)
                            <button class="button-primary department-request-return-button" type="button" data-return-request-open data-return-url="{{ route('department.equipment.requests.return', $equipmentRequest) }}" data-equipment-name="{{ $equipmentRequest->equipment?->name }}">Request return</button>
                        @endif
                        <details class="equipment-condition-report">
                            <summary>Report a condition issue</summary>
                            <form method="POST" action="{{ route('department.equipment.requests.report', $equipmentRequest) }}">@csrf<label>Describe the issue<textarea name="description" rows="3" required minlength="5" maxlength="1000" placeholder="Describe visible damage or a malfunction"></textarea></label><button class="button-secondary" type="submit">Send to MISO</button></form>
                        </details>
                    </div>
                </article>
            @empty
                @if ($pickupRequests->isEmpty())<div class="dashboard-empty-state"><strong>No current equipment</strong><p>Approved pickup windows and items in your department will appear here.</p></div>@endif
            @endforelse
        </section>
    </div>

    <div class="department-equipment-request-list" data-own-request-panel="history" hidden>
        @forelse ($historyRequests as $equipmentRequest)
            @php($pickupDeadline = $equipmentRequest->pickup_deadline_at ?? $equipmentRequest->starts_at?->copy()->addHour())
            @php($isMissedPickup = $equipmentRequest->status === 'missed' || ($equipmentRequest->status === 'reserved' && $equipmentRequest->picked_up_at === null && $pickupDeadline?->isPast()))
            @php($displayStatus = $equipmentRequest->isOverdue() ? 'overdue' : ($isMissedPickup ? 'missed pickup' : $equipmentRequest->status))
            <article class="department-own-equipment-request" data-own-request-status="{{ str_replace('_', ' ', $displayStatus) }}">
                <div class="department-own-request-main">
                    <div><span class="equipment-request-reference">BR-{{ str_pad((string) $equipmentRequest->id, 4, '0', STR_PAD_LEFT) }}</span><span class="badge {{ str_replace(['_', ' '], '-', $displayStatus) }}">{{ ucfirst(str_replace('_', ' ', $displayStatus)) }}</span></div>
                    <h4>{{ $equipmentRequest->equipment?->name ?: 'Equipment' }} <small>× {{ $equipmentRequest->quantity }}</small></h4>
                    <p><span class="equipment-request-type-badge {{ $equipmentRequest->request_type }}">{{ $equipmentRequest->request_type === 'reserve' ? 'Reservation' : 'Borrow' }}</span> · {{ $equipmentRequest->starts_at?->format('M j, Y g:i A') ?: $equipmentRequest->needed_on?->format('M j, Y') }}</p>
                    <div class="department-own-request-meta">
                        <span>Expected return: <strong>{{ $equipmentRequest->expected_return_at?->format('M j, Y g:i A') ?: '—' }}</strong></span>
                        @if ($equipmentRequest->latestReturn)<span>Returned {{ $equipmentRequest->latestReturn->returned_at?->format('M j, Y g:i A') }} · condition {{ $equipmentRequest->latestReturn->condition ?: 'not recorded' }}</span>@endif
                        @if ($equipmentRequest->rejection_reason)<span class="equipment-violation-reason">Reason: {{ $equipmentRequest->rejection_reason }}{{ $equipmentRequest->rejection_note ? ' — '.$equipmentRequest->rejection_note : '' }}</span>@endif
                        @if ($equipmentRequest->schedule_adjustment_note)<span class="equipment-extension-reason">MISO update: {{ $equipmentRequest->schedule_adjustment_note }}</span>@endif
                        @if ($isMissedPickup)<span class="equipment-missed-pickup-note">You missed the pickup window for this reservation. If you still need this equipment, submit a new request.</span>@endif
                    </div>
                </div>
            </article>
        @empty
            <div class="dashboard-empty-state"><strong>No request history yet</strong><p>Completed and processed requests will appear here.</p></div>
        @endforelse
    </div>
</section>
</section>
</div>

@foreach ($pickupRequests as $pickupRequest)
    @php($pickupStart = $pickupRequest->starts_at)
    @php($pickupDeadline = $pickupRequest->pickup_deadline_at ?? $pickupStart?->copy()->addHour())
    @if ($pickupStart && $pickupDeadline)
        <div class="event-workflow-modal department-pickup-reminder-modal" data-equipment-pickup-reminder data-request-id="{{ $pickupRequest->id }}" data-starts-at="{{ $pickupStart->toIso8601String() }}" data-deadline-at="{{ $pickupDeadline->toIso8601String() }}" hidden aria-hidden="true">
            <section class="event-workflow-dialog" role="dialog" aria-modal="true" aria-labelledby="pickup-reminder-title-{{ $pickupRequest->id }}">
                <header><div><p class="dashboard-eyebrow">PICKUP REMINDER</p><h2 id="pickup-reminder-title-{{ $pickupRequest->id }}">Equipment pickup is approaching</h2><p>{{ $pickupRequest->equipment?->name }} · {{ $pickupRequest->quantity }} unit{{ $pickupRequest->quantity === 1 ? '' : 's' }}</p></div><button type="button" data-pickup-reminder-close aria-label="Close reminder">&times;</button></header>
                <div class="equipment-pickup-reminder-copy"><strong>Scheduled pickup: {{ $pickupStart->format('M j, Y g:i A') }}</strong><span>Collect your equipment from MISO within one hour of the scheduled time. The pickup window closes {{ $pickupDeadline->format('g:i A') }}.</span></div>
                <footer><button class="button-primary" type="button" data-pickup-reminder-close>Got it</button></footer>
            </section>
        </div>
    @endif
@endforeach

@if ($missedPickupNotifications->isNotEmpty())
    @php($missedPickupNotification = $missedPickupNotifications->first())
    @php($missedPickupData = $missedPickupNotification->data)
    <div class="event-workflow-modal department-missed-pickup-modal equipment-missed-pickup-modal" data-missed-pickup-reminder hidden aria-hidden="true">
        <section class="event-workflow-dialog" role="dialog" aria-modal="true" aria-labelledby="missed-pickup-title">
            <form method="POST" action="{{ route('notifications.read', $missedPickupNotification->id) }}">
                @csrf
                <header>
                    <div>
                        <p class="dashboard-eyebrow">PICKUP WINDOW MISSED</p>
                        <h2 id="missed-pickup-title">Equipment was not collected</h2>
                        <p>{{ $missedPickupData['equipment'] ?? 'Reserved equipment' }} · {{ $missedPickupData['reference'] ?? '' }}</p>
                    </div>
                    <button class="equipment-missed-pickup-close" type="submit" aria-label="Close and mark notification read">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18" /></svg>
                    </button>
                </header>
                <div class="equipment-action-modal-copy equipment-missed-pickup-copy">
                    <div class="equipment-missed-pickup-alert">
                        <span aria-hidden="true">!</span>
                        <strong>Your pickup window has expired</strong>
                    </div>
                    <p>The one-hour pickup window ended before MISO confirmed collection, so the equipment was released for other requests.</p>
                    <p class="equipment-missed-pickup-note">If your department still needs it, submit a new borrow or reservation request. This missed pickup is saved in your request history.</p>
                </div>
                <footer><button class="button-primary" type="submit" data-missed-pickup-acknowledge>Got it, mark as read</button></footer>
            </form>
        </section>
    </div>
@endif

<div class="event-workflow-modal department-return-request-modal" data-equipment-return-modal hidden aria-hidden="true">
    <section class="event-workflow-dialog" role="dialog" aria-modal="true" aria-labelledby="department-return-title">
        <header><div><p class="dashboard-eyebrow">EQUIPMENT RETURN</p><h2 id="department-return-title">Request return acceptance</h2><p data-return-equipment-name></p></div><button type="button" data-return-request-close aria-label="Close">&times;</button></header>
        <form class="equipment-return-request-form" method="POST" action="" data-equipment-return-form>
            @csrf
            <label>Note for MISO <span>Optional</span><textarea name="note" rows="4" maxlength="1000" placeholder="Add a note about the equipment or drop-off"></textarea></label>
            <footer><button class="button-secondary" type="button" data-return-request-close>Cancel</button><button class="button-primary" type="submit">Send return request</button></footer>
        </form>
    </section>
</div>

<div class="event-workflow-modal department-equipment-request-modal" data-equipment-request-modal hidden aria-hidden="true">
    <section class="event-workflow-dialog" role="dialog" aria-modal="true" aria-labelledby="department-equipment-request-title">
        <header><div><p class="dashboard-eyebrow">EQUIPMENT BORROWING</p><h2 id="department-equipment-request-title" data-request-modal-title>Borrow Equipment</h2><p data-request-equipment-title></p></div><button type="button" data-equipment-request-close aria-label="Close">&times;</button></header>
        <form class="department-equipment-request-form" method="POST" action="" data-department-equipment-request-form data-loading-feedback-form>
            @csrf
            <input type="hidden" name="equipment_id" value="{{ old('equipment_id') }}" data-request-equipment-id>
            <input type="hidden" name="request_type" value="{{ old('request_type', 'borrow') }}">
            <div class="department-equipment-request-fields">
                <label>Quantity<input type="number" name="quantity" min="1" max="{{ $maximumEquipmentRequestQuantity }}" value="{{ old('quantity', 1) }}" required></label>
                <label class="equipment-request-wide">Purpose of borrowing<textarea name="purpose" rows="3" minlength="10" maxlength="1000" required placeholder="Explain why this equipment is needed">{{ old('purpose') }}</textarea></label>
                <label data-request-date-field>Date needed<input type="date" name="needed_on" min="{{ today()->toDateString() }}" value="{{ old('needed_on') }}"></label>
                <div class="equipment-request-range equipment-request-wide">
                    <label><span data-request-start-label>Time needed</span><input type="time" name="start_time" value="{{ old('start_time') }}" required></label>
                    <label data-request-end-field><span>Time needed (to)</span><input type="time" name="end_time" value="{{ old('end_time') }}"></label>
                </div>
                <div class="equipment-request-range equipment-request-wide">
                    <label>Expected return date<input type="date" name="expected_return_on" min="{{ today()->toDateString() }}" value="{{ old('expected_return_on') }}" required></label>
                    <label>Expected return time<input type="time" name="expected_return_time" value="{{ old('expected_return_time') }}" required></label>
                </div>
            </div>
            <p class="equipment-request-guidance">Borrowing is for today and starts at the selected time. Reservations must be scheduled for a future date. Return equipment within {{ $maximumBorrowingDurationDays }} days. Requests include a one-hour buffer after the scheduled return; after MISO accepts a physical return, the units remain unavailable for a separate 30-minute inspection.</p>
            <footer class="department-equipment-request-actions"><button class="button-secondary" type="button" data-equipment-request-close>Cancel</button><button class="button-primary" type="submit">Submit Request</button></footer>
        </form>
    </section>
</div>

@if (session('status') && session('equipment_success_modal'))
    <div class="equipment-success-modal" data-equipment-success-modal hidden aria-hidden="true">
        <button class="equipment-success-backdrop" type="button" data-equipment-success-close aria-label="Close notification"></button>
        <section class="equipment-success-dialog" role="dialog" aria-modal="true" aria-labelledby="equipment-success-title">
            <span class="equipment-success-mark" aria-hidden="true">✓</span><h2 id="equipment-success-title">Action completed</h2>
            <p>{{ session('status') }}</p><button class="button-primary" type="button" data-equipment-success-close>Continue</button>
        </section>
    </div>
@endif
@push('scripts')
    <script src="{{ asset('js/department-equipment.js') }}" defer></script>
    <script src="{{ asset('js/equipment-feedback.js') }}" defer></script>
@endpush
@endsection
