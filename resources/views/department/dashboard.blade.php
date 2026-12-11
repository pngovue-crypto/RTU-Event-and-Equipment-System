@extends('admin.layout')

@section('title', 'Department Dashboard')

@section('content')
    @php
        $user = auth()->user();
        $greeting = now()->hour < 12 ? 'Good morning' : (now()->hour < 17 ? 'Good afternoon' : 'Good evening');
        $firstName = $user->first_name ?: explode(' ', trim($user->name), 2)[0];
    @endphp

    <div class="page-heading dashboard-heading department-dashboard-heading">
        <div>
            <p class="dashboard-eyebrow">EVENTORA · DEPARTMENT PORTAL</p>
            <h2>{{ $greeting }}, {{ $firstName }}</h2>
            <p>{{ auth()->user()->department ?: 'Your department' }} · Track requests and explore campus resources.</p>
        </div>
        <div class="department-dashboard-actions">
            <button class="button-secondary" type="button" data-history-open data-history-url="{{ route('department.activity-history') }}">Recent Activity History</button>
            <a class="button-primary" href="{{ route('department.approved-events') }}">Browse Approved Events</a>
        </div>
    </div>
    @if ($personalPreferences['dashboard']['quick_access'] !== [])
        <nav class="dashboard-quick-access" aria-label="Quick access">
            @foreach ($personalPreferences['dashboard']['quick_access'] as $shortcut)
                @if ($shortcut === 'events')<a href="{{ route('department.approved-events') }}">Approved events</a>@endif
                @if ($shortcut === 'equipment')<a href="{{ route('department.equipment') }}">Equipment</a>@endif
            @endforeach
        </nav>
    @endif

    @if (session('status'))
        <div class="alert-success" role="status">{{ session('status') }}</div>
    @endif

    @if (in_array('stats', $personalPreferences['dashboard']['widgets'], true))
    <div class="stats-grid" id="request-stats">
        <article class="stat-card dashboard-stat-card stat-equipment">
            <span class="stat-card-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m3 7 9-4 9 4-9 4-9-4Zm0 0v10l9 4 9-4V7M12 11v10"/></svg></span>
            <span class="stat-card-copy"><small>Equipment Units Borrowed</small><strong class="stat-value">{{ number_format($stats['borrowed_units']) }}</strong><span>Currently borrowed</span></span>
        </article>
        <article class="stat-card dashboard-stat-card stat-events">
            <span class="stat-card-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M8 2v4m8-4v4M3 10h18M5 4h14a2 2 0 0 1 2 2v14H3V6a2 2 0 0 1 2-2Z"/></svg></span>
            <span class="stat-card-copy"><small>Event Requests</small><strong class="stat-value">{{ number_format($stats['event_requests']) }}</strong><span>Submitted by your account</span></span>
        </article>
        <article class="stat-card dashboard-stat-card stat-staff">
            <span class="stat-card-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg></span>
            <span class="stat-card-copy"><small>Pending Requests</small><strong class="stat-value">{{ number_format($stats['pending_requests']) }}</strong><span>Events and equipment</span></span>
        </article>
        <article class="stat-card dashboard-stat-card stat-departments">
            <span class="stat-card-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m3 7 9-4 9 4-9 4-9-4Zm0 0v10l9 4 9-4V7M12 11v10"/></svg></span>
            <span class="stat-card-copy"><small>Available Equipment</small><strong class="stat-value">{{ number_format($stats['available_equipment']) }}</strong><span>Units ready to request</span></span>
        </article>
    </div>
    @endif

    @if (in_array('equipment', $personalPreferences['dashboard']['widgets'], true))
    <section class="panel department-equipment-panel">
        <div class="panel-header dashboard-panel-heading">
            <div><h3>Available Equipment</h3><p>Items ready for department requests</p></div>
            <a href="{{ route('department.equipment') }}">Browse all <span aria-hidden="true">↗</span></a>
        </div>
        @if ($equipment->isNotEmpty())
            <div class="department-equipment-grid">
                @foreach ($equipment as $item)
                    <article class="department-equipment-card">
                        <div class="department-equipment-image">
                            @if ($item->image_path)
                                <img src="{{ asset('storage/'.$item->image_path) }}" alt="{{ $item->name }}" loading="lazy">
                            @else
                                <svg viewBox="0 0 48 48" aria-hidden="true"><path d="m6 15 18-9 18 9-18 9-18-9Zm0 0v19l18 9 18-9V15M24 24v19"/></svg>
                            @endif
                        </div>
                        <div class="department-equipment-details">
                            <span class="department-equipment-category">{{ $item->category ?: 'Equipment' }}</span>
                            <h4>{{ $item->name }}</h4>
                            <p>{{ number_format($item->available_quantity) }} {{ $item->available_quantity === 1 ? 'unit' : 'units' }} available</p>
                        </div>
                        <a class="button-primary department-equipment-action" href="{{ route('department.equipment', ['search' => $item->name]) }}">View Details</a>
                    </article>
                @endforeach
            </div>
        @else
            <div class="dashboard-empty-state">
                <span class="empty-calendar-icon" aria-hidden="true">◇</span>
                <strong>No equipment available right now</strong>
                <p>Check back later for equipment ready to request.</p>
            </div>
        @endif
    </section>
    @endif

    <div class="event-workflow-modal department-history-modal" data-history-modal data-history-url="{{ route('department.activity-history') }}" hidden>
        <section class="event-workflow-dialog" role="dialog" aria-modal="true" aria-labelledby="history-title">
            <header>
                <div><h2 id="history-title">Recent Activity History</h2><p>Search and filter your event and equipment requests.</p></div>
                <button type="button" aria-label="Close activity history" data-history-close>&times;</button>
            </header>
            <form class="event-history-filters" data-history-filters>
                <label>Search<input type="search" name="q" placeholder="Search event ID, event name, or venue"></label>
                <label>Request type
                    <select name="type">
                        <option value="event" selected>Event requests</option>
                        <option value="equipment">Equipment requests</option>
                    </select>
                </label>
                <label>From<input type="date" name="from_date"></label>
                <label>To<input type="date" name="to_date"></label>
                <button class="button-primary" type="submit">Apply Filters</button>
            </form>
            <div class="event-history-table-wrap">
                <table class="data-table">
                    <thead data-history-header></thead>
                    <tbody data-history-records><tr><td colspan="10">Open history to load your event requests.</td></tr></tbody>
                </table>
            </div>
            <p class="event-history-error" role="status" data-history-error></p>
        </section>
    </div>
    @push('scripts')
        <script src="{{ asset('js/department-history.js') }}" defer></script>
    @endpush
@endsection
