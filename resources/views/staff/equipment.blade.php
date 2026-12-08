@extends('admin.layout')
@section('title', 'Equipment')
@section('content')
<div class="page-heading equipment-page-heading">
    <div><p class="dashboard-eyebrow">INVENTORY MANAGEMENT</p><h2>Equipment</h2><p>Manage equipment records, availability, and inventory.</p></div>
    <button class="button-primary" type="button" data-open-equipment-modal>
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
        Add Equipment
    </button>
</div>
@if (session('status')) <div class="alert-success">{{ session('status') }}</div> @endif
@if ($errors->any()) <div class="alert-danger" role="alert">{{ $errors->first() }}</div> @endif

<div class="stats-grid equipment-summary-grid" aria-label="Equipment summary">
    <article class="stat-card equipment-summary-card">
        <span class="stat-card-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m3 7 9-4 9 4-9 4-9-4Zm0 0v10l9 4 9-4V7M12 11v10"/></svg></span>
        <span class="stat-card-copy"><small>Total equipment</small><strong>{{ number_format($equipmentStats['total_items']) }}</strong><span>Inventory records</span></span>
    </article>
    <article class="stat-card equipment-summary-card equipment-summary-available">
        <span class="stat-card-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m5 12 4 4L19 6"/></svg></span>
        <span class="stat-card-copy"><small>Available units</small><strong>{{ number_format($equipmentStats['available_units']) }}</strong><span>Ready for reservation</span></span>
    </article>
    <article class="stat-card equipment-summary-card equipment-summary-maintenance">
        <span class="stat-card-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M14.7 6.3a5 5 0 0 0-6.4 6.4L3 18l3 3 5.3-5.3a5 5 0 0 0 6.4-6.4L15 12l-3-3 2.7-2.7Z"/></svg></span>
        <span class="stat-card-copy"><small>Under maintenance</small><strong>{{ number_format($equipmentStats['maintenance_items']) }}</strong><span>Items needing attention</span></span>
    </article>
</div>

<div class="management-toolbar equipment-toolbar">
    <form class="management-filters equipment-search-form" method="GET" action="{{ route('staff.equipment') }}" data-live-search>
        <label class="management-search">
            <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></svg>
            <input name="search" value="{{ request('search') }}" placeholder="Search equipment..." aria-label="Search equipment" data-live-search-input>
        </label>
    </form>
</div>

<section class="panel equipment-records-panel">
    <div class="panel-header equipment-records-heading">
        <div><h3>Equipment Records</h3><p>{{ $equipment->total() }} total records</p></div>
    </div>
    <div class="management-table-scroll equipment-table-scroll">
        <table class="data-table management-table equipment-table">
            <thead><tr><th>Equipment ID</th><th>Equipment</th><th>Category</th><th>Date Added</th><th>Total</th><th>Available</th><th>Condition</th><th>Status</th><th>Actions</th></tr></thead>
            <tbody>
            @forelse ($equipment as $item)
                    <tr>
                        <td>EQ-{{ str_pad($item->id, 3, '0', STR_PAD_LEFT) }}</td>
                        <td>
                            <div class="equipment-record-summary">
                                <div class="equipment-record-image">
                                    @if ($item->image_path)
                                        <img src="{{ asset('storage/'.$item->image_path) }}" alt="" loading="lazy">
                                    @else
                                        <svg viewBox="0 0 48 48" aria-hidden="true"><path d="m6 15 18-9 18 9-18 9-18-9Zm0 0v19l18 9 18-9V15M24 24v19"/></svg>
                                    @endif
                                </div>
                                <span><strong>{{ $item->name }}</strong><small>{{ $item->description }}</small></span>
                            </div>
                        </td>
                        <td>{{ $item->category ?: 'Uncategorized' }}</td>
                        <td>{{ $item->created_at?->format('M j, Y') ?: '—' }}</td>
                        <td>{{ $item->quantity }}</td>
                        <td>{{ $item->available_quantity }}</td>
                        <td>{{ $item->condition ?: '—' }}</td>
                        <td><span class="badge equipment-status {{ $item->availability_status }}">{{ ucwords(str_replace('_', ' ', $item->availability_status)) }}</span></td>
                        <td class="actions">
                            @if ($item->borrowed_quantity === 0)
                                <form method="POST" action="{{ route('staff.equipment.archive', $item) }}" class="inline-form">
                                    @csrf
                                    @method('PATCH')
                                    <button class="table-action" type="submit">Archive</button>
                                </form>
                            @else
                                <span class="protected-label">Currently borrowed</span>
                            @endif
                        </td>
                    </tr>
            @empty
                <tr><td class="management-empty-state" colspan="9"><span class="empty-calendar-icon" aria-hidden="true">◇</span><strong>No equipment found</strong><small>Try a different search, or add your first equipment record.</small></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>
