@extends('public.layout')

@section('title', $event->title)

@section('content')
<section class="details-hero">
    <div class="container details-breadcrumb">
        <a href="{{ route('events.index') }}">University Events</a>
        <span aria-hidden="true">/</span>
        <span>{{ $event->title }}</span>
    </div>
    <div class="container details-layout">
        <div class="details-copy">
            <span class="approved-badge details-approved {{ ! $event->starts_at->isFuture() && ! $event->ends_at->isPast() ? 'ongoing' : '' }}">{{ ! $event->starts_at->isFuture() && ! $event->ends_at->isPast() ? 'Ongoing now' : 'MISO Approved' }}</span>
            <span class="catalog-category">{{ $event->category }}</span>
            <h1>{{ $event->title }}</h1>
            <p>{{ $event->description }}</p>
            <dl class="details-facts">
                <div><dt>Date</dt><dd>{{ $event->starts_at->format('F d, Y') }}</dd></div>
                <div><dt>Time</dt><dd>{{ $event->starts_at->format('g:i A') }}–{{ $event->ends_at->format('g:i A') }}</dd></div>
                <div><dt>Venue</dt><dd>{{ $event->venue }}</dd></div>
                <div><dt>Organizing department</dt><dd>{{ $event->organizing_department }}</dd></div>
            </dl>
            <a class="button button-blue" href="{{ route('events.index') }}">Back to all events</a>
        </div>
        <div class="details-media">
            @if($event->image_path)
                <img src="{{ asset('storage/'.$event->image_path) }}" alt="{{ $event->title }}">
            @else
                <div class="event-image-placeholder details-placeholder" aria-hidden="true"><span>{{ strtoupper(substr($event->title, 0, 1)) }}</span></div>
            @endif
        </div>
    </div>
</section>
@endsection
