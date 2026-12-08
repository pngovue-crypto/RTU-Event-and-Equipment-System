@extends('admin.layout')
@section('title', 'Import Results')
@section('content')
<div class="page-heading"><div><h2>Import Results</h2><p>{{ $importBatch->filename }} · {{ $importBatch->created_at->format('Y-m-d g:i A') }}</p></div><a href="{{ route('admin.account-imports.history') }}">Back to history</a></div>
<div class="toolbar"><span>{{ $importBatch->total_rows }} rows</span><span>{{ $importBatch->successful_records }} successful</span><span>{{ $importBatch->skipped_count }} skipped</span><span>{{ $importBatch->failed_records }} failed</span></div>
<section class="panel" style="overflow-x:auto">
    <table class="data-table">
        <thead><tr><th>Excel Row</th><th>Employee ID</th><th>Username</th><th>Status</th><th>Error Details</th></tr></thead>
        <tbody>
        @forelse($rows as $row)
            <tr>
                <td>{{ $row->row_number }}</td>
                <td>{{ $row->account_id ?: '—' }}</td>
                <td>{{ $row->username ?: '—' }}</td>
                <td><span class="badge {{ $row->status }}">{{ ucfirst($row->status) }}</span></td>
                <td>{{ $row->error_message ?: '—' }}</td>
            </tr>
        @empty
            <tr><td colspan="5">No row results found.</td></tr>
        @endforelse
        </tbody>
    </table>
</section>
<div style="margin-top:16px">{{ $rows->links() }}</div>
@endsection
