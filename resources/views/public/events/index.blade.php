@extends('public.layout')

@section('title', 'University Events')

@section('content')
<section class="catalog-hero">
    <div class="catalog-hero-pattern" aria-hidden="true"></div>
    <div class="container catalog-hero-inner">
        <div>
            <span class="eyebrow eyebrow-light"><span class="eyebrow-dot"></span> MISO approved calendar</span>
            <h1>University Events</h1>
            <p>Discover upcoming university activities, academic programs, and institutional events approved by MISO.</p>
        </div>
        <a class="button button-gold" href="{{ url('/#events') }}">Back to landing preview</a>
    </div>
</section>

<section class="catalog-section">
    <div class="container">
        <form class="catalog-filters" method="GET" action="{{ route('events.index') }}">
            <div class="search-field">
                <label for="event-search">Search events</label>
                <input id="event-search" name="q" type="search" value="{{ request('q') }}" placeholder="Title, description, department, or venue">
                <button type="submit" aria-label="Search events">
                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="10.5" cy="10.5" r="5.5" stroke="currentColor" stroke-width="1.8"/><path d="m15 15 4 4" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                </button>
            </div>
            <div class="filter-field">
                <label for="event-category">Event category</label>
                <select id="event-category" name="category">
                    <option value="">All categories</option>
                    @foreach($categories as $category)
                        <option value="{{ $category }}" @selected(request('category') === $category)>{{ $category }}</option>
                    @endforeach
                </select>
            </div>
            <div class="filter-field">
                <label for="event-department">Organizing department</label>
                <select id="event-department" name="department">
                    <option value="">All departments</option>
                    @foreach($departments as $department)
                        <option value="{{ $department }}" @selected(request('department') === $department)>{{ $department }}</option>
                    @endforeach
                </select>
            </div>
            <div class="filter-field">
                <label for="event-date">Event date</label>
                <input id="event-date" name="date" type="date" value="{{ request('date') }}">
            </div>
            <div class="filter-field">
                <label for="event-status">Event status</label>
                <select id="event-status" name="status">
                    <option value="">All public events</option>
                    <option value="upcoming" @selected(request('status') === 'upcoming')>Upcoming</option>
                    <option value="past" @selected(request('status') === 'past')>Past</option>
                </select>
            </div>
            <div class="filter-field">
                <label for="event-sort">Sort by</label>
                <select id="event-sort" name="sort">
                    <option value="upcoming" @selected(request('sort', 'upcoming') === 'upcoming')>Upcoming first</option>
                    <option value="newest" @selected(request('sort') === 'newest')>Newest added</option>
                </select>
            </div>
            <div class="filter-actions">
                <button class="button button-blue" type="submit">Search</button>
                <a class="clear-filters" href="{{ route('events.index') }}">Clear filters</a>
            </div>
        </form>

        @php($hasFilters = collect(['q', 'category', 'department', 'date', 'status', 'sort'])->contains(fn ($key) => request()->filled($key)))

        @if($events->count())
            <div class="catalog-result-heading">
                <p><strong>{{ $events->total() }}</strong> approved public {{ \Illuminate\Support\Str::plural('event', $events->total()) }}</p>
            </div>
            <div class="public-event-grid">
                @foreach($events as $event)
                    <article class="public-event-card">
                        <div class="public-event-image">
                            @if($event->image_path)
                                <img src="{{ asset('storage/'.$event->image_path) }}" alt="{{ $event->title }}">
                            @else
                                <div class="event-image-placeholder" aria-hidden="true"><span>{{ strtoupper(substr($event->title, 0, 1)) }}</span></div>
                            @endif
                            <span class="approved-badge {{ ! $event->starts_at->isFuture() && ! $event->ends_at->isPast() ? 'ongoing' : '' }}">{{ ! $event->starts_at->isFuture() && ! $event->ends_at->isPast() ? 'Ongoing now' : 'MISO Approved' }}</span>
                            <span class="event-date-badge"><strong>{{ $event->starts_at->format('d') }}</strong><small>{{ $event->starts_at->format('M') }}</small></span>
                        </div>
                        <div class="public-event-content">
                            <span class="catalog-category">{{ $event->category }}</span>
                            <h2><a href="{{ route('events.show', $event) }}">{{ $event->title }}</a></h2>
                            <p>{{ \Illuminate\Support\Str::limit($event->description, 118) }}</p>
                            <dl class="event-detail-list">
                                <div><dt>Date</dt><dd>{{ $event->starts_at->format('F d, Y') }}</dd></div>
                                <div><dt>Time</dt><dd>{{ $event->starts_at->format('g:i A') }}–{{ $event->ends_at->format('g:i A') }}</dd></div>
                                <div><dt>Venue</dt><dd>{{ $event->venue }}</dd></div>
                                <div><dt>Department</dt><dd>{{ $event->organizing_department }}</dd></div>
                            </dl>
                            <a class="card-action" href="{{ route('events.show', $event) }}">View Event <span aria-hidden="true">↗</span></a>
                        </div>
                    </article>
                @endforeach
            </div>
            <div class="catalog-pagination">{{ $events->links() }}</div>
        @elseif($hasFilters)
            <div class="catalog-empty">
                <span class="catalog-empty-icon" aria-hidden="true">⌕</span>
                <h2>No Events Match Your Search</h2>
                <p>Try adjusting your search keywords or filters to find other events.</p>
                <a class="button button-blue" href="{{ route('events.index') }}">Clear Filters</a>
            </div>
        @else
            <div class="catalog-empty">
                <span class="catalog-empty-icon" aria-hidden="true">◷</span>
                <h2>No Approved Events Found</h2>
                <p>There are currently no approved university events available. New events will appear here once they have been reviewed and published by MISO.</p>
            </div>
        @endif
    </div>
</section>
@endsection
