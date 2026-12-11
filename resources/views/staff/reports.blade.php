<div>
    <!-- When there is no desire, all things are at peace. - Laozi -->
</div>
@extends('admin.layout')
@section('title', 'Reports')
@section('content')
<div class="page-heading staff-reports-heading">
    <div><p class="dashboard-eyebrow">MISO · REPORTING</p><h2>Reports</h2><p>Choose an operations area to open its report tools.</p></div>
</div>
<div class="staff-report-hub-grid">
    @if (auth()->user()->hasPermission('events.review'))
        <a class="staff-report-hub-card" href="{{ route('staff.events') }}">
            <span class="staff-report-hub-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M8 2v4m8-4v4M3 10h18M5 4h14a2 2 0 0 1 2 2v14H3V6a2 2 0 0 1 2-2Z"/><path d="M8 14h3m-3 4h8"/></svg></span>
            <span><strong>Event Reports</strong><small>Open Event Requests and its reporting tools.</small></span>
            <span class="staff-report-hub-link">Open <span aria-hidden="true">↗</span></span>
        </a>
    @endif
    @if (auth()->user()->hasPermission('equipment.manage'))
        <a class="staff-report-hub-card" href="{{ route('staff.equipment-requests') }}">
            <span class="staff-report-hub-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m3 7 9-4 9 4-9 4-9-4Zm0 0v10l9 4 9-4V7M12 11v10"/></svg></span>
            <span><strong>Equipment Request Reports</strong><small>Open Equipment Requests and borrowing analytics.</small></span>
            <span class="staff-report-hub-link">Open <span aria-hidden="true">↗</span></span>
        </a>
        <a class="staff-report-hub-card" href="{{ route('staff.equipment') }}">
            <span class="staff-report-hub-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 19V5m0 14h17M8 15l3-4 3 2 5-7"/></svg></span>
            <span><strong>Equipment Inventory Reports</strong><small>Open Equipment and its inventory reporting tools.</small></span>
            <span class="staff-report-hub-link">Open <span aria-hidden="true">↗</span></span>
        </a>
    @endif
    @unless (auth()->user()->hasPermission('events.review') || auth()->user()->hasPermission('equipment.manage'))
        <section class="panel staff-report-hub-empty">No report tools are available for this account.</section>
    @endunless
</div>
@endsection
