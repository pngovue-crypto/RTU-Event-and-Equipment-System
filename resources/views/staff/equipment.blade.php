@extends('admin.layout')
@section('title', 'Equipment')
@section('content')
<div class="page-heading equipment-page-heading">
    <div><p class="dashboard-eyebrow">INVENTORY MANAGEMENT</p><h2>Equipment</h2><p>{{ $isAdmin ? 'Manage inventory, categories, and voided equipment.' : 'Browse equipment records and current condition.' }}</p></div>
    @if ($isAdmin)
        <div class="equipment-admin-actions">
            <button class="button-secondary" type="button" data-voided-open>Voided Equipment</button>
            <button class="button-secondary equipment-condition-reports-open" type="button" data-condition-reports-open>
                Equipment Reports
                @if ($pendingEquipmentConditionReportCount > 0)<span>{{ min($pendingEquipmentConditionReportCount, 99) }}</span>@endif
            </button>
            <button class="button-primary" type="button" data-open-equipment-modal>
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                Add Equipment
            </button>
        </div>
    @endif
</div>
@if (session('status') && ! session('equipment_success_modal'))
    <div class="management-toast equipment-feedback-toast" role="status" aria-live="polite" data-equipment-toast>
        <span class="admin-feedback-toast-icon" aria-hidden="true">✓</span>
        <span>{{ session('status') }}</span>
        <button type="button" aria-label="Dismiss notification" data-equipment-toast-close>&times;</button>
    </div>
@endif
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
    <form class="management-filters equipment-search-form" method="GET" action="{{ route($isAdmin ? 'admin.equipment' : 'staff.equipment') }}" data-equipment-search-form>
        <label class="management-search">
            <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></svg>
            <input name="search" value="{{ request('search') }}" placeholder="Search equipment..." aria-label="Search equipment" data-equipment-search-input>
        </label>
        <label class="equipment-filter-field"><span>Category</span>
            <select name="category" data-equipment-auto-filter><option value="">All categories</option>@foreach ($categories as $category)<option value="{{ $category->name }}" @selected(request('category') === $category->name)>{{ $category->name }}</option>@endforeach</select>
        </label>
        <label class="equipment-filter-field"><span>Condition</span>
            <select name="condition" data-equipment-auto-filter><option value="">All conditions</option>@foreach (['Good', 'Needs Maintenance', 'Damaged'] as $condition)<option value="{{ $condition }}" @selected(request('condition') === $condition)>{{ $condition }}</option>@endforeach</select>
        </label>
        <label class="equipment-filter-field"><span>Availability</span>
            <select name="availability" data-equipment-auto-filter><option value="">All statuses</option>@foreach ($equipmentStatusOptions as $value)<option value="{{ $value }}" @selected(request('availability') === $value)>{{ ucfirst($value) }}</option>@endforeach</select>
        </label>
        @if (request()->hasAny(['search', 'category', 'condition', 'availability']))
            <a class="equipment-filter-clear" href="{{ route($isAdmin ? 'admin.equipment' : 'staff.equipment') }}">Clear</a>
        @endif
        <button class="button-secondary equipment-report-open" type="button" data-equipment-report-open aria-label="Open equipment analytics report" title="Equipment analytics">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 19V9m5 10V5m5 14v-7m5 7V8M2 21h20"/></svg>
        </button>
    </form>
</div>

