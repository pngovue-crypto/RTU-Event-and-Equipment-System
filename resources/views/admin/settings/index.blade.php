@extends('admin.layout')
@section('title', 'System Settings')
@section('content')
<div class="system-settings-page">
    <div class="page-heading">
        <div><h2>System Settings</h2><p>Manage global configuration separately from each user’s personal preferences.</p></div>
    </div>
    @if ($errors->any())
        <div class="system-settings-errors" role="alert">
            <strong>Some settings could not be saved.</strong>
            <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif
    @if (session('toast'))<div class="system-settings-success" role="status">{{ session('toast') }}</div>@endif

    <nav class="system-settings-nav" aria-label="System settings sections">
        <a href="#branding">Branding</a><a href="#audit">Audit logs</a><a href="#backups">Backups</a><a href="#maintenance">Maintenance</a>
    </nav>

    <form class="system-settings-form" method="POST" action="{{ route('admin.settings.update') }}" enctype="multipart/form-data">
        @csrf
        @method('PUT')

        <section class="system-settings-card" id="branding">
            <header><span>A</span><div><h3>Appearance &amp; Branding</h3><p>Set the system-wide default. Individual users can keep their own theme selection.</p></div></header>
            <div class="system-settings-fields">
                <label>Primary color<input type="color" name="appearance[primary_color]" value="{{ old('appearance.primary_color', $settings['appearance']['primary_color']) }}"></label>
                <label>Secondary color<input type="color" name="appearance[secondary_color]" value="{{ old('appearance.secondary_color', $settings['appearance']['secondary_color']) }}"></label>
                <label>Default system theme<select name="appearance[default_theme]">@foreach (['light', 'dark', 'system'] as $theme)<option value="{{ $theme }}" @selected(old('appearance.default_theme', $settings['appearance']['default_theme']) === $theme)>{{ ucfirst($theme) }}</option>@endforeach</select></label>
                <fieldset class="system-settings-choice"><legend>Available themes</legend>
                    @foreach (['light' => 'Light mode', 'dark' => 'Dark mode'] as $value => $label)
                        <label><input type="checkbox" name="appearance[enabled_themes][]" value="{{ $value }}" @checked(in_array($value, old('appearance.enabled_themes', $settings['appearance']['enabled_themes']), true))>{{ $label }}</label>
                    @endforeach
                </fieldset>
                <div class="wide system-settings-appearance-actions">
                    <button class="button-secondary" type="button" data-restore-original-theme data-primary-color="#123b79" data-secondary-color="#d4a428" data-default-theme="light" data-enabled-themes="light,dark">Restore original theme</button>
                    <small>Resets the palette and default theme. Save System Settings to apply the changes.</small>
                </div>
            </div>
        </section>

        <section class="system-settings-card" id="audit">
            <header><span>B</span><div><h3>Audit Logs</h3><p>Use the existing system activity log with its filters and export features.</p></div></header>
            <div class="system-settings-shortcuts"><button class="button-secondary" type="button" data-activity-logs-open>Open All User Activity Logs</button></div>
        </section>

        <section class="system-settings-card" id="backups">
            <header><span>C</span><div><h3>Backup &amp; Data Management</h3><p>Backups are stored privately on the server, not in the public web directory.</p></div></header>
            <div class="system-settings-fields">
                <label class="system-settings-toggle"><span><strong>Automatic database backups</strong><small>The scheduler must be running for automatic backups to execute.</small></span><span class="profile-switch"><input type="hidden" name="backup[schedule_enabled]" value="0"><input type="checkbox" name="backup[schedule_enabled]" value="1" @checked(old('backup.schedule_enabled', $settings['backup']['schedule_enabled']))><i aria-hidden="true"></i></span></label>
                <label>Schedule frequency<select name="backup[schedule_frequency]">@foreach (['daily', 'weekly', 'monthly'] as $frequency)<option value="{{ $frequency }}" @selected(old('backup.schedule_frequency', $settings['backup']['schedule_frequency']) === $frequency)>{{ ucfirst($frequency) }}</option>@endforeach</select></label>
                <label>Schedule time<input type="time" name="backup[schedule_time]" value="{{ old('backup.schedule_time', $settings['backup']['schedule_time']) }}" required></label>
                <label>Retention period (days)<input type="number" min="1" max="3650" name="backup[retention_days]" value="{{ old('backup.retention_days', $settings['backup']['retention_days']) }}" required></label>
            </div>
            <div class="system-settings-backup-actions">
                <button class="button button-primary" type="submit" form="create-system-backup-form">Create Database Backup Now</button>
                @error('backup')<p class="field-error">{{ $message }}</p>@enderror
                @error('restore')<p class="field-error">{{ $message }}</p>@enderror
            </div>
            <div class="table-wrap">
                <table class="data-table">
                    <thead><tr><th>Backup</th><th>Created By</th><th>Status</th><th>Size</th><th>Created</th><th>Actions</th></tr></thead>
                    <tbody>
                        @forelse ($backups as $backup)
                            <tr>
                                <td>{{ basename($backup->filename) }}</td><td>{{ $backup->createdBy?->name ?? 'Automatic' }}</td>
                                <td>{{ ucfirst($backup->status) }}@if($backup->error_message)<small class="system-backup-error">{{ $backup->error_message }}</small>@endif</td>
                                <td>{{ number_format($backup->size_bytes / 1048576, 2) }} MB</td><td>{{ $backup->created_at->format('M j, Y g:i A') }}</td>
                                <td class="system-backup-actions">
                                    @if ($backup->status === 'completed')
                                        <a class="button button-light button-small" href="{{ route('admin.settings.backups.download', $backup) }}">Download</a>
                                        <details class="system-restore-details"><summary>Restore</summary><label>Type RESTORE<input form="restore-backup-{{ $backup->id }}" name="confirmation" required autocomplete="off"></label><label>Current password<input form="restore-backup-{{ $backup->id }}" type="password" name="password" required autocomplete="current-password"></label><button class="button button-danger button-small" type="submit" form="restore-backup-{{ $backup->id }}">Restore Backup</button></details>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6">No database backups have been created.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $backups->links() }}
        </section>

        <section class="system-settings-card" id="maintenance">
            <header><span>D</span><div><h3>System Maintenance</h3><p>Current application and infrastructure information.</p></div></header>
            <dl class="system-status-grid">
                <div><dt>System status</dt><dd>{{ $settings['general']['maintenance_mode'] ? 'Maintenance mode enabled' : 'Operational' }}</dd></div>
                <div><dt>Database connection</dt><dd>{{ $systemStatus['database'] }}</dd></div>
                <div><dt>Storage capacity</dt><dd>{{ $systemStatus['storage_used'] }}</dd></div>
                <div><dt>Application version</dt><dd>{{ $systemStatus['application_version'] }}</dd></div>
                <div><dt>Last backup</dt><dd>{{ $systemStatus['last_backup'] ? \Illuminate\Support\Carbon::parse($systemStatus['last_backup'])->format('M j, Y g:i A') : 'No backup recorded' }}</dd></div>
            </dl>
        </section>

        <div class="system-settings-submit"><button class="button button-primary" type="submit">Save System Settings</button></div>
    </form>
    <form id="create-system-backup-form" method="POST" action="{{ route('admin.settings.backups.create') }}">@csrf</form>
    @foreach ($backups as $backup)
        @if ($backup->status === 'completed')
            <form id="restore-backup-{{ $backup->id }}" method="POST" action="{{ route('admin.settings.backups.restore', $backup) }}" onsubmit="return confirm('This replaces the current database. A safety backup will be created first. Continue?')">@csrf</form>
        @endif
    @endforeach
    <div class="event-workflow-modal system-activity-logs-modal" data-system-activity-logs-modal data-endpoint="{{ route('admin.activity-logs.modal') }}" hidden aria-hidden="true">
        <section class="event-workflow-dialog system-activity-logs-dialog" role="dialog" aria-modal="true" aria-labelledby="system-activity-logs-title" tabindex="-1">
            <header>
                <div><p class="dashboard-eyebrow">AUDIT HISTORY</p><h2 id="system-activity-logs-title">All User Activity Logs</h2><p>Browse recent activity without leaving System Settings.</p></div>
                <button type="button" data-activity-logs-close aria-label="Close activity logs">&times;</button>
            </header>
            <p class="system-activity-logs-error" data-activity-logs-error role="alert" hidden></p>
            <div class="management-table-scroll system-activity-logs-table-scroll">
                <table class="data-table">
                    <thead><tr><th>Date &amp; Time</th><th>User</th><th>Role</th><th>Action</th><th>Description</th></tr></thead>
                    <tbody data-activity-logs-rows><tr><td colspan="5">Open the audit log window to load activity.</td></tr></tbody>
                </table>
            </div>
            <footer class="system-activity-logs-pagination">
                <span data-activity-logs-page-status aria-live="polite">No activity loaded.</span>
                <div>
                    <button class="button-secondary" type="button" data-activity-logs-previous disabled>Previous</button>
                    <button class="button-secondary" type="button" data-activity-logs-next disabled>Next</button>
                </div>
            </footer>
        </section>
    </div>
</div>
@push('scripts')
    <script src="{{ asset('js/admin-settings.js') }}" defer></script>
@endpush
@endsection
