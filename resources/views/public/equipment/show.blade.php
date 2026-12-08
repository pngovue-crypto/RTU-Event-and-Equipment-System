@extends('public.layout')

@section('title', $equipment->name)

@section('content')
<section class="details-hero">
    <div class="container details-breadcrumb">
        <a href="{{ route('equipment.index') }}">School Equipment Catalog</a>
        <span aria-hidden="true">/</span>
        <span>{{ $equipment->name }}</span>
    </div>
    <div class="container equipment-details-layout">
        <div class="equipment-details-media">
            @if($equipment->image_path)
                <img src="{{ asset('storage/'.$equipment->image_path) }}" alt="{{ $equipment->name }}">
            @else
                <div class="equipment-image-placeholder" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none"><path d="M4 7.5 12 3l8 4.5v9L12 21l-8-4.5v-9Z" stroke="currentColor" stroke-width="1.5"/><path d="m4.5 7.8 7.5 4.4 7.5-4.4M12 12.2V21" stroke="currentColor" stroke-width="1.5"/></svg>
                </div>
            @endif
        </div>
        <div class="equipment-details-copy">
            @if(session('status'))
                <div class="catalog-status" role="status">{{ session('status') }}</div>
            @endif
            <span class="catalog-category">{{ $equipment->category }}</span>
            <h1>{{ $equipment->name }}</h1>
            <p>{{ $equipment->description }}</p>
            <dl class="details-facts equipment-facts">
                <div><dt>Availability status</dt><dd><span class="availability-badge status-{{ $equipment->availability_status }}">{{ ucfirst($equipment->availability_status) }}</span></dd></div>
                <div><dt>Available quantity</dt><dd>{{ $equipment->quantity }}</dd></div>
            </dl>
            <div class="details-actions">
                @auth
                    @if($equipment->availability_status !== 'unavailable' && $equipment->quantity > 0)
                        <a class="button button-blue" href="{{ route('equipment.request.create', $equipment) }}">Request Equipment</a>
                    @else
                        <button class="button button-disabled" type="button" disabled>Unavailable</button>
                    @endif
                @else
                    @if($equipment->availability_status !== 'unavailable' && $equipment->quantity > 0)
                        <a class="button button-blue" href="{{ route('login') }}">Sign in to Request</a>
                    @else
                        <button class="button button-disabled" type="button" disabled>Unavailable</button>
                    @endif
                @endauth
                <a class="button button-outline" href="{{ route('equipment.index') }}">Back to catalog</a>
            </div>
        </div>
    </div>
</section>
@endsection