<div class="equipment-pagination">{{ $equipment->links() }}</div>

<div class="management-modal" data-equipment-modal hidden aria-hidden="true">
    <button class="management-modal-backdrop" type="button" data-equipment-close aria-label="Close equipment form"></button>
    <section class="management-dialog equipment-dialog" role="dialog" aria-modal="true" aria-labelledby="equipment-modal-title">
        <header class="management-dialog-header">
            <div><p>INVENTORY MANAGEMENT</p><h2 id="equipment-modal-title">Add Equipment</h2><span>Enter the equipment details to add it to inventory.</span></div>
            <button class="icon-button" type="button" data-equipment-close aria-label="Close"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m18 6-12 12M6 6l12 12"/></svg></button>
        </header>
        <form class="equipment-form" method="POST" action="{{ route('staff.equipment.store') }}" enctype="multipart/form-data" data-equipment-form>
            @csrf
            <div class="equipment-form-grid">
                <label>Name <span class="required-mark">*</span><input name="name" required maxlength="150" value="{{ old('name') }}"></label>
                <label>Category <span class="required-mark">*</span><input name="category" required maxlength="100" value="{{ old('category') }}"></label>
                <label>Quantity <span class="required-mark">*</span><input type="number" name="quantity" min="1" required value="{{ old('quantity', 1) }}"></label>
                <label>Condition <span class="required-mark">*</span><select name="condition" required><option value="Good" @selected(old('condition', 'Good') === 'Good')>Good</option><option value="Needs Maintenance" @selected(old('condition') === 'Needs Maintenance')>Needs Maintenance</option><option value="Damaged" @selected(old('condition') === 'Damaged')>Damaged</option></select></label>
                <label>Availability <span class="required-mark">*</span><select name="availability_status" required><option value="available" @selected(old('availability_status', 'available') === 'available')>Available</option><option value="borrowed" @selected(old('availability_status') === 'borrowed')>Borrowed</option><option value="reserved" @selected(old('availability_status') === 'reserved')>Reserved</option><option value="maintenance" @selected(old('availability_status') === 'maintenance')>Maintenance</option><option value="unavailable" @selected(old('availability_status') === 'unavailable')>Unavailable</option></select></label>
                <label>Equipment image <span class="field-optional">Optional · JPG, PNG, WEBP up to 4 MB</span><input type="file" name="image" accept="image/jpeg,image/png,image/webp" data-equipment-image></label>
                <div class="equipment-image-preview" data-equipment-preview hidden><img alt="Selected equipment preview" data-equipment-preview-image></div>
                <label class="equipment-form-wide">Description <span class="required-mark">*</span><textarea name="description" rows="4" required maxlength="2000">{{ old('description') }}</textarea></label>
            </div>
            <footer class="management-dialog-actions">
                <button class="button-secondary" type="button" data-equipment-close>Cancel</button>
                <button class="button-primary" type="submit">Save Equipment</button>
            </footer>
        </form>
    </section>
</div>
@push('scripts')<script src="{{ asset('js/equipment-management.js') }}" defer></script>@endpush
@endsection
