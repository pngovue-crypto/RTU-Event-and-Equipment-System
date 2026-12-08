@extends('admin.layout')

@section('title', 'Approved Events')

@section('content')
    <div class="page-heading department-events-heading">
        <div>
            <p class="dashboard-eyebrow">EVENTORA · CAMPUS SCHEDULE</p>
            <h2>Upcoming Event Schedule</h2>
            <p>View approved campus events and track your own pending requests.</p>
        </div>
        <div class="department-events-actions">
            <button class="button-primary department-create-request-button" type="button" data-create-request-open aria-label="Create event request">
                <svg class="department-create-request-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                <span>Create Request</span>
            </button>
        </div>
    </div>

    @if (session('status'))
        <div class="department-request-toast" role="status" aria-live="polite" data-request-success-toast>
            <span class="department-request-toast-icon" aria-hidden="true">✓</span>
            <span>{{ session('status') }}</span>
            <button type="button" aria-label="Dismiss notification" data-request-toast-close>&times;</button>
        </div>
    @endif
    @if (session('error'))
        <div class="alert-error" role="alert">{{ session('error') }}</div>
    @endif
    @if (session('reminder-limit'))
        <div class="event-workflow-modal department-reminder-limit-modal" data-reminder-limit-modal role="presentation">
            <section class="event-workflow-dialog department-reminder-limit-dialog" role="dialog" aria-modal="true" aria-labelledby="reminder-limit-title">
                <header>
                    <div>
                        <p class="dashboard-eyebrow">MISO FOLLOW-UP</p>
                        <h2 id="reminder-limit-title">Reminder limit reached</h2>
                    </div>
                    <button type="button" aria-label="Close reminder limit message" data-reminder-limit-close>&times;</button>
                </header>
                <div class="department-reminder-limit-content">
                    <span class="department-reminder-limit-icon" aria-hidden="true">!</span>
                    <div>
                        <p>{{ session('reminder-limit.message') }}</p>
                        <p class="department-reminder-countdown" data-reminder-countdown data-remaining-seconds="{{ session('reminder-limit.remaining_seconds') }}">
                            Cooldown remaining: <strong data-reminder-countdown-value></strong>
                        </p>
                    </div>
                </div>
                <footer class="department-reminder-limit-actions">
                    @if (session('reminder-limit.contact_url'))
                        <a class="button-primary" href="{{ session('reminder-limit.contact_url') }}" target="_blank" rel="noopener noreferrer">Contact MISO via Gmail</a>
                    @else
                        <p>No MISO email address is available. Please contact the system administrator.</p>
                    @endif
                    <button class="button-secondary" type="button" data-reminder-limit-close>Close</button>
                </footer>
            </section>
        </div>
    @endif

    <section class="department-schedule" aria-label="Upcoming event schedule">
        <div class="department-schedule-toolbar">
            <div class="department-schedule-heading">
                <div>
                    <p class="dashboard-eyebrow">SCHEDULE VIEW</p>
                    <h3>{{ $selectedDate->format('F, Y') }}</h3>
                    <p>{{ $selectedDate->format('l, F j, Y') }}</p>
                </div>
            </div>
            <form class="department-event-search" method="GET" action="{{ route('department.approved-events') }}" role="search" data-live-search>
                <label class="department-event-search-field">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></svg>
                    <input type="search" name="search" value="{{ $search }}" placeholder="Search events by name, venue, or department" aria-label="Search events" data-live-search-input>
                </label>
                <div class="department-date-picker">
                    <input type="date" name="date" value="{{ $selectedDate->toDateString() }}" data-schedule-date-picker aria-hidden="true" tabindex="-1">
                    <button type="button" aria-label="Choose schedule date" title="Choose a date" data-open-schedule-date-picker>
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 3v3m8-3v3M4 9h16M5 5h14a1 1 0 0 1 1 1v13H4V6a1 1 0 0 1 1-1Zm3 8h2m3 0h2m-7 4h2m3 0h2"/></svg>
                    </button>
                </div>
                @if ($nextOwnRequestDate !== null)
                    <a class="department-next-request-link" href="{{ route('department.approved-events', ['date' => $nextOwnRequestDate, 'search' => $search]) }}" aria-label="Go to the date of your next event request" title="Go to your next request date">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 3v3m8-3v3M4 9h16M5 5h14a1 1 0 0 1 1 1v13H4V6a1 1 0 0 1 1-1Zm4 8 2 2 4-4"/></svg>
                    </a>
                @endif
                @if ($search !== '')
                    <a class="department-event-search-clear" href="{{ route('department.approved-events', ['date' => $selectedDate->toDateString()]) }}">Clear</a>
                @endif
            </form>
        </div>

        <nav class="department-calendar-days" aria-label="Choose a schedule date">
            <a class="department-calendar-week-link" href="{{ route('department.approved-events', ['date' => $previousWeekDate, 'search' => $search]) }}" aria-label="Previous week">&lsaquo;</a>
            @foreach ($calendarDates as $calendarDate)
                @php($calendarDateStatus = $calendarStatusByDate[$calendarDate->toDateString()] ?? null)
                <a class="department-calendar-day {{ $calendarDate->isSameDay($selectedDate) ? 'active' : '' }} {{ $calendarDateStatus ? 'has-'.$calendarDateStatus : '' }} {{ $calendarDate->lessThan(today()) ? 'is-past' : '' }}" href="{{ route('department.approved-events', ['date' => $calendarDate->toDateString(), 'search' => $search]) }}" @if ($calendarDate->isSameDay($selectedDate)) aria-current="date" @endif>
                    <strong>{{ $calendarDate->format('j') }}</strong>
                    <span>{{ $calendarDate->format('D') }}</span>
                    @if ($calendarDate->isToday())
                        <small>Today</small>
                    @endif
                    @if ($calendarDateStatus)
                        <i class="department-calendar-status-dot" aria-label="{{ ucfirst($calendarDateStatus) }} event"></i>
                    @endif
                </a>
            @endforeach
            <a class="department-calendar-week-link" href="{{ route('department.approved-events', ['date' => $nextWeekDate, 'search' => $search]) }}" aria-label="Next week">&rsaquo;</a>
        </nav>

        <div class="department-schedule-legend" aria-label="Event status legend">
            <span><i class="approved" aria-hidden="true"></i> Approved</span>
            <span><i class="pending" aria-hidden="true"></i> Pending approval</span>
            <span><i class="own" aria-hidden="true"></i> Your request</span>
        </div>

        @if ($scheduleEvents->isNotEmpty())
            <div class="department-schedule-timeline">
                @foreach ($scheduleEvents as $scheduleEvent)
                    <article class="department-schedule-entry status-{{ $scheduleEvent['status'] }} {{ $scheduleEvent['is_own_request'] ? 'is-own' : '' }} {{ $scheduleEvent['is_past'] ? 'is-past' : '' }}" data-event-card data-event-status="{{ $scheduleEvent['status'] }}" data-own-request="{{ $scheduleEvent['is_own_request'] ? 'true' : 'false' }}" data-event-date="{{ $scheduleEvent['starts_at']->toDateString() }}">
                        <div class="department-schedule-time">
                            <strong>{{ $scheduleEvent['starts_at']->format('g:i') }}</strong>
                            <span>{{ $scheduleEvent['starts_at']->format('A') }}</span>
                            <small>to {{ $scheduleEvent['ends_at']->format('g:i A') }}</small>
                        </div>
                        <div class="department-schedule-rail" aria-hidden="true"><span></span></div>
                        <div class="department-schedule-card">
                            <div class="department-schedule-copy">
                                <div class="department-schedule-card-heading">
                                    <span class="department-schedule-status">{{ $scheduleEvent['status'] === 'pending' ? 'Pending approval' : 'Approved' }}</span>
                                    @if ($scheduleEvent['is_own_request'])
                                        <span class="department-schedule-own">Your request</span>
                                    @endif
                                    @if ($scheduleEvent['is_past'])
                                        <span class="department-schedule-past">Past event</span>
                                    @endif
                                </div>
                                <h4>
                                    @if ($scheduleEvent['url'])
                                        <a href="{{ $scheduleEvent['url'] }}">{{ $scheduleEvent['title'] }}</a>
                                    @else
                                        {{ $scheduleEvent['title'] }}
                                    @endif
                                </h4>
                                <p>{{ $scheduleEvent['starts_at']->format('M j, Y') }} · {{ $scheduleEvent['category'] }} · {{ $scheduleEvent['department'] }}</p>
                                <div class="department-schedule-details">
                                    <span><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21s7-6.2 7-12a7 7 0 1 0-14 0c0 5.8 7 12 7 12Zm0-9a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z"/></svg>{{ $scheduleEvent['venue'] }}</span>
                                    <span><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>{{ $scheduleEvent['starts_at']->format('g:i A') }} – {{ $scheduleEvent['ends_at']->format('g:i A') }}</span>
                                </div>
                                @if ($scheduleEvent['status'] === 'pending')
                                    <div class="department-request-actions">
                                        <button
                                            class="department-edit-request-button"
                                            type="button"
                                            data-edit-request-open
                                            data-request-id="{{ $scheduleEvent['event_request_id'] }}"
                                            data-title="{{ $scheduleEvent['title'] }}"
                                            data-category="{{ $scheduleEvent['category'] }}"
                                            data-description="{{ $scheduleEvent['description'] }}"
                                            data-date="{{ $scheduleEvent['starts_at']->toDateString() }}"
                                            data-start-time="{{ $scheduleEvent['starts_at']->format('H:i') }}"
                                            data-end-time="{{ $scheduleEvent['ends_at']->format('H:i') }}"
                                            data-venue="{{ $scheduleEvent['venue'] }}"
                                            data-participants="{{ $scheduleEvent['expected_participants'] }}"
                                            data-remarks="{{ $scheduleEvent['requester_remarks'] ?? '' }}"
                                            data-equipment='@json($scheduleEvent["equipment_requirements"])'
                                            data-existing-files='@json(collect($scheduleEvent["supporting_files"])->pluck("name")->all())'
                                        >
                                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m14 5 5 5M4 20l4.5-1 10-10a2.1 2.1 0 0 0-3-3l-10 10L4 20Z"/></svg>
                                            Edit Request
                                        </button>
                                        <form method="POST" action="{{ route('department.event-requests.remind', $scheduleEvent['event_request_id']) }}">
                                            @csrf
                                            <button class="department-remind-request-button" type="submit" aria-label="Remind MISO about this pending request">
                                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9m-8 12h4"/></svg>
                                                Remind MISO <span>{{ $scheduleEvent['reminder_count'] }}/5</span>
                                            </button>
                                        </form>
                                    </div>
                                @endif
                            </div>
                            <div class="department-event-art art-{{ $scheduleEvent['art_variant'] }}" aria-hidden="true">
                                <span class="department-event-art-glow"></span>
                                <span class="department-event-art-orbit"></span>
                                <svg viewBox="0 0 240 150">
                                    <path class="department-venue-building" d="m24 61 96-45 96 45v72H24V61Z"/>
                                    <path d="M17 63h206M34 71h172M34 128h172"/>
                                    <path d="M47 73v49m28-49v49m90-49v49m28-49v49"/>
                                    <path class="department-venue-window" d="M53 82h14v18H53zm28 0h14v18H81zm64 0h14v18h-14zm28 0h14v18h-14z"/>
                                    <path class="department-venue-entry" d="M103 130v-25a17 17 0 0 1 34 0v25m-41 0h48m-55 7h62"/>
                                    <path d="M108 45h24m-12-8v8m-5 5h10"/>
                                    <path class="department-venue-ground" d="M12 137h216"/>
                                </svg>
                                <span class="department-event-art-spark spark-one"></span>
                                <span class="department-event-art-spark spark-two"></span>
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>
        @else
            <div class="department-schedule-empty">
                <span aria-hidden="true">◇</span>
                <h4>{{ $search !== '' ? 'No events matched your search' : 'No events scheduled for this day' }}</h4>
                <p>{{ $search !== '' ? 'Try another event name, venue, or department.' : 'Approved campus events and your pending requests will appear here.' }}</p>
            </div>
        @endif
    </section>

    @php($isEditingRequest = filled(old('event_request_id')))
    <div class="event-workflow-modal department-request-modal" data-create-request-modal role="presentation" @if ($errors->any()) @else hidden @endif>
        <section class="event-workflow-dialog department-request-dialog" role="dialog" aria-modal="true" aria-labelledby="create-request-title">
            <header>
                <div>
                    <p class="dashboard-eyebrow">DEPARTMENT EVENT SUBMISSION</p>
                    <h2 id="create-request-title" data-request-modal-title>{{ $isEditingRequest ? 'Edit Event Request' : 'Create Event Request' }}</h2>
                    <p>{{ $pendingRequestCount }} of 5 event requests are currently pending.</p>
                </div>
                <button type="button" aria-label="Close event request form" data-create-request-close>&times;</button>
            </header>
            <form
                class="department-request-form"
                method="POST"
                action="{{ $isEditingRequest ? route('department.event-requests.update', old('event_request_id')) : route('event.request.store') }}"
                enctype="multipart/form-data"
                data-event-request-form
                data-create-action="{{ route('event.request.store') }}"
                data-update-route-prefix="{{ url('/department/event-requests') }}/"
                data-availability-url="{{ route('event.request.availability') }}"
            >
                @csrf
                <input type="hidden" name="event_request_id" value="{{ old('event_request_id') }}" data-request-id-input>
                <input type="hidden" name="_method" value="PUT" data-request-method @disabled(! $isEditingRequest)>
                @if ($errors->any())
                    <div class="request-error-summary" role="alert">
                        <strong>Please review the event request:</strong>
                        <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                    </div>
                @endif

                <section class="department-request-section">
                    <div class="department-request-section-heading"><span>A</span><div><h3>Event Information</h3><p>Basic details of the event you are submitting.</p></div></div>
                    <div class="department-request-fields">
                        <label>Event Name *
                            <input name="title" value="{{ old('title') }}" maxlength="150" required>
                            @error('title')<small class="catalog-error">{{ $message }}</small>@enderror
                        </label>
                        <label>Event Type *
                            <select name="category" required data-event-category>
                                <option value="">Select event type</option>
                                @foreach ($eventCategories as $eventCategory)
                                    <option value="{{ $eventCategory }}" @selected(old('category') === $eventCategory)>{{ $eventCategory }}</option>
                                @endforeach
                            </select>
                            <input name="other_category" value="{{ old('other_category') }}" placeholder="Enter event type" maxlength="100" data-other-category @if (old('category') !== 'Other') hidden @endif>
                            @error('category')<small class="catalog-error">{{ $message }}</small>@enderror
                            @error('other_category')<small class="catalog-error">{{ $message }}</small>@enderror
                        </label>
                        <label class="department-request-full">Event Description *
                            <textarea name="description" rows="4" minlength="20" maxlength="2000" required>{{ old('description') }}</textarea>
                            @error('description')<small class="catalog-error">{{ $message }}</small>@enderror
                        </label>
                    </div>
                </section>

                <section class="department-request-section">
                    <div class="department-request-section-heading"><span>B</span><div><h3>Schedule and Venue</h3><p>Choose the event date, schedule, and location.</p></div></div>
                    <div class="department-request-fields">
                        <label>Event Date *
                            <input name="event_date" type="date" min="{{ now()->toDateString() }}" value="{{ old('event_date') }}" required data-event-date>
                            @error('event_date')<small class="catalog-error">{{ $message }}</small>@enderror
                        </label>
                        <label>Expected Number of Participants *
                            <input name="expected_participants" type="number" min="1" max="100000" value="{{ old('expected_participants') }}" required>
                            @error('expected_participants')<small class="catalog-error">{{ $message }}</small>@enderror
                        </label>
                        <label>Start Time *
                            <input name="start_time" type="time" value="{{ old('start_time') }}" required data-event-start>
                            @error('start_time')<small class="catalog-error">{{ $message }}</small>@enderror
                        </label>
                        <label>End Time *
                            <input name="end_time" type="time" value="{{ old('end_time') }}" required data-event-end>
                            @error('end_time')<small class="catalog-error">{{ $message }}</small>@enderror
                        </label>
                        <label class="department-request-full">Venue *
                            <select name="venue" required data-event-venue>
                                <option value="">Select venue</option>
                                @foreach ($venueSuggestions as $venueSuggestion)
                                    <option value="{{ $venueSuggestion === 'Others' ? '__other' : $venueSuggestion }}" @selected(old('venue') === ($venueSuggestion === 'Others' ? '__other' : $venueSuggestion))>{{ $venueSuggestion }}</option>
                                @endforeach
                            </select>
                            <input name="other_venue" value="{{ old('other_venue') }}" placeholder="Enter another venue" maxlength="150" data-other-venue @if (old('venue') !== '__other') hidden @endif>
                            <small class="department-venue-availability" data-venue-availability aria-live="polite"></small>
                            @error('venue')<small class="catalog-error">{{ $message }}</small>@enderror
                            @error('other_venue')<small class="catalog-error">{{ $message }}</small>@enderror
                        </label>
                        <div class="request-schedule-panel department-request-full" data-schedule-panel hidden>
                            <strong>Venue schedule for this date</strong>
                            <ul data-schedule-list></ul>
                        </div>
                    </div>
                </section>

                <section class="department-request-section">
                    <div class="department-request-section-heading"><span>C</span><div><h3>Equipment Requirements</h3><p>Select equipment from the currently available inventory.</p></div></div>
                    <details class="department-equipment-dropdown">
                        <summary>Select equipment (optional)<span aria-hidden="true">⌄</span></summary>
                        <div class="department-equipment-options">
                            @forelse ($equipmentOptions as $equipment)
                                <label><input type="checkbox" name="equipment[]" value="{{ $equipment->id }}" data-equipment-name="{{ $equipment->name }}" @checked(in_array($equipment->id, (array) old('equipment', []), true))><span>{{ $equipment->name }} <small>{{ $equipment->available_quantity }} available</small></span></label>
                            @empty
                                <p>No equipment is currently available to request.</p>
                            @endforelse
                        </div>
                    </details>
                    @error('equipment')<small class="catalog-error">{{ $message }}</small>@enderror
                    @error('equipment.*')<small class="catalog-error">{{ $message }}</small>@enderror
                </section>

                <section class="department-request-section">
                    <div class="department-request-section-heading"><span>D</span><div><h3>Supporting Documents *</h3><p>A supporting request letter is required. You may also attach an invitation letter, event proposal, program, or other supporting document.</p></div></div>
                    <div class="department-request-fields">
                        <label class="department-request-full">Upload Supporting Letter *
                            <input name="supporting_files[]" type="file" accept=".pdf,.doc,.docx,application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document" multiple data-supporting-files @required(! $isEditingRequest)>
                            <small data-existing-supporting-files hidden></small>
                            <small data-supporting-files-help>{{ $isEditingRequest ? 'Leave blank to keep your current documents. New uploads replace the existing documents.' : 'Required: at least one PDF, DOC, or DOCX · Up to 5 files, 10 MB each.' }}</small>
                            @error('supporting_files')<small class="catalog-error">{{ $message }}</small>@enderror
                            @error('supporting_files.*')<small class="catalog-error">{{ $message }}</small>@enderror
                        </label>
                        <label class="department-request-full">Additional Remarks
                            <textarea name="requester_remarks" rows="3" maxlength="2000">{{ old('requester_remarks') }}</textarea>
                            @error('requester_remarks')<small class="catalog-error">{{ $message }}</small>@enderror
                        </label>
                    </div>
                </section>
                <p class="department-request-required-note">* Required fields.</p>
                <footer class="department-request-actions">
                    <button class="button-secondary" type="button" data-create-request-close>Cancel</button>
                    <button class="button-primary" type="submit" data-request-submit-label>{{ $isEditingRequest ? 'Save Changes' : 'Submit Event Request' }}</button>
                </footer>
            </form>
        </section>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('js/event-request.js') }}" defer></script>
    <script src="{{ asset('js/department-event-request.js') }}" defer></script>
@endpush