<section class="panel equipment-records-panel">
    <div class="panel-header equipment-records-heading">
        <div><h3>Equipment Records</h3><p>{{ $equipment->total() }} total records</p></div>
        @if ($isAdmin)<button class="equipment-category-manage-link" type="button" data-categories-open>Manage Categories</button>@endif
    </div>
    <div class="management-table-scroll equipment-table-scroll">
        <table class="data-table management-table equipment-table">
            <thead><tr><th>Equipment ID</th><th>Equipment</th><th>Description</th><th>Category</th><th>Date Added</th><th>Total</th><th>Available</th><th>Maintenance</th><th>Condition</th><th>Status</th><th>Actions</th></tr></thead>
            <tbody>
            @forelse ($equipment as $item)
                <tr>
                    <td data-label="Equipment ID">EQ-{{ str_pad($item->id, 3, '0', STR_PAD_LEFT) }}</td>
                    <td data-label="Equipment">
                        <div class="equipment-record-summary">
                            <div class="equipment-record-image">
                                @if ($item->image_path)
                                    <img src="{{ asset('storage/'.$item->image_path) }}" alt="" loading="lazy" data-equipment-record-image>
                                    <svg viewBox="0 0 48 48" aria-hidden="true" data-equipment-record-image-fallback hidden><path d="m6 15 18-9 18 9-18 9-18-9Zm0 0v19l18 9 18-9V15M24 24v19"/></svg>
                                @else
                                    <svg viewBox="0 0 48 48" aria-hidden="true"><path d="m6 15 18-9 18 9-18 9-18-9Zm0 0v19l18 9 18-9V15M24 24v19"/></svg>
                                @endif
                            </div>
                            <span><strong>{{ $item->name }}</strong></span>
                        </div>
                    </td>
                    <td class="equipment-description-cell" data-label="Description">{{ $item->description ?: 'No description provided' }}</td>
                    <td data-label="Category">{{ $item->category ?: 'Uncategorized' }}</td>
                    <td data-label="Date Added">{{ $item->created_at?->format('M j, Y') ?: '—' }}</td>
                    <td data-label="Total">{{ $item->quantity }}</td>
                    <td data-label="Available">{{ $item->available_quantity }}</td>
                    <td data-label="Maintenance">{{ $item->maintenance_quantity }}</td>
                    <td data-label="Condition">{{ $item->condition ?: '—' }}</td>
                    <td data-label="Status"><span class="badge equipment-status {{ $item->availability_status }}">{{ ucwords(str_replace('_', ' ', $item->availability_status)) }}</span></td>
                    <td class="actions equipment-record-actions" data-label="Actions">
                        @if ($isAdmin)
                            <button class="table-action equipment-icon-action equipment-edit-button" type="button"
                                data-equipment-edit-open
                                data-equipment-id="{{ $item->id }}"
                                data-equipment-name="{{ $item->name }}"
                                data-equipment-description="{{ $item->description }}"
                                data-equipment-category="{{ $item->category }}"
                                data-equipment-quantity="{{ $item->quantity }}"
                                data-equipment-maintenance-quantity="{{ $item->maintenance_quantity }}"
                                data-equipment-condition="{{ $item->condition }}"
                                data-equipment-availability="{{ $item->availability_status }}"
                                data-equipment-image-url="{{ $item->image_path ? asset('storage/'.$item->image_path) : '' }}"
                                data-equipment-update-url="{{ route('admin.equipment.update', $item) }}"
                                aria-label="Edit {{ $item->name }}" title="Edit equipment">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m14 5 5 5M4 20l4.5-1 10-10a2.1 2.1 0 0 0-3-3l-10 10L4 20Z"/></svg>
                            </button>
                            <button class="table-action equipment-icon-action equipment-void-button" type="button" data-void-open data-void-url="{{ route('admin.equipment.void', $item) }}" data-equipment-name="{{ $item->name }}" aria-label="Void {{ $item->name }}" title="Void equipment">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3m3 0-1 13H7L6 7m4 4v5m4-5v5"/></svg>
                            </button>
                        @else
                            <button class="table-action equipment-icon-action equipment-edit-button" type="button"
                                data-equipment-edit-open
                                data-equipment-id="{{ $item->id }}"
                                data-equipment-name="{{ $item->name }}"
                                data-equipment-description="{{ $item->description }}"
                                data-equipment-category="{{ $item->category }}"
                                data-equipment-quantity="{{ $item->quantity }}"
                                data-equipment-maintenance-quantity="{{ $item->maintenance_quantity }}"
                                data-equipment-condition="{{ $item->condition }}"
                                data-equipment-availability="{{ $item->availability_status }}"
                                data-equipment-image-url="{{ $item->image_path ? asset('storage/'.$item->image_path) : '' }}"
                                data-equipment-update-url="{{ route('staff.equipment.update', $item) }}"
                                aria-label="Edit {{ $item->name }}" title="Edit equipment">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m14 5 5 5M4 20l4.5-1 10-10a2.1 2.1 0 0 0-3-3l-10 10L4 20Z"/></svg>
                            </button>
                            <button class="table-action equipment-icon-action equipment-condition-report-button" type="button"
                                data-equipment-condition-report-open
                                data-report-url="{{ route('staff.equipment-condition-reports.store', $item) }}"
                                data-equipment-name="{{ $item->name }}"
                                aria-label="Report a condition issue for {{ $item->name }}" title="Report condition issue">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 9v4m0 4h.01M10.3 3.9 2.9 17a2 2 0 0 0 1.7 3h14.8a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/></svg>
                            </button>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td class="management-empty-state" colspan="11"><span class="empty-calendar-icon" aria-hidden="true">◇</span><strong>No equipment found</strong><small>Try different filters, or add equipment to inventory.</small></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>
