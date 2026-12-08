@extends('admin.layout')
@section('title', $title)
@section('content')
@php($isStaffList = $role === 'staff')
<div class="page-heading management-heading">
    <div><p class="dashboard-eyebrow">ACCOUNT MANAGEMENT</p><h2>{{ $isStaffList ? 'MISO Staff Management' : ($role === 'department_user' ? 'Department Users Management' : $title) }}</h2><p>{{ $isStaffList ? 'Manage MISO staff access and contact details.' : ($role === 'department_user' ? 'Manage department user access and contact details.' : 'Manage administrator accounts and access.') }}</p></div>
    @if($role !== 'admin')
        <div class="management-actions management-heading-actions">
            <button class="button-primary" type="button" data-open-account-modal><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>Create Account</button>
            <button class="button-secondary" type="button" data-open-deactivated-modal>View Deactivated Accounts</button>
            <button class="button-secondary button-import-icon" type="button" data-open-import-modal aria-label="Import Legacy Accounts" title="Import Legacy Accounts"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 16V4m0 0L8 8m4-4 4 4M4 16v4h16v-4"/></svg></button>
        </div>
    @endif
</div>
<div class="management-toolbar management-search-toolbar">
    <form class="management-filters" method="GET" action="{{ url()->current() }}" data-live-search>
        <label class="management-search"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></svg><input name="search" value="{{ request('search') }}" placeholder="Search name, ID, or Gmail" aria-label="Search accounts" data-live-search-input></label>
        <select class="status-select" name="status" aria-label="Filter by account status"><option value="">All statuses</option><option value="active" @selected(request('status')==='active')>Active</option><option value="inactive" @selected(request('status')==='inactive')>Inactive</option></select>
        @if($role === 'department_user')
            <select class="status-select" name="user_type" aria-label="Filter by department user role">
                <option value="">All roles</option>
                @foreach($departmentUserTypes as $userType)
                    <option value="{{ $userType }}" @selected(request('user_type') === $userType)>{{ $userType }}</option>
                @endforeach
            </select>
            <select class="status-select" name="department" aria-label="Filter by department">
                <option value="">All departments</option>
                @foreach($departmentFilterOptions as $departmentOption)
                    <option value="{{ $departmentOption }}" @selected(request('department') === $departmentOption)>{{ $departmentOption }}</option>
                @endforeach
            </select>
        @endif
        @if($role !== 'admin')
            <div class="account-audit-actions">
                <button class="table-action table-action-icon account-audit-button" type="button" data-open-account-audit
                        data-audit-url="{{ route('admin.users.activity', ['target' => $isStaffList ? 'staff' : 'department']) }}"
                        data-audit-target="{{ $isStaffList ? 'staff' : 'department' }}"
                        aria-label="Open account activity logs" title="Activity Logs">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 5h14v14H5z"/><path d="M9 9h6M9 12h6M9 15h4"/></svg>
                </button>
                <button class="table-action table-action-icon account-report-button" type="button" data-open-account-report
                        data-report-url="{{ route('admin.users.performance', ['target' => $isStaffList ? 'staff' : 'department']) }}"
                        data-report-target="{{ $isStaffList ? 'staff' : 'department' }}"
                        aria-label="Open account performance report" title="Performance Reports">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 19V5m0 14h16M7 15l4-4 3 2 5-6"/><path d="M16 7h3v3"/></svg>
                </button>
            </div>
        @endif
    </form>
</div>
<section class="panel management-table-panel">
<div class="management-table-scroll"><table class="data-table management-table">
<thead>
    @if($isStaffList)
        <tr><th>Staff ID</th><th>Full Name</th><th>Role</th><th>Gmail Address</th><th>Contact Number</th><th>Account Status</th><th>Date Created</th><th>Actions</th></tr>
    @elseif($role === 'department_user')
        <tr><th>Dep ID</th><th>Full Name</th><th>Role</th><th>Department</th><th>Gmail Address</th><th>Contact Number</th><th>Account Status</th><th>Actions</th></tr>
    @else
        <tr><th>Admin ID</th><th>Full Name</th><th>Gmail Address</th><th>Department</th><th>Account Status</th><th>Date Created</th><th>Actions</th></tr>
    @endif
