@extends('admin.layout')
@section('title', 'Excel Import')
@section('content')
<div class="page-heading"><div><h2>{{ $target === 'staff' ? 'Import MISO Staff' : 'Import Department Users' }}</h2><p>Upload a roster workbook with an ID number and matching email for each account. Users set their password after verifying their email.</p><a class="roster-template-link" href="{{ route('admin.imports.template', ['target' => $target]) }}">Download editable Excel template</a></div></div>
@if ($errors->has('file')) <div class="alert-danger" role="alert">{{ $errors->first('file') }}</div> @endif
<section class="panel import-panel">
<form class="import-form" method="POST" action="{{ route('admin.imports.preview', ['target' => $target]) }}" enctype="multipart/form-data" data-import-form>
    @csrf
    <div class="form-grid">
        <label class="import-dropzone" data-import-dropzone>
            <input class="import-file-input" type="file" name="file" accept=".xlsx,.xls,.csv" required data-import-file-input aria-describedby="import-file-help import-file-name">
            <span class="import-dropzone-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 16V4m0 0L7 9m5-5 5 5M4 16v4h16v-4"/></svg></span>
            <strong>Drop an Excel workbook here</strong>
            <span id="import-file-help">or choose a file · XLSX, XLS, or CSV · up to 10 MB</span>
            <span class="button-secondary import-browse-button" aria-hidden="true">Browse files</span>
            <span class="import-file-name" id="import-file-name" data-import-file-name>No file selected</span>
        </label>
        <label class="import-mode-field">Import Mode<small>Choose whether to add IDs that are not in the system or replace information for matching IDs.</small><select class="import-mode-select" name="mode"><option value="add" selected>Add new records</option><option value="replace">Replace existing records</option></select></label>
    </div>
    <div class="import-form-actions">
        <div class="import-progress" data-import-progress data-progress-message="Uploading workbook and preparing its preview. The preview will appear when the workbook is ready." role="status" aria-live="polite" hidden>
            <span class="import-progress-track" aria-hidden="true"><span></span></span>
            <span data-import-progress-text></span>
        </div>
        <button class="button-primary" type="submit" data-import-submit><span>Preview Import</span><span class="button-spinner" aria-hidden="true" hidden></span></button>
    </div>
</form>
</section>
@push('scripts')<script src="{{ asset('js/excel-import.js') }}" defer></script>@endpush
@endsection