<div class="equipment-pagination">{{ $equipment->links() }}</div>

@if ($isAdmin)
<div class="management-modal" data-equipment-modal hidden aria-hidden="true">
    <button class="management-modal-backdrop" type="button" data-equipment-close aria-label="Close equipment form"></button>
    <section class="management-dialog equipment-dialog" role="dialog" aria-modal="true" aria-labelledby="equipment-modal-title">
        <header class="management-dialog-header">
            <div><p>INVENTORY MANAGEMENT</p><h2 id="equipment-modal-title">Add Equipment</h2><span>New equipment starts in good condition and available.</span></div>
            <button class="icon-button" type="button" data-equipment-close aria-label="Close"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m18 6-12 12M6 6l12 12"/></svg></button>
        </header>
        <form class="equipment-form" method="POST" action="{{ route('admin.equipment.store') }}" enctype="multipart/form-data" data-equipment-form data-loading-feedback-form>
            @csrf
            <div class="equipment-form-grid">
                <label>Name <span class="required-mark">*</span><input name="name" required maxlength="150" value="{{ old('name') }}"></label>
                <label>Category <span class="required-mark">*</span>
                    <select name="category" required data-equipment-category>
                        <option value="">Choose a category</option>
                        @foreach ($categories as $category)<option value="{{ $category->name }}" @selected(old('category') === $category->name)>{{ $category->name }}</option>@endforeach
                        <option value="__other__" @selected(old('category') === '__other__')>Others — add a category</option>
                    </select>
                </label>
                <label class="equipment-other-category" data-other-category-field hidden>New category name <span class="required-mark">*</span><input name="other_category" maxlength="100" value="{{ old('other_category') }}" data-other-category></label>
                <label>Quantity <span class="required-mark">*</span><input type="number" name="quantity" min="1" required value="{{ old('quantity', 1) }}"></label>
                <label>Condition <span class="field-optional">Set automatically for new equipment</span><input value="Good" disabled aria-label="Condition defaults to Good"></label>
                <label>Equipment image <span class="field-optional">Optional · JPG, PNG, WEBP up to 4 MB</span><input type="file" name="image" accept="image/jpeg,image/png,image/webp" data-equipment-image></label>
                <div class="equipment-image-tools" data-equipment-image-tools hidden>
                    <div class="equipment-image-preview" data-equipment-preview>
                        <img alt="Selected equipment preview" data-equipment-preview-image>
                        <span class="equipment-image-scan-overlay" data-image-scan-overlay hidden><i></i><strong>Scanning background…</strong></span>
                    </div>
                    <div class="equipment-image-tool-actions">
                        <button class="button-secondary" type="button" data-equipment-image-scan>Scan &amp; remove background</button>
                        <button class="button-secondary" type="button" data-equipment-image-restore hidden>Use original</button>
                    </div>
                    <p class="equipment-image-scan-status" data-image-scan-status aria-live="polite">Local approximate cleanup works best with a plain background. Review the image before saving.</p>
                </div>
                <label class="equipment-form-wide">Description <span class="field-optional">Optional</span><textarea name="description" rows="4" maxlength="2000">{{ old('description') }}</textarea></label>
            </div>
            <footer class="management-dialog-actions">
                <button class="button-secondary" type="button" data-equipment-close>Cancel</button>
                <button class="button-primary" type="submit" data-loading-label="Saving equipment…">Save Equipment</button>
            </footer>
        </form>
    </section>
</div>

