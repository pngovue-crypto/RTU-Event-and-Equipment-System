@extends('public.layout')

@section('title', 'Request '.$equipment->name)

@section('content')
<section class="catalog-section request-section">
    <div class="container request-layout">
        <div class="request-heading">
            <span class="eyebrow"><span class="eyebrow-dot"></span> Equipment reservation</span>
            <h1>Request {{ $equipment->name }}</h1>
            <p>Submit the quantity, date, and purpose of your university event or academic activity.</p>
        </div>
        <form class="request-form" method="POST" action="{{ route('equipment.request.store', $equipment) }}">
            @csrf
            <div class="filter-field">
                <label for="quantity">Quantity needed</label>
                <input id="quantity" name="quantity" type="number" min="1" max="{{ $equipment->quantity }}" value="{{ old('quantity', 1) }}" required>
                @error('quantity')<p class="catalog-error">{{ $message }}</p>@enderror
            </div>
            <div class="filter-field">
                <label for="needed_on">Needed on</label>
                <input id="needed_on" name="needed_on" type="date" min="{{ now()->toDateString() }}" value="{{ old('needed_on') }}" required>
                @error('needed_on')<p class="catalog-error">{{ $message }}</p>@enderror
            </div>
            <div class="filter-field">
                <label for="purpose">Event or activity purpose</label>
                <textarea id="purpose" name="purpose" rows="5" required>{{ old('purpose') }}</textarea>
                @error('purpose')<p class="catalog-error">{{ $message }}</p>@enderror
            </div>
            <div class="details-actions">
                <button class="button button-blue" type="submit">Submit Request</button>
                <a class="button button-outline" href="{{ route('equipment.show', $equipment) }}">Cancel</a>
            </div>
        </form>
    </div>
</section>
@endsection
