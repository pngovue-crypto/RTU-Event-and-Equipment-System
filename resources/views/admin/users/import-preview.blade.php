@extends('admin.layout')
@section('title', 'Import Preview')
@section('content')
<div class="page-heading"><div><h2>Import Preview</h2><p>{{ $filename }} · {{ $mode }}</p></div></div>
<form method="POST" action="{{ route('admin.imports.confirm', ['target' => $target]) }}">@csrf
@foreach($sheets as $sheet)
<details class="panel" style="margin-bottom:18px" open>
    <summary class="panel-header" style="cursor:pointer"><h3>{{ $sheet['name'] }} <span class="badge">{{ $sheet['total_rows'] }} rows</span></h3></summary>
    <div style="overflow-x:auto;padding:0 22px 18px">
        <table class="data-table">
            <thead><tr>@foreach($sheet['headers'] as $headerIndex => $header)<th>{{ $header ?: 'Column '.($headerIndex+1) }}</th>@endforeach</tr></thead>
            <tbody>@foreach(array_slice($sheet['rows'],0,10) as $row)<tr>@foreach($sheet['headers'] as $headerIndex => $header)<td>{{ $row['values'][$headerIndex] ?? '' }}</td>@endforeach</tr>@endforeach</tbody>
        </table>
    </div>
</details>
@endforeach
<p style="color:#7d8ca3">{{ $target === 'staff' ? 'Staff ID, full name, and a valid Gmail address are required. The system assigns each account the staff role and creates the account date automatically.' : 'Dep ID, first name, last name, department, and a valid Gmail address are required. Worksheet names assign the user role.' }}</p>
@if($mode === 'replace')
<label style="display:flex;gap:8px;align-items:center;margin:12px 0;color:#6b1d1d">
    <input type="checkbox" name="replace_confirmed" value="1" required>
    I confirm replacing the matching existing account records with this workbook.
</label>
@endif
<button class="button-primary" type="submit">Confirm Import</button>
</form>
@endsection