<div class="management-modal" data-void-modal hidden aria-hidden="true">
    <button class="management-modal-backdrop" type="button" data-void-close aria-label="Close void confirmation"></button>
    <section class="management-dialog" role="dialog" aria-modal="true" aria-labelledby="void-equipment-title">
        <header class="management-dialog-header"><div><p>INVENTORY MANAGEMENT</p><h2 id="void-equipment-title">Void Equipment</h2><span data-void-equipment-name></span></div><button class="icon-button" type="button" data-void-close aria-label="Close">&times;</button></header>
        <form method="POST" action="" data-void-form>
            @csrf @method('PATCH')
            <label class="equipment-modal-field">Reason for voiding <span class="required-mark">*</span><textarea name="reason" minlength="3" maxlength="255" rows="3" required></textarea></label>
            <footer class="management-dialog-actions"><button class="button-secondary" type="button" data-void-close>Cancel</button><button class="button-primary equipment-danger-button" type="submit">Void Equipment</button></footer>
        </form>
    </section>
</div>

<div class="management-modal" data-voided-modal hidden aria-hidden="true">
    <button class="management-modal-backdrop" type="button" data-voided-close aria-label="Close voided equipment"></button>
    <section class="management-dialog equipment-category-dialog" role="dialog" aria-modal="true" aria-labelledby="voided-equipment-title">
        <header class="management-dialog-header"><div><p>INVENTORY MANAGEMENT</p><h2 id="voided-equipment-title">Voided Equipment</h2><span>Restore an item to make it visible and available again.</span></div><button class="icon-button" type="button" data-voided-close aria-label="Close">&times;</button></header>
        <label class="voided-equipment-search"><input type="search" placeholder="Search voided equipment..." aria-label="Search voided equipment" data-voided-search></label>
        <div class="voided-equipment-list">
            @forelse ($voidedEquipment as $item)
                <article class="voided-equipment-item" data-voided-search-item>
                    <div><strong>{{ $item->name }}</strong><span>{{ $item->category }} · {{ $item->voided_at?->format('M j, Y g:i A') }}</span><small>Reason: {{ $item->void_reason }}</small></div>
                    <form method="POST" action="{{ route('admin.equipment.restore', $item) }}">@csrf @method('PATCH')<button class="button-secondary" type="submit">Restore</button></form>
                </article>
            @empty
                <p class="equipment-modal-empty">No voided equipment to restore.</p>
            @endforelse
            <p class="equipment-modal-empty" data-voided-search-empty hidden>No matching voided equipment.</p>
        </div>
        @if ($voidedEquipment instanceof \Illuminate\Contracts\Pagination\Paginator)<div class="equipment-pagination">{{ $voidedEquipment->links() }}</div>@endif
        <footer class="management-dialog-actions"><button class="button-secondary" type="button" data-voided-close>Close</button></footer>
    </section>
</div>

<div class="management-modal" data-categories-modal hidden aria-hidden="true">
    <button class="management-modal-backdrop" type="button" data-categories-close aria-label="Close categories"></button>
    <section class="management-dialog equipment-category-dialog" role="dialog" aria-modal="true" aria-labelledby="equipment-categories-title">
        <header class="management-dialog-header"><div><p>INVENTORY SETTINGS</p><h2 id="equipment-categories-title">Equipment Categories</h2><span>Suggested categories are protected; only custom categories can be removed.</span></div><button class="icon-button" type="button" data-categories-close aria-label="Close">&times;</button></header>
        <form class="equipment-category-create" method="POST" action="{{ route('admin.equipment.categories.store') }}">@csrf<label for="equipment-category-new">Add category</label><div><input id="equipment-category-new" name="name" maxlength="100" required placeholder="e.g. Laboratory Equipment"><button class="button-primary" type="submit">Add</button></div></form>
        <div class="equipment-category-list">
            @foreach ($categories as $category)
                <article><span><strong>{{ $category->name }}</strong><small>{{ $category->is_system ? 'Suggested category' : 'Custom category' }} · {{ $category->equipment_count }} equipment</small></span>
                    @if (! $category->is_system)
                        @if ($category->equipment_count === 0)
                            <form method="POST" action="{{ route('admin.equipment.categories.destroy', $category) }}">@csrf @method('DELETE')<button class="table-action equipment-category-remove" type="submit">Remove</button></form>
                        @else
                            <span class="protected-label">In use</span>
                        @endif
                    @else
                        <span class="protected-label">Protected</span>
                    @endif
                </article>
            @endforeach
        </div>
        <footer class="management-dialog-actions"><button class="button-secondary" type="button" data-categories-close>Close</button></footer>
    </section>
</div>

