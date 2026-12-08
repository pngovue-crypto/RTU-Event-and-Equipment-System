@extends('public.layout')

@section('title', 'School Equipment Catalog')

@section('content')
<section class="catalog-hero">
    <div class="catalog-hero-pattern" aria-hidden="true"></div>
    <div class="container catalog-hero-inner">
        <div>
            <span class="eyebrow eyebrow-light"><span class="eyebrow-dot"></span> University resources</span>
            <h1>School Equipment Catalog</h1>
            <p>Browse the equipment and resources available for university events and academic activities.</p>
        </div>
        <a class="button button-gold" href="{{ url('/#equipment') }}">Back to landing preview</a>
    </div>
</section>

<section class="catalog-section">
    <div class="container">
        <form class="catalog-filters equipment-filters" method="GET" action="{{ route('equipment.index') }}">
            <div class="search-field">
                <label for="equipment-search">Search equipment</label>
                <input id="equipment-search" name="q" type="search" value="{{ request('q') }}" placeholder="Name, description, or category">
                <button type="submit" aria-label="Search equipment">
                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="10.5" cy="10.5" r="5.5" stroke="currentColor" stroke-width="1.8"/><path d="m15 15 4 4" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                </button>
            </div>
            <div class="filter-field">
                <label for="equipment-category">Equipment category</label>
                <select id="equipment-category" name="category">
                    <option value="">All categories</option>
                    @foreach($categories as $category)
                        <option value="{{ $category }}" @selected(request('category') === $category)>{{ $category }}</option>
                    @endforeach
                </select>
            </div>
            <div class="filter-field">
                <label for="equipment-status">Availability status</label>
                <select id="equipment-status" name="status">
                    <option value="">All statuses</option>
                    <option value="available" @selected(request('status') === 'available')>Available</option>
                    <option value="limited" @selected(request('status') === 'limited')>Limited</option>
                    <option value="unavailable" @selected(request('status') === 'unavailable')>Unavailable</option>
                </select>
            </div>
            <div class="filter-field">
                <label for="equipment-quantity">Available quantity</label>
                <select id="equipment-quantity" name="quantity">
                    <option value="">Any quantity</option>
                    <option value="1" @selected(request('quantity') === '1')>Exactly 1 available</option>
                    <option value="more" @selected(request('quantity') === 'more')>More than 1 available</option>
                </select>
            </div>
            <div class="filter-field">
                <label for="equipment-sort">Sort by</label>
                <select id="equipment-sort" name="sort">
                    <option value="name" @selected(request('sort', 'name') === 'name')>Equipment name</option>
                    <option value="quantity" @selected(request('sort') === 'quantity')>Quantity: high to low</option>
                    <option value="newest" @selected(request('sort') === 'newest')>Newest added</option>
                </select>
            </div>
            <div class="filter-actions">
                <button class="button button-blue" type="submit">Search</button>
                <a class="clear-filters" href="{{ route('equipment.index') }}">Clear filters</a>
            </div>
        </form>

        @php($hasFilters = collect(['q', 'category', 'status', 'quantity', 'sort'])->contains(fn ($key) => request()->filled($key)))

        @if($equipment->count())
            <div class="catalog-result-heading">
                <p><strong>{{ $equipment->total() }}</strong> public {{ \Illuminate\Support\Str::plural('equipment item', $equipment->total()) }}</p>
            </div>
            <div class="equipment-grid">
                @foreach($equipment as $item)
                    <article class="equipment-card">
                        <div class="equipment-card-image">
                            @if($item->image_path)
                                <img src="{{ asset('storage/'.$item->image_path) }}" alt="{{ $item->name }}">
                            @else
                                <div class="equipment-image-placeholder" aria-hidden="true">
                                    <svg viewBox="0 0 24 24" fill="none"><path d="M4 7.5 12 3l8 4.5v9L12 21l-8-4.5v-9Z" stroke="currentColor" stroke-width="1.5"/><path d="m4.5 7.8 7.5 4.4 7.5-4.4M12 12.2V21" stroke="currentColor" stroke-width="1.5"/></svg>
                                </div>
                            @endif
                            <span class="availability-badge status-{{ $item->availability_status }}">{{ ucfirst($item->availability_status) }}</span>
                        </div>
                        <div class="equipment-card-content">
                            <span class="catalog-category">{{ $item->category }}</span>
                            <h2><a href="{{ route('equipment.show', $item) }}">{{ $item->name }}</a></h2>
                            <p>{{ \Illuminate\Support\Str::limit($item->description, 105) }}</p>
                            <span class="quantity-label">Available quantity: <strong>{{ $item->quantity }}</strong></span>
                            <div class="equipment-card-actions">
                                <a class="card-action" href="{{ route('equipment.show', $item) }}">View Details</a>
                                @if($item->availability_status !== 'unavailable' && $item->quantity > 0)
                                    <a class="button button-small button-blue" href="{{ route('equipment.request.create', $item) }}">Request Equipment</a>
                                @else
                                    <button class="button button-small button-disabled" type="button" disabled>Unavailable</button>
                                @endif
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>
            <div class="catalog-pagination">{{ $equipment->links() }}</div>
        @elseif($hasFilters)
            <div class="catalog-empty">
                <span class="catalog-empty-icon" aria-hidden="true">⌕</span>
                <h2>No Equipment Matches Your Search</h2>
                <p>Try changing your search keywords or selected filters.</p>
                <a class="button button-blue" href="{{ route('equipment.index') }}">Clear Filters</a>
            </div>
        @else
            <div class="catalog-empty">
                <span class="catalog-empty-icon" aria-hidden="true">▣</span>
                <h2>No Equipment Available Yet</h2>
                <p>Currently, there are no equipment items available for public viewing. Please check back later as new equipment may be added by the MISO administrator.</p>
            </div>
        @endif
    </div>
</section>
@endsection
