@extends('admin.layout')
@section('title', 'Import Accounts')
@section('content')
<div class="page-heading"><div><h2>Import Accounts</h2><p>Upload an Excel workbook and review every row before creating accounts.</p></div></div>
@if (session('status')) <div class="alert-success">{{ session('status') }}</div> @endif
@if ($errors->any()) <div class="alert-danger">{{ $errors->first() }}</div> @endif
<div style="display:flex;gap:10px;margin-bottom:16px;flex-wrap:wrap">
    <a class="button-secondary" href="{{ route('admin.account-imports.template') }}">Download Excel Template</a>
    <a class="button-secondary" href="{{ route('admin.account-imports.history') }}">Import History</a>
</div>
<section class="panel import-panel">
    <form class="import-form" method="POST" action="{{ route('admin.account-imports.preview') }}" enctype="multipart/form-data" data-import-form>
        @csrf
        <label class="import-dropzone" data-import-dropzone>
            <input class="import-file-input" type="file" name="file" accept=".xlsx,.xls" required data-import-file-input aria-describedby="account-import-file-help account-import-file-name">
            <span class="import-dropzone-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 16V4m0 0L7 9m5-5 5 5M4 16v4h16v-4"/></svg></span>
            <strong>Drop an Excel workbook here</strong>
            <span id="account-import-file-help">or choose a file · XLSX or XLS · up to 10 MB</span>
            <span class="button-secondary import-browse-button" aria-hidden="true">Browse files</span>
            <span class="import-file-name" id="account-import-file-name" data-import-file-name>No file selected</span>
        </label>
        <p>Required columns: employee_id, username, password, role. Admin accounts cannot be imported.</p>
        <div class="import-form-actions">
            <div class="import-progress" data-import-progress data-progress-message="Uploading workbook and validating records. The preview will appear when the scan is complete." role="status" aria-live="polite" hidden>
                <span class="import-progress-track" aria-hidden="true"><span></span></span>
                <span data-import-progress-text></span>
            </div>
            <button class="button-primary" type="submit" data-import-submit><span>Preview Import</span><span class="button-spinner" aria-hidden="true" hidden></span></button>
        </div>
    </form>
</section>
@push('scripts')<script src="{{ asset('js/excel-import.js') }}" defer></script>@endpush
@endsection