<div class="management-modal equipment-condition-reports-modal" data-condition-reports-modal hidden aria-hidden="true">
    <button class="management-modal-backdrop" type="button" data-condition-reports-close aria-label="Close equipment reports"></button>
    <section class="management-dialog equipment-condition-reports-dialog" role="dialog" aria-modal="true" aria-labelledby="equipment-condition-reports-title">
        <header class="management-dialog-header"><div><p>INVENTORY REVIEW</p><h2 id="equipment-condition-reports-title">Equipment Condition Reports</h2><span>Reports stay pending until an administrator reviews them. Item availability is not changed by a report.</span></div><button class="icon-button" type="button" data-condition-reports-close aria-label="Close"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m18 6-12 12M6 6l12 12"/></svg></button></header>
        <div class="equipment-condition-report-list">
            @forelse ($equipmentConditionReports as $conditionReport)
                <article class="equipment-condition-report-card">
                    <div class="equipment-condition-report-copy">
                        <div><strong>{{ $conditionReport->equipment?->name ?: 'Equipment' }}</strong><span class="badge {{ $conditionReport->status }}">{{ ucfirst($conditionReport->status) }}</span></div>
                        <p><b>Reason:</b> {{ $conditionReport->reason }}</p>
                        @if ($conditionReport->note)<p><b>Note:</b> {{ $conditionReport->note }}</p>@endif
                        <small>Reported by {{ $conditionReport->user?->name ?: 'MISO staff' }} · {{ $conditionReport->created_at?->format('M j, Y g:i A') }}</small>
                        @if ($conditionReport->reviewed_at)<small>Reviewed by {{ $conditionReport->reviewedBy?->name ?: 'Administrator' }} · {{ $conditionReport->reviewed_at->format('M j, Y g:i A') }}</small>@endif
                    </div>
                    @if ($conditionReport->status === 'pending')
                        <form method="POST" action="{{ route('admin.equipment-condition-reports.review', $conditionReport) }}">@csrf @method('PATCH')<button class="button-secondary" type="submit">Mark Reviewed</button></form>
                    @endif
                </article>
            @empty
                <p class="equipment-modal-empty">No equipment condition reports have been submitted.</p>
            @endforelse
        </div>
        <footer class="management-dialog-actions"><button class="button-secondary" type="button" data-condition-reports-close>Close</button></footer>
    </section>
</div>

@endif

<div class="management-modal" data-equipment-edit-modal hidden aria-hidden="true">
    <button class="management-modal-backdrop" type="button" data-equipment-edit-close aria-label="Close equipment editor"></button>
    <section class="management-dialog equipment-dialog" role="dialog" aria-modal="true" aria-labelledby="equipment-edit-title">
        <header class="management-dialog-header">
            <div><p>INVENTORY MANAGEMENT</p><h2 id="equipment-edit-title">Edit Equipment</h2><span>Update equipment details, availability, and maintenance units.</span></div>
            <button class="icon-button" type="button" data-equipment-edit-close aria-label="Close"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m18 6-12 12M6 6l12 12"/></svg></button>
        </header>
        <form class="equipment-form" method="POST" action="" enctype="multipart/form-data" data-equipment-edit-form data-loading-feedback-form>
            @csrf @method('PUT')
            <div class="equipment-form-grid equipment-edit-form-grid">
                <label>Name <span class="required-mark">*</span><input name="name" required maxlength="150" data-edit-name></label>
                <label>Category <span class="required-mark">*</span>
                    <select name="category" required data-edit-category>
                        @foreach ($categories as $category)<option value="{{ $category->name }}">{{ $category->name }}</option>@endforeach
                    </select>
                </label>
                <label>Total quantity <span class="required-mark">*</span><input type="number" name="quantity" min="1" required data-edit-quantity></label>
                <label>Maintenance quantity <span class="field-optional">Units currently unavailable for repair</span><input type="number" name="maintenance_quantity" min="0" required data-edit-maintenance-quantity></label>
                <label>Condition <span class="required-mark">*</span>
                    <select name="condition" required data-edit-condition><option>Good</option><option>Needs Maintenance</option><option>Damaged</option></select>
                </label>
                <label>Availability <span class="required-mark">*</span>
                    <select name="availability_status" required data-edit-availability>
                        <option value="available">Available</option><option value="borrowed">Borrowed</option><option value="reserved">Reserved</option><option value="maintenance">Maintenance</option><option value="unavailable">Unavailable</option>
                    </select>
                </label>
                <label class="equipment-form-wide">Replace image <span class="field-optional">Optional · JPG, PNG, WEBP up to 4 MB</span><input type="file" name="image" accept="image/jpeg,image/png,image/webp" data-edit-image></label>
                <div class="equipment-edit-image-preview" data-edit-image-preview-wrap hidden><img alt="Equipment image preview" data-edit-image-preview></div>
                <label class="equipment-form-wide">Description <span class="field-optional">Optional</span><textarea name="description" rows="4" maxlength="2000" data-edit-description></textarea></label>
            </div>
            <footer class="management-dialog-actions">
                <button class="button-secondary" type="button" data-equipment-edit-close>Cancel</button>
                <button class="button-primary" type="submit" data-loading-label="Saving changes…">Save Changes</button>
            </footer>
        </form>
    </section>
