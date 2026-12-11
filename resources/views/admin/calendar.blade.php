@extends('admin.layout')
@section('title', 'Calendar')
@section('content')
<div class="page-heading"><div><h2>{{ $month->format('F Y') }}</h2><p>Database-driven event reservation calendar.</p></div><div><a class="button-primary" href="?month={{ $month->copy()->subMonth()->format('Y-m') }}">‹ Previous</a> <a class="button-primary" href="?month={{ $month->copy()->addMonth()->format('Y-m') }}">Next ›</a></div></div>
<div style="display:flex;gap:12px;margin-bottom:12px"><span class="badge approved">Approved</span><span class="badge ongoing">Ongoing</span><span class="badge pending">Pending</span><span class="badge rejected">Rejected</span><span class="badge" style="background:#eee;color:#666">Cancelled</span></div>
<section class="panel" style="padding:14px">
<div style="display:grid;grid-template-columns:repeat(7,minmax(100px,1fr));gap:8px">
@for($date=$month->copy()->startOfMonth()->startOfWeek(Sunday); $date <= $month->copy()->endOfMonth()->endOfWeek(Saturday); $date->addDay())
<div style="min-height:110px;padding:8px;border:1px solid #edf0f5;border-radius:8px;opacity:{{ $date->month === $month->month ? 1 : .45 }}">
    <strong>{{ $date->day }}</strong>
    @foreach($eventsByDate[$date->format('Y-m-d')] ?? [] as $event)
        <div class="badge {{ $event['status'] }}" style="display:block;margin-top:6px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis" title="{{ $event['title'] }} — {{ $event['venue'] }}">{{ $event['title'] }}</div>
    @endforeach
</div>
@endfor
</div>
</section>
@endsection
