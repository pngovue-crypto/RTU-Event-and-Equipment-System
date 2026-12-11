@extends('public.layout')

@section('title', 'Submit Event Request')

@section('content')
<section class="catalog-section request-section">
    <div class="container request-layout">
        <div class="request-heading">
            <span class="eyebrow"><span class="eyebrow-dot"></span> University event request</span>
            <h1>Submit an Event Request</h1>
            <p>Provide your event details for MISO review. The event will only appear publicly after approval and publication.</p>
            <p class="request-department-badge">Submitting for <strong>{{ auth()->user()->department }}</strong></p>
            <p class="request-pending-note">{{ $pendingRequestCount }} of 5 event requests are currently pending.</p>
        </div>
        <form class="request-form" method="POST" action="{{ route('event.request.store') }}" enctype="multipart/form-data" data-event-request-form data-availability-url="{{ route('event.request.availability') }}">
            @csrf
            @if ($errors->any())
                <div class="request-error-summary" role="alert">
                    <strong>Please review the event request:</strong>
                    <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                </div>
            @endif

            <section class="request-form-section">
                <h2>A. Event Information</h2>
                <p>Basic details of the event you are submitting.</p>
                <div class="filter-field"><label for="title">Event Name *</label><input id="title" name="title" value="{{ old('title') }}" maxlength="150" required>@error('title')<p class="catalog-error">{{ $message }}</p>@enderror</div>
                <div class="filter-field"><label for="category">Event Type *</label><select id="category" name="category" required data-event-category>
                    <option value="">Select event type</option>
                    @foreach ($eventCategories as $eventCategory)
                        <option value="{{ $eventCategory }}" @selected(old('category') === $eventCategory)>{{ $eventCategory }}</option>
                    @endforeach
                </select>
                    <input id="other_category" name="other_category" value="{{ old('other_category') }}" placeholder="Enter event type" maxlength="100" data-other-category @if(old('category') !== 'Other') hidden @endif>
                    @error('category')<p class="catalog-error">{{ $message }}</p>@enderror
                    @error('other_category')<p class="catalog-error">{{ $message }}</p>@enderror
                </div>
                <div class="filter-field"><label for="description">Event Description *</label><textarea id="description" name="description" rows="4" minlength="20" maxlength="2000" required>{{ old('description') }}</textarea>@error('description')<p class="catalog-error">{{ $message }}</p>@enderror</div>
            </section>

            <section class="request-form-section">
                <h2>B. Schedule and Venue</h2>
                <div class="filter-field"><label for="event_date">Event Date *</label><input id="event_date" name="event_date" type="date" min="{{ now()->toDateString() }}" value="{{ old('event_date') }}" required data-event-date>@error('event_date')<p class="catalog-error">{{ $message }}</p>@enderror</div>
                <div class="request-time-grid">
                    <div class="filter-field"><label for="start_time">Start Time *</label><input id="start_time" name="start_time" type="time" value="{{ old('start_time') }}" required data-event-start>@error('start_time')<p class="catalog-error">{{ $message }}</p>@enderror</div>
                    <div class="filter-field"><label for="end_time">End Time *</label><input id="end_time" name="end_time" type="time" value="{{ old('end_time') }}" required data-event-end>@error('end_time')<p class="catalog-error">{{ $message }}</p>@enderror</div>
                </div>
                <div class="filter-field"><label for="venue">Venue *</label><select id="venue" name="venue" required data-event-venue>
                    <option value="">Select venue</option>
                    @foreach ($venueSuggestions as $venueSuggestion)
                        <option value="{{ $venueSuggestion === 'Others' ? '__other' : $venueSuggestion }}" @selected(old('venue') === ($venueSuggestion === 'Others' ? '__other' : $venueSuggestion))>{{ $venueSuggestion }}</option>
                    @endforeach
                </select>
                    <input id="other_venue" name="other_venue" value="{{ old('other_venue') }}" placeholder="Enter another venue" maxlength="150" data-other-venue @if(old('venue') !== '__other') hidden @endif>
                    <p class="catalog-error" data-venue-availability aria-live="polite"></p>
                    @error('venue')<p class="catalog-error">{{ $message }}</p>@enderror
                    @error('other_venue')<p class="catalog-error">{{ $message }}</p>@enderror
                </div>
                <div class="filter-field"><label for="expected_participants">Expected Number of Participants *</label><input id="expected_participants" name="expected_participants" type="number" min="100" max="100000" value="{{ old('expected_participants') }}" required><small class="participant-minimum-hint">Minimum 100 participants.</small>@error('expected_participants')<p class="catalog-error">{{ $message }}</p>@enderror</div>
                <div class="request-schedule-panel" data-schedule-panel hidden>
                    <div class="request-schedule-heading">
                        <span class="request-schedule-heading-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg></span>
                        <div><strong>Venue schedule for this date</strong><small>Review existing requests and approved bookings before submitting.</small></div>
                    </div>
                    <ul data-schedule-list></ul>
                </div>
            </section>

            <section class="request-form-section">
                <h2>C. Equipment Requirements</h2>
                <p>Select any equipment currently available for your event.</p>
                <details class="request-equipment-picker">
                    <summary>Select equipment (optional)<span aria-hidden="true">⌄</span></summary>
                    <div class="request-equipment-options">
                        @forelse ($equipmentOptions as $equipment)
                            <label><input type="checkbox" name="equipment[]" value="{{ $equipment->id }}" @checked(in_array($equipment->id, (array) old('equipment', []), true))><span>{{ $equipment->name }} <small>{{ $equipment->available_quantity }} available</small></span></label>
                        @empty
                            <p>No equipment is currently available to request.</p>
                        @endforelse
                    </div>
                </details>
                @error('equipment')<p class="catalog-error">{{ $message }}</p>@enderror
                @error('equipment.*')<p class="catalog-error">{{ $message }}</p>@enderror
            </section>

            <section class="request-form-section">
                <h2>D. Supporting Documents *</h2>
                <div class="filter-field">
                    <label for="supporting_files">Upload Supporting Letter *</label>
                    <p class="request-help-text">A supporting request letter is required. You may also attach an invitation letter, event proposal, program, or other supporting document.</p>
                    <input id="supporting_files" name="supporting_files[]" type="file" accept=".pdf,.doc,.docx,application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document" multiple required>
                    <small>Required: at least one PDF, DOC, or DOCX · Up to 5 files, 10 MB each.</small>
                    @error('supporting_files')<p class="catalog-error">{{ $message }}</p>@enderror
                    @error('supporting_files.*')<p class="catalog-error">{{ $message }}</p>@enderror
                </div>
                <div class="filter-field"><label for="requester_remarks">Additional Remarks</label><textarea id="requester_remarks" name="requester_remarks" rows="3" maxlength="2000">{{ old('requester_remarks') }}</textarea>@error('requester_remarks')<p class="catalog-error">{{ $message }}</p>@enderror</div>
            </section>

            <p class="request-required-note">* Required fields.</p>
            <div class="details-actions">
                <button class="button button-blue" type="submit">Submit Event Request</button>
                <a class="button button-outline" href="{{ route('events.index') }}">Cancel</a>
            </div>
        </form>
    </div>
</section>
@endsection

@push('scripts')
    <script src="{{ asset('js/event-request.js') }}" defer></script>
@endpush