</thead>
<tbody>
@forelse($users as $user)
<tr>
    <td @if($isStaffList)data-label="Staff ID"@elseif($role === 'department_user')data-label="Dep ID"@endif>{{ $user->employee_id ?: $user->account_id ?: '—' }}</td>
    <td @if($isStaffList || $role === 'department_user')data-label="Full Name"@endif><strong>{{ $user->name }}</strong></td>
    @if($isStaffList)
        <td data-label="Role"><span class="identity-badge">{{ ucfirst($user->assignedRole?->slug ?? $user->role) }}</span></td>
    @elseif($role === 'department_user')
        @php($departmentUserRole = match (mb_strtolower((string) $user->user_type)) {
            'dean' => 'Dean',
            'faculty', 'faculty member' => 'Faculty Member',
            'other personnel' => $user->position ?: 'Other Personnel',
            default => $user->user_type ?: ($user->position ?: '—'),
        })
        <td data-label="Role"><span class="identity-badge">{{ $departmentUserRole }}</span></td>
        <td data-label="Department">{{ $user->department ?: '—' }}</td>
    @elseif(!$isStaffList)
        <td>{{ $user->department ?: '—' }}</td>
    @endif
    <td @if($isStaffList || $role === 'department_user')data-label="Gmail Address"@endif>{{ $user->email ?: '—' }}</td>
    @if($isStaffList || $role === 'department_user')<td data-label="Contact Number">{{ $user->contact_number ?: '—' }}</td>@endif
    <td @if($isStaffList || $role === 'department_user')data-label="Account Status"@endif><span class="badge status-pill {{ $user->account_status }}">{{ ucfirst($user->account_status) }}</span></td>
    @if($role !== 'department_user')<td @if($isStaffList)data-label="Date Created"@endif>{{ $user->created_at?->format('M j, Y') ?: '—' }}</td>@endif
    <td class="actions" @if($isStaffList || $role === 'department_user')data-label="Actions"@endif>
        @if($role !== 'admin')<div class="account-action-buttons">@endif
        @if($isStaffList)
            <button class="table-action table-action-icon" type="button" data-open-edit-modal data-edit-url="{{ route('admin.users.update', $user) }}" data-edit-employee-id="{{ $user->employee_id ?: $user->account_id }}" data-edit-first-name="{{ $user->first_name ?: explode(' ', trim($user->name))[0] }}" data-edit-middle-name="{{ $user->middle_name }}" data-edit-last-name="{{ $user->last_name ?: (\Illuminate\Support\Str::contains(trim($user->name), ' ') ? \Illuminate\Support\Str::after(trim($user->name), ' ') : '') }}" data-edit-email="{{ $user->email }}" data-edit-contact-number="{{ $user->contact_number }}" data-edit-account-status="{{ $user->account_status }}" aria-label="Edit {{ $user->name }}" title="Edit account"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m14 5 5 5M4 20l4.2-.8L19 8.4 15.6 5 4.8 15.8 4 20Z"/></svg></button>
        @elseif($role === 'department_user')
            <button class="table-action table-action-icon" type="button" data-open-edit-modal data-edit-url="{{ route('admin.users.update', $user) }}" data-edit-employee-id="{{ $user->employee_id ?: $user->account_id }}" data-edit-first-name="{{ $user->first_name ?: explode(' ', trim($user->name))[0] }}" data-edit-middle-name="{{ $user->middle_name }}" data-edit-last-name="{{ $user->last_name ?: (\Illuminate\Support\Str::contains(trim($user->name), ' ') ? \Illuminate\Support\Str::after(trim($user->name), ' ') : '') }}" data-edit-email="{{ $user->email }}" data-edit-contact-number="{{ $user->contact_number }}" data-edit-account-status="{{ $user->account_status }}" data-edit-user-type="{{ $user->user_type === 'Dean' ? 'Dean' : (in_array($user->user_type, ['Faculty', 'Faculty Member'], true) ? 'Faculty Member' : '') }}" data-edit-department="{{ $user->department }}" aria-label="Edit {{ $user->name }}" title="Edit account"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m14 5 5 5M4 20l4.2-.8L19 8.4 15.6 5 4.8 15.8 4 20Z"/></svg></button>
        @else
            <a class="table-action table-action-icon" href="{{ route('admin.users.show', $user) }}" aria-label="Edit {{ $user->name }}" title="Edit account"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m14 5 5 5M4 20l4.2-.8L19 8.4 15.6 5 4.8 15.8 4 20Z"/></svg></a>
        @endif
        @unless($user->isInitialAdmin())
            @if($role === 'admin')
                <form class="inline-form" method="POST" action="{{ route('admin.users.status', $user) }}">@csrf @method('PATCH')<button class="table-action" type="submit">{{ $user->account_status === 'active' ? 'Deactivate' : 'Activate' }}</button></form>
            @else
                <button class="table-action table-action-icon {{ $user->account_status === 'active' ? 'table-action-danger' : 'table-action-success' }}" type="button" data-status-action="{{ $user->account_status === 'active' ? 'deactivate' : 'restore' }}" data-status-url="{{ route('admin.users.status', $user) }}" aria-label="{{ $user->account_status === 'active' ? 'Deactivate' : 'Restore' }} {{ $user->name }}" title="{{ $user->account_status === 'active' ? 'Deactivate account' : 'Restore account' }}">
                    @if($user->account_status === 'active')
                        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="9" cy="7" r="4"/><path d="M2 21v-2a7 7 0 0 1 14 0v2M18 11h5"/></svg>
                    @else
                        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="9" cy="7" r="4"/><path d="M2 21v-2a7 7 0 0 1 14 0v2M19 8v6m-3-3h6"/></svg>
                    @endif
                </button>
            @endif
        @else
            <span class="protected-label">Protected</span>
        @endunless
        @if($role !== 'admin')</div>@endif
    </td>
