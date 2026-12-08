@extends('admin.layout')
@section('title', 'Reports')
@section('content')
<div class="page-heading"><div><h2>Reports &amp; Analytics</h2><p>Database-backed event and equipment summaries.</p></div><a class="button-primary" href="{{ route('admin.reports.export') }}">Export CSV</a></div>
<form class="toolbar" method="GET"><input class="search-input" type="date" name="from" value="{{ request('from') }}"><input class="search-input" type="date" name="to" value="{{ request('to') }}"><button class="button-primary" type="submit">Filter</button></form>
<div class="stats-grid">
<div class="stat-card"><strong>{{ $eventRequests->count() }}</strong><span>Total Event Requests</span></div>
<div class="stat-card"><strong>{{ $eventRequests->where('status','approved')->count() }}</strong><span>Approved Events</span></div>
<div class="stat-card"><strong>{{ $eventRequests->where('status','pending')->count() }}</strong><span>Pending Events</span></div>
<div class="stat-card"><strong>{{ $equipmentRequests->where('status','borrowed')->count() }}</strong><span>Currently Borrowed</span></div>
<div class="stat-card"><strong>{{ $equipmentRequests->where('status','returned')->count() }}</strong><span>Returned Equipment</span></div>
</div>
<div class="admin-grid">
<section class="panel"><div class="panel-header"><h3>Top Borrowed Equipment</h3></div><table class="data-table"><thead><tr><th>Equipment</th><th>Transactions</th><th>Quantity</th></tr></thead><tbody>@forelse($topEquipment as $item)<tr><td>{{ $item->equipment?->name ?: 'Equipment' }}</td><td>{{ $item->transaction_count }}</td><td>{{ $item->total_quantity }}</td></tr>@empty<tr><td colspan="3">No borrowing data.</td></tr>@endforelse</tbody></table></section>
<section class="panel"><div class="panel-header"><h3>Recent Activity</h3></div><table class="data-table"><tbody>@foreach($recentActivity as $log)<tr><td><strong>{{ $log->action }}</strong><br><small>{{ $log->created_at->format('Y-m-d g:i A') }}</small></td></tr>@endforeach</tbody></table></section>
</div>
@endsection
