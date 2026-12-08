@extends('admin.layout')
@section('title', 'Account Import History')
@section('content')
<div class="page-heading"><div><h2>Account Import History</h2><p>Previous account workbook imports and their row results.</p></div><a class="button-primary" href="{{ route('admin.account-imports.create') }}">New Import</a></div>
<section class="panel" style="overflow-x:auto">
    <table class="data-table">
        <thead><tr><th>Workbook</th><th>Imported</th><th>Total</th><th>Successful</th><th>Skipped</th><th>Failed</th><th></th></tr></thead>
        <tbody>
        @forelse($imports as $import)
            <tr>
                <td>{{ $import->filename }}</td>
                <td>{{ $import->created_at->format('Y-m-d g:i A') }}</td>
                <td>{{ $import->total_rows }}</td>
                <td>{{ $import->successful_records }}</td>
                <td>{{ $import->skipped_count }}</td>
                <td>{{ $import->failed_records }}</td>
                <td><a href="{{ route('admin.account-imports.show', $import) }}">Details</a></td>
            </tr>
        @empty
            <tr><td colspan="7">No account imports found.</td></tr>
        @endforelse
        </tbody>
    </table>
</section>
<div style="margin-top:16px">{{ $imports->links() }}</div>
@endsection