</tr>
@empty
<tr><td class="management-empty-state" colspan="{{ $isStaffList || $role === 'department_user' ? 8 : 7 }}"><span class="empty-calendar-icon" aria-hidden="true">⌕</span><strong>No accounts found</strong><small>Try changing your search or filters.</small></td></tr>
@endforelse
</tbody>
</table></div>
</section>
<div style="margin-top:16px">{{ $users->links() }}</div>

@if($role !== 'admin')
<div class="management-modal" data-account-modal hidden aria-hidden="true">
    <button class="management-modal-backdrop" type="button" data-account-close aria-label="Close account form"></button>
    <section class="management-dialog" role="dialog" aria-modal="true" aria-labelledby="account-modal-title">
        <header class="management-dialog-header"><div><p>ACCOUNT MANAGEMENT</p><h2 id="account-modal-title">Create New Account</h2><span>Enter the account details and choose a password for the new user.</span></div><button class="icon-button" type="button" data-account-close aria-label="Close"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m18 6-12 12M6 6l12 12"/></svg></button></header>
        <form class="management-account-form" method="POST" action="{{ route('admin.users.store') }}" data-account-form data-account-role="{{ $role }}" novalidate>
            @csrf
            <input type="hidden" name="role" value="{{ $role }}">
            <div class="account-form-error" data-form-error role="alert" hidden></div>
            <div class="account-form-grid">
                @if($isStaffList)
                    <label class="account-field-wide">Staff ID Number <span class="field-optional">Optional · use STFYYYY-## or leave blank to generate one</span><input name="employee_id" maxlength="10" pattern="[Ss][Tt][Ff][0-9]{4}-[0-9]{2}" title="Use STF followed by a four-digit year, a hyphen, and exactly two digits (for example, STF2026-05)." autocomplete="off" placeholder="STF2026-05"></label>
                @elseif($role === 'department_user')
                    <label class="account-field-wide">Dep ID Number <span class="field-optional">Optional · use DEPYYYY-## or leave blank to generate one</span><input name="employee_id" maxlength="10" pattern="[Dd][Ee][Pp][0-9]{4}-[0-9]{2}" title="Use DEP followed by a four-digit year, a hyphen, and exactly two digits (for example, DEP2026-03)." autocomplete="off" placeholder="DEP2026-03"></label>
                @endif
                <label>First Name <span class="required-mark">*</span><input name="first_name" autocomplete="given-name" required maxlength="100"></label>
                <label>Middle Initial <span class="field-optional">Optional · one letter</span><input name="middle_name" maxlength="2" pattern="[A-Za-z]\.?" placeholder="N." data-middle-initial></label>
                <label class="account-field-wide">Last Name <span class="required-mark">*</span><input name="last_name" autocomplete="family-name" required maxlength="100"></label>
                <label>Contact Number <span class="field-optional">Optional · 11 digits starting with 09</span><input name="contact_number" type="tel" autocomplete="tel" maxlength="18" pattern="(?:09(?:[ -]?[0-9]){9}|\+63[ ]?9(?:[ -]?[0-9]){9})" placeholder="09XX XXX XXXX"></label>
                <label>Gmail Address <span class="required-mark">*</span><input name="email" type="email" autocomplete="email" required maxlength="255" placeholder="name@gmail.com"></label>
                @if($role === 'department_user')
                    <label>Department User Role <span class="required-mark">*</span>
                        <select name="user_type" required>
                            <option value="">Select a role</option>
                            @foreach($departmentUserTypes as $userType)
                                <option value="{{ $userType }}">{{ $userType }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="account-field-wide">Department <span class="required-mark">*</span>
                        <select name="department" required>
                            <option value="">Select a department</option>
                            @foreach($departments as $departmentOption)
                                <option value="{{ $departmentOption }}">{{ $departmentOption }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif
                    @unless($isStaffList || $role === 'department_user')
                        <label class="account-field-wide">Department <span class="required-mark">*</span><input name="department" maxlength="150" required></label>
                    @endunless
                <label>Password <span class="required-mark">*</span>
                    <span class="account-password-input">
                        <input id="create-account-password" name="password" type="password" autocomplete="new-password" minlength="8" required
                               data-password-strength-input="create-account-password-strength">
                        <button class="account-password-toggle" type="button" data-password-toggle="create-account-password" aria-label="Show password" aria-pressed="false">
                            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M2.5 12s3.4-6 9.5-6 9.5 6 9.5 6-3.4 6-9.5 6-9.5-6-9.5-6Z"/><circle cx="12" cy="12" r="2.7"/></svg>
                        </button>
                    </span>
                    <span class="account-password-strength" id="create-account-password-strength" data-password-strength-indicator aria-live="polite">
                        <span data-password-strength-label>Password strength: —</span>
                        <span class="account-password-strength-meter" aria-hidden="true"><span data-password-strength-meter></span></span>
                    </span>
                    <span class="field-optional">8+ characters, uppercase and lowercase letters, a number, and a symbol.</span>
                </label>
                <label>Confirm Password <span class="required-mark">*</span>
                    <span class="account-password-input">
                        <input id="create-account-password-confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="8" required>
                        <button class="account-password-toggle" type="button" data-password-toggle="create-account-password-confirmation" aria-label="Show password" aria-pressed="false">
                            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M2.5 12s3.4-6 9.5-6 9.5 6 9.5 6-3.4 6-9.5 6-9.5-6-9.5-6Z"/><circle cx="12" cy="12" r="2.7"/></svg>
                        </button>
                    </span>
                </label>
            </div>
            <footer class="management-dialog-actions"><button class="button-secondary" type="button" data-account-close>Cancel</button><button class="button-primary" type="submit" data-account-submit><span data-submit-label>Create Account</span><span class="button-spinner" data-submit-spinner hidden></span></button></footer>
        </form>
    </section>
</div>
<div class="management-modal" data-edit-modal hidden aria-hidden="true">
    <button class="management-modal-backdrop" type="button" data-edit-close aria-label="Close account edit dialog"></button>
    <section class="management-dialog" role="dialog" aria-modal="true" aria-labelledby="edit-modal-title">
        <header class="management-dialog-header">
            <div>
                <p>ACCOUNT MANAGEMENT</p>
                <h2 id="edit-modal-title">{{ $isStaffList ? 'Edit Staff Account' : 'Edit Department User' }}</h2>
                <span>Update the account name and contact details.</span>
            </div>
            <button class="icon-button" type="button" data-edit-close aria-label="Close"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m18 6-12 12M6 6l12 12"/></svg></button>
        </header>
        <form class="management-account-form" method="POST" action="#" data-edit-account-form data-edit-account-role="{{ $role }}" novalidate>
            @csrf
            @method('PUT')
            <div class="account-form-error" data-edit-form-error role="alert" tabindex="-1" hidden></div>
            <div class="account-form-grid">
                @if($isStaffList)
                    <label class="account-field-wide">Staff ID Number <span class="field-optional">Optional · use STFYYYY-##</span><input name="employee_id" maxlength="10" pattern="[Ss][Tt][Ff][0-9]{4}-[0-9]{2}" title="Use STF followed by a four-digit year, a hyphen, and exactly two digits (for example, STF2026-05)." placeholder="STF2026-05"></label>
                @elseif($role === 'department_user')
                    <label class="account-field-wide">Dep ID Number <span class="field-optional">Use DEPYYYY-## with exactly two digits</span><input name="employee_id" maxlength="255" placeholder="DEP2026-03" autocomplete="off"></label>
                @endif
                <input type="hidden" name="account_status" value="active">
                <label>First Name <span class="required-mark">*</span><input name="first_name" autocomplete="given-name" required maxlength="100"></label>
                <label>Middle Initial <span class="field-optional">Optional · one letter</span><input name="middle_name" maxlength="2" pattern="[A-Za-z]\.?" placeholder="N." data-middle-initial></label>
                <label>Last Name <span class="required-mark">*</span><input name="last_name" autocomplete="family-name" required maxlength="100"></label>
                <label>Contact Number <span class="field-optional">Optional · 11 digits starting with 09</span><input name="contact_number" type="tel" autocomplete="tel" maxlength="18" pattern="(?:09(?:[ -]?[0-9]){9}|\+63[ ]?9(?:[ -]?[0-9]){9})" placeholder="09XX XXX XXXX"></label>
                <label class="account-field-wide">Gmail Address <span class="field-optional">Optional</span><input name="email" type="email" autocomplete="email" maxlength="255" placeholder="name@gmail.com"></label>
                @if($role === 'department_user')
                    <label>Department User Role <span class="required-mark">*</span>
                        <select name="user_type" data-edit-department-user-type>
                            <option value="">Keep current role</option>
                            @foreach($departmentUserTypes as $userType)
                                <option value="{{ $userType }}">{{ $userType }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="account-field-wide">Department <span class="required-mark">*</span>
                        <select name="department" required>
                            @foreach($departmentFilterOptions as $departmentOption)
                                <option value="{{ $departmentOption }}">{{ $departmentOption }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif
            </div>
            <footer class="management-dialog-actions">
                <button class="button-secondary" type="button" data-edit-close>Cancel</button>
                <button class="button-primary" type="submit" data-edit-submit><span data-edit-submit-label>Save Changes</span><span class="button-spinner" data-edit-submit-spinner hidden></span></button>
            </footer>
        </form>
    </section>
</div>
<div class="management-toast" data-management-toast data-initial-message="{{ session('status') }}{{ session('temporary_password') ? ' Temporary password: '.session('temporary_password') : '' }}" role="status" aria-live="polite" hidden></div>
<div class="management-modal" data-import-modal hidden aria-hidden="true">
    <button class="management-modal-backdrop" type="button" data-import-close aria-label="Close import dialog"></button>
    <section class="management-dialog roster-import-dialog" role="dialog" aria-modal="true" aria-labelledby="roster-import-title">
        <header class="management-dialog-header">
            <div>
                <p>ROSTER IMPORT</p>
                <h2 id="roster-import-title">{{ $isStaffList ? 'Import MISO Staff' : 'Import Department Users' }}</h2>
                <span>Upload the roster, review the server-validated records, then confirm the import.</span>
                <a class="roster-template-link" href="{{ route('admin.imports.template', ['target' => $isStaffList ? 'staff' : 'department']) }}">{{ $isStaffList ? 'Download Staff Import Template' : 'Download Department User Import Template' }}</a>
                <p class="roster-template-help">
                    @if($isStaffList)
                        Staff ID, first name, optional middle initial (N.), last name, Gmail address, and contact number are imported. Role, account status, and date created are assigned by the system.
                    @else
                        The template is blank and organized into Dean and Faculty Member sheets. Worksheet names assign the account role.
                    @endif
                </p>
            </div>
            <button class="icon-button" type="button" data-import-close aria-label="Close"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m18 6-12 12M6 6l12 12"/></svg></button>
        </header>
        <form class="roster-import-form" method="POST" action="{{ route('admin.imports.preview', ['target' => $isStaffList ? 'staff' : 'department']) }}" data-roster-import-form data-import-target="{{ $isStaffList ? 'staff' : 'department' }}" data-validation-url="{{ route('admin.imports.validate', ['target' => $isStaffList ? 'staff' : 'department']) }}" data-confirm-url="{{ route('admin.imports.confirm', ['target' => $isStaffList ? 'staff' : 'department']) }}">
            @csrf
            <input type="hidden" name="replace_confirmed" value="" data-replace-confirmed>
            <div class="roster-import-body">
                <div class="account-form-error" data-import-error role="alert" hidden></div>
                <div class="roster-import-controls">
                    <label class="import-dropzone roster-dropzone" data-roster-dropzone>
                        <input class="import-file-input" type="file" name="file" accept=".xlsx,.xls,.csv" required data-roster-file>
                        <span class="import-dropzone-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 16V4m0 0L7 9m5-5 5 5M4 16v4h16v-4"/></svg></span>
                        <strong>Drop an Excel roster here</strong>
                        <span>XLSX, XLS, or CSV · up to 10 MB</span>
                        <span class="button-secondary import-browse-button" aria-hidden="true">Browse files</span>
                        <span class="import-file-name" data-roster-file-name>No file selected</span>
                    </label>
                    <label class="import-mode-field">Import Mode<small>Choose whether to add IDs that are not in the system or replace information for matching IDs.</small><select class="import-mode-select" name="mode"><option value="add" selected>Add new records</option><option value="replace">Replace existing records</option></select></label>
                </div>
                <div class="import-progress roster-progress" data-roster-progress role="status" aria-live="polite" hidden>
                    <span class="import-progress-track" aria-hidden="true"><span></span></span>
                    <span data-roster-progress-text>Uploading and scanning the workbook…</span>
                </div>
                <div data-roster-sheets hidden></div>
                <div class="roster-validation" data-roster-validation hidden>
                    <div class="roster-validation-cards" data-roster-summary></div>
                    <div class="roster-row-results" data-roster-results></div>
                </div>
            </div>
            <footer class="management-dialog-actions roster-import-actions">
                <button class="button-secondary" type="button" data-import-close>Cancel</button>
                <button class="button-primary" type="button" data-preview-roster>Scan Workbook<span class="button-spinner" hidden></span></button>
                <button class="button-secondary" type="button" data-validate-roster hidden>Validate Records<span class="button-spinner" hidden></span></button>
                <button class="button-primary" type="button" data-confirm-roster hidden disabled>Confirm Import<span class="button-spinner" hidden></span></button>
            </footer>
        </form>
    </section>
</div>
<div class="management-modal" data-replace-import-modal hidden aria-hidden="true">
    <button class="management-modal-backdrop" type="button" data-replace-import-cancel aria-label="Close replacement warning"></button>
    <section class="management-dialog" role="alertdialog" aria-modal="true" aria-labelledby="replace-import-title">
        <header class="management-dialog-header">
            <div>
                <p>IMPORT WARNING</p>
                <h2 id="replace-import-title">Replace existing account records?</h2>
                <span>The matching account information in the system will be overwritten with the uploaded Excel data.</span>
            </div>
        </header>
        <footer class="management-dialog-actions">
            <button class="button-secondary" type="button" data-replace-import-cancel>Cancel</button>
            <button class="button-primary" type="button" data-replace-import-confirm>Continue and Replace</button>
        </footer>
    </section>
</div>
<div class="management-toast" data-import-toast role="status" aria-live="polite" hidden></div>
<div class="management-modal" data-status-modal hidden aria-hidden="true">
    <button class="management-modal-backdrop" type="button" data-status-close aria-label="Close account status dialog"></button>
    <section class="management-dialog" role="dialog" aria-modal="true" aria-labelledby="status-modal-title">
        <header class="management-dialog-header">
            <div>
                <p>ACCOUNT MANAGEMENT</p>
                <h2 id="status-modal-title" data-status-title>Deactivate Account</h2>
                <span data-status-description>Confirm deactivation and provide a reason.</span>
            </div>
            <button class="icon-button" type="button" data-status-close aria-label="Close"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m18 6-12 12M6 6l12 12"/></svg></button>
        </header>
        <form class="management-account-form" method="POST" action="#" data-status-form>
            @csrf
            @method('PATCH')
            <div class="account-form-grid">
                <label class="account-field-wide" data-deactivation-reason-field>
                    Reason for deactivation <span class="required-mark">*</span>
                    <select name="deactivation_reason" required>
                        <option value="">Select a reason</option>
                        @foreach($deactivationReasons as $reason)
                            <option value="{{ $reason }}">{{ $reason === 'Other' ? 'Other (please specify)' : $reason }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="account-field-wide" data-other-deactivation-reason-field hidden>
                    Other reason <span class="required-mark">*</span>
                    <input name="other_reason" type="text" maxlength="1000" placeholder="Enter the reason">
                </label>
            </div>
            <footer class="management-dialog-actions">
                <button class="button-secondary" type="button" data-status-close>Cancel</button>
                <button class="button-primary" type="submit" data-status-submit>Deactivate Account</button>
            </footer>
        </form>
    </section>
</div>
<div class="management-modal" data-deactivated-modal data-deactivated-url="{{ route('admin.users.deactivated', ['target' => $isStaffList ? 'staff' : 'department']) }}" data-user-list-url="{{ route($isStaffList ? 'admin.users.staff' : 'admin.users.departments') }}" hidden aria-hidden="true">
    <button class="management-modal-backdrop" type="button" data-deactivated-close aria-label="Close deactivated accounts"></button>
    <section class="management-dialog deactivated-accounts-dialog" role="dialog" aria-modal="true" aria-labelledby="deactivated-modal-title">
        <header class="management-dialog-header">
            <div>
                <p>ACCOUNT MANAGEMENT</p>
                <h2 id="deactivated-modal-title">Deactivated Accounts</h2>
                <span>Review the deactivation reason or restore an account.</span>
            </div>
            <button class="icon-button" type="button" data-deactivated-close aria-label="Close"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m18 6-12 12M6 6l12 12"/></svg></button>
        </header>
        <div class="deactivated-accounts-body">
            <div class="account-form-error" data-deactivated-error role="alert" hidden></div>
            <label class="management-search deactivated-account-search">
                <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></svg>
                <input type="search" data-deactivated-search placeholder="Search name, ID, or Gmail" aria-label="Search deactivated accounts">
            </label>
            <div class="deactivated-account-list" data-deactivated-list aria-live="polite">Loading deactivated accounts…</div>
            <div class="deactivated-account-pagination" data-deactivated-pagination hidden>
                <button class="button-secondary" type="button" data-deactivated-previous>Previous</button>
                <span data-deactivated-page></span>
                <button class="button-secondary" type="button" data-deactivated-next>Next</button>
            </div>
        </div>
        <footer class="management-dialog-actions">
            <button class="button-secondary" type="button" data-deactivated-close>Close</button>
        </footer>
    </section>
</div>
<div class="management-modal" data-account-audit-modal data-audit-url="{{ route('admin.users.activity', ['target' => $isStaffList ? 'staff' : 'department']) }}" data-audit-target="{{ $isStaffList ? 'staff' : 'department' }}" hidden aria-hidden="true">
    <button class="management-modal-backdrop" type="button" data-audit-close aria-label="Close activity logs"></button>
    <section class="management-dialog account-audit-dialog" role="dialog" aria-modal="true" aria-labelledby="account-audit-title">
        <header class="management-dialog-header">
            <div><p>ACCOUNT MANAGEMENT</p><h2 id="account-audit-title">Activity Logs</h2><span>{{ $isStaffList ? 'Review staff login, logout, and account activity times with IP addresses.' : 'Review department user login, logout, and activity times with IP addresses.' }}</span></div>
            <button class="icon-button" type="button" data-audit-close aria-label="Close"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m18 6-12 12M6 6l12 12"/></svg></button>
        </header>
        <div class="account-audit-body">
            <div class="account-audit-filters">
                <label class="management-search"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></svg><input type="search" data-audit-search placeholder="{{ $isStaffList ? 'Search staff name, ID, or IP' : 'Search name, ID, department, or IP' }}" aria-label="Search activity logs"></label>
                <label>From <input type="date" data-audit-from aria-label="Activity start date"></label>
                <label>To <input type="date" data-audit-to aria-label="Activity end date"></label>
            </div>
            <div class="account-audit-error" data-audit-error role="alert" hidden></div>
            <div class="account-audit-table-wrap">
                <table class="data-table account-audit-table">
                    <thead>
                        @if($isStaffList)
                            <tr><th>Date &amp; Time</th><th>Staff ID</th><th>Full Name</th><th>Role</th><th>Activity</th><th>Session Duration</th><th>IP Address</th></tr>
                        @else
                            <tr><th>Date &amp; Time</th><th>Dep ID</th><th>Full Name</th><th>Role</th><th>Department</th><th>Activity</th><th>Session Duration</th><th>IP Address</th></tr>
                        @endif
                    </thead>
                    <tbody data-audit-list>
                        @if($isStaffList)
                            <tr><td colspan="7">Loading activity logs…</td></tr>
                        @else
                            <tr><td colspan="8">Loading activity logs…</td></tr>
                        @endif
                    </tbody>
                </table>
            </div>
            <div class="deactivated-account-pagination" data-audit-pagination hidden>
                <button class="button-secondary" type="button" data-audit-previous>Previous</button>
                <span data-audit-page></span>
                <button class="button-secondary" type="button" data-audit-next>Next</button>
            </div>
        </div>
        <footer class="management-dialog-actions"><button class="button-secondary" type="button" data-audit-close>Close</button></footer>
    </section>
</div>
<div class="management-modal" data-account-report-modal data-report-url="{{ route('admin.users.performance', ['target' => $isStaffList ? 'staff' : 'department']) }}" data-report-target="{{ $isStaffList ? 'staff' : 'department' }}" hidden aria-hidden="true">
    <button class="management-modal-backdrop" type="button" data-report-close aria-label="Close performance report"></button>
    <section class="management-dialog account-audit-dialog account-report-dialog" role="dialog" aria-modal="true" aria-labelledby="account-report-title">
        <header class="management-dialog-header">
            <div><p>ACCOUNT MANAGEMENT</p><h2 id="account-report-title">Performance Report</h2><span>{{ $isStaffList ? 'Review MISO approvals by event or equipment.' : 'Review event and equipment requests submitted by each department user.' }}</span></div>
            <button class="icon-button" type="button" data-report-close aria-label="Close"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m18 6-12 12M6 6l12 12"/></svg></button>
        </header>
        <div class="account-audit-body">
            <div class="account-audit-filters">
                <label class="management-search"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></svg><input type="search" data-report-search placeholder="Search name, ID, department, type or request name" aria-label="Search performance report"></label>
                <label>From <input type="date" data-report-from aria-label="Report start date"></label>
                <label>To <input type="date" data-report-to aria-label="Report end date"></label>
            </div>
            <div class="account-audit-error" data-report-error role="alert" hidden></div>
            <div class="account-audit-table-wrap">
                <table class="data-table account-report-table">
                    <thead><tr data-report-header>
                        @if($isStaffList)
                            <th>Staff ID</th><th>Full Name</th><th>Status</th><th>Type</th><th>Event / Equipment</th><th>Department</th><th>Date &amp; Time</th>
                        @else
                            <th>Dep ID</th><th>Full Name</th><th>Department</th><th>Role</th><th>Request Type</th><th>Status</th><th>Request Name</th><th>Date Requested</th>
                        @endif
                    </tr></thead>
                    <tbody data-report-list>
                        @if($isStaffList)
                            <tr><td colspan="7">Loading performance report…</td></tr>
                        @else
                            <tr><td colspan="8">Loading performance report…</td></tr>
                        @endif
                    </tbody>
                </table>
            </div>
            <div class="deactivated-account-pagination" data-report-pagination hidden>
                <button class="button-secondary" type="button" data-report-previous>Previous</button>
                <span data-report-page></span>
                <button class="button-secondary" type="button" data-report-next>Next</button>
            </div>
        </div>
        <footer class="management-dialog-actions"><button class="button-secondary" type="button" data-report-close>Close</button></footer>
    </section>
</div>
@push('scripts')<script src="{{ asset('js/auth.js') }}" defer></script>@endpush
@push('scripts')<script src="{{ asset('js/account-management.js') }}" defer></script>@endpush
@push('scripts')<script src="{{ asset('js/user-import-modal.js') }}" defer></script>@endpush
@push('scripts')<script src="{{ asset('js/account-audit-modals.js') }}" defer></script>@endpush
@endif
@endsection
