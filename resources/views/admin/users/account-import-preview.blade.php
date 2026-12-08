@extends('admin.layout')
@section('title', 'Review Account Import')
@section('content')
<div class="page-heading"><div><h2>Review Account Import</h2><p>{{ $filename }}</p></div></div>
<div class="import-summary-grid" aria-label="Workbook validation summary">
    <article class="import-summary-card"><small>Total records</small><strong>{{ number_format($summary['total']) }}</strong><span>Rows scanned</span></article>
    <article class="import-summary-card import-summary-ready"><small>Valid</small><strong>{{ number_format($summary['ready']) }}</strong><span>Ready to import</span></article>
    <article class="import-summary-card import-summary-duplicate"><small>Duplicates</small><strong>{{ number_format($summary['skipped']) }}</strong><span>Will be skipped</span></article>
    <article class="import-summary-card import-summary-invalid"><small>Invalid</small><strong>{{ number_format($summary['failed']) }}</strong><span>Need correction</span></article>
</div>
<p class="import-validation-note" role="status">Validation is complete. Review each row and its status before confirming the import.</p>
<section class="panel" style="margin-bottom:18px;overflow-x:auto">
    <table class="data-table">
        <thead><tr><th>Excel Row</th><th>Employee ID</th><th>Username</th><th>Role</th><th>Status</th><th>Details</th></tr></thead>
        <tbody>
        @foreach($rows as $row)
            <tr>
                <td>{{ $row['row_number'] }}</td>
                <td>{{ $row['employee_id'] ?: '—' }}</td>
                <td>{{ $row['username'] ?: '—' }}</td>
                <td>{{ $row['role_label'] ?: '—' }}</td>
                <td><span class="badge {{ $row['status'] }}">{{ ucfirst($row['status']) }}</span></td>
                <td>{{ $row['errors'] ? implode('; ', $row['errors']) : 'Ready to create' }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
</section>
<form method="POST" action="{{ route('admin.account-imports.confirm') }}">
    @csrf
    <label style="display:block;margin-bottom:14px"><input type="checkbox" name="confirmed" value="1" required> I reviewed these rows and confirm creating the valid accounts.</label>
    <button class="button-primary" type="submit">Confirm Import</button>
    <a class="button-secondary" href="{{ route('admin.account-imports.create') }}">Cancel</a>
</form>
@endsection