</div>

@unless ($isAdmin)
<div class="management-modal" data-equipment-condition-report-modal hidden aria-hidden="true">
    <button class="management-modal-backdrop" type="button" data-equipment-condition-report-close aria-label="Close condition report"></button>
    <section class="management-dialog equipment-condition-form-dialog" role="dialog" aria-modal="true" aria-labelledby="equipment-condition-report-title">
        <header class="management-dialog-header"><div><p>INVENTORY REVIEW</p><h2 id="equipment-condition-report-title">Report Equipment Condition</h2><span data-condition-report-equipment-name></span></div><button class="icon-button" type="button" data-equipment-condition-report-close aria-label="Close"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m18 6-12 12M6 6l12 12"/></svg></button></header>
        <form method="POST" action="" data-equipment-condition-report-form data-loading-feedback-form>
            @csrf
            <label class="equipment-modal-field">Reason <span class="required-mark">*</span>
                <select name="reason" required><option value="">Choose a reason</option><option>Needs Maintenance</option><option>Damaged</option><option>Missing Parts</option><option>Other</option></select>
            </label>
            <label class="equipment-modal-field">Note <span class="field-optional">Optional</span><textarea name="note" rows="4" maxlength="1000" placeholder="Add any useful details for the administrator"></textarea></label>
            <footer class="management-dialog-actions"><button class="button-secondary" type="button" data-equipment-condition-report-close>Cancel</button><button class="button-primary" type="submit" data-loading-label="Sending report…">Send Report</button></footer>
        </form>
    </section>
</div>
@endunless

<div class="event-workflow-modal equipment-report-modal" data-equipment-report-modal hidden aria-hidden="true" data-report-url="{{ route($isAdmin ? 'admin.equipment-reports.data' : 'staff.equipment-reports.data') }}" data-export-url="{{ route($isAdmin ? 'admin.equipment-reports.export' : 'staff.equipment-reports.export') }}">
    <section class="event-workflow-dialog equipment-report-dialog" role="dialog" aria-modal="true" aria-labelledby="equipment-report-title">
        <header><div><p class="dashboard-eyebrow">INVENTORY ANALYTICS</p><h2 id="equipment-report-title">Equipment Performance Report</h2><p>Borrowing activity, equipment condition, and reservation trends.</p></div><button type="button" aria-label="Close report" data-equipment-report-close>&times;</button></header>
        <form class="equipment-report-filters" data-equipment-report-filters>
            <label>Period<select name="period"><option value="daily">Daily</option><option value="weekly">Weekly</option><option value="monthly" selected>Monthly</option><option value="yearly">Yearly</option></select></label>
            <label>From<input type="date" name="from"></label>
            <label>To<input type="date" name="to"></label>
            <button class="button-primary" type="submit">Apply</button>
        </form>
        <div class="equipment-report-content" data-equipment-report-content>
            <p class="equipment-report-loading">Choose a period or date range to load inventory analytics.</p>
        </div>
        <footer class="equipment-report-actions"><a class="button-secondary" href="#" data-equipment-report-export>Save CSV</a><button class="button-primary" type="button" data-equipment-report-print>Print Report</button></footer>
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
    <script src="{{ asset('js/equipment-management.js') }}" defer></script>
    <script src="{{ asset('js/equipment-report.js') }}" defer></script>
    <script src="{{ asset('js/equipment-feedback.js') }}" defer></script>
@endpush
@endsection
