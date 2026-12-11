@extends('admin.layout')

@section('title', 'Profile Settings')

@section('content')
    @php($profileFormHasErrors = $errors->hasAny(['name', 'email', 'contact_number']))
    <div class="profile-settings-page">
        <section class="profile-hero profile-card">
            <div class="profile-hero-main">
                <form class="profile-photo-form" method="POST" action="{{ route('profile.photo.store') }}" enctype="multipart/form-data" data-profile-photo-form>
                    @csrf
                    <input class="profile-photo-input" type="file" name="photo" accept="image/png,image/jpeg,image/webp" data-profile-photo-input hidden>
                    <button class="profile-photo-trigger" type="button" aria-label="Change profile picture" data-profile-photo-trigger>
                        <x-user-avatar :user="$user" size="large" data-profile-photo-preview />
                        <span class="profile-photo-camera" aria-hidden="true">
                            <svg viewBox="0 0 24 24"><path d="M4 7h3l1.5-2h7L17 7h3v12H4V7Z" /><circle cx="12" cy="13" r="3.5" /></svg>
                        </span>
                    </button>
                    <div class="profile-photo-actions">
                        <p class="profile-eyebrow">ACCOUNT SETTINGS</p>
                        <button class="profile-link-button" type="button" data-profile-photo-trigger>Change Photo</button>
                        <div class="profile-photo-pending" data-profile-photo-pending hidden>
                            <button class="profile-button profile-button-primary" type="submit">Save Photo</button>
                            <button class="profile-button profile-button-light" type="button" data-profile-photo-cancel>Cancel</button>
                        </div>
                        @if ($user->profile_photo_path)
                            <button class="profile-link-button profile-remove-photo" type="submit" form="remove-profile-photo-form">Remove Photo</button>
                        @endif
                        <p class="profile-photo-hint">JPG, PNG, or WebP · up to 4 MB</p>
                        <p class="profile-photo-error" role="alert" data-profile-photo-error>@error('photo'){{ $message }}@enderror</p>
                    </div>
                </form>

                <div class="profile-hero-copy">
                    <span class="profile-status"><i aria-hidden="true"></i>{{ ucfirst($user->account_status ?? $user->status) }}</span>
                    <h2>{{ $user->name }}</h2>
                    <p class="profile-role">{{ $roleLabel }}</p>
                    <a class="profile-email" href="mailto:{{ $user->email }}">{{ $user->email ?: 'Email not provided' }}</a>
                </div>
            </div>
            <div class="profile-hero-mark" aria-hidden="true">
                <svg viewBox="0 0 120 120"><path d="M60 10 101 27v29c0 25-16 43-41 54C35 99 19 81 19 56V27l41-17Z" /><path d="m42 59 12 12 25-27" /></svg>
            </div>
        </section>

        <section class="profile-card profile-information-card" aria-labelledby="profile-information-title">
            <div class="profile-section-heading">
                <div>
                    <p class="profile-eyebrow">YOUR ACCOUNT</p>
                    <h2 id="profile-information-title">Personal Information</h2>
                    <p>Review your contact details and assigned account information.</p>
                </div>
                <button class="profile-button profile-button-outline" type="button" data-profile-edit-open>
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m14 5 5 5M4 20l4.3-.9L19 8.4a2.1 2.1 0 0 0-3-3L5.3 16.1 4 20Z" /></svg>
                    Edit Profile
                </button>
            </div>
            <dl class="profile-information-grid">
                <div><dt>Full Name</dt><dd>{{ $user->name }}</dd></div>
                <div><dt>Employee ID / User ID</dt><dd>{{ $user->employee_id ?: $user->account_id ?: $user->username ?: 'Not assigned' }}</dd></div>
                <div><dt>Email Address</dt><dd>{{ $user->email ?: 'Not provided' }}</dd></div>
                <div><dt>Contact Number</dt><dd>{{ $user->contact_number ?: 'Not provided' }}</dd></div>
                <div><dt>Department</dt><dd>{{ $user->department ?: 'Not assigned' }}</dd></div>
                <div><dt>Position / Designation</dt><dd>{{ $designationLabel }}</dd></div>
            </dl>
        </section>

        <section class="profile-card profile-preferences-card" aria-labelledby="personal-preferences-title">
            <div class="profile-section-heading">
                <div>
                    <p class="profile-eyebrow">PERSONALIZE YOUR WORKSPACE</p>
                    <h2 id="personal-preferences-title">Personal Preferences</h2>
                    <p>These preferences apply to your account only and remain saved after you sign out.</p>
                </div>
            </div>
            <form class="profile-preferences-form" method="POST" action="{{ route('profile.preferences.update') }}">
                @csrf
                @method('PUT')
                <div class="profile-preferences-grid">
                    <section class="profile-preference-group">
                        <h3>Appearance</h3>
                        <label for="profile-theme">Theme</label>
                        <select id="profile-theme" name="theme">
                            @foreach ($availableThemes as $theme)
                                <option value="{{ $theme }}" @selected(old('theme', $preferences['appearance']['theme']) === $theme)>
                                    {{ $theme === 'system' ? 'System default' : ucfirst($theme).' mode' }}
                                </option>
                            @endforeach
                        </select>
                        @error('theme')<p class="field-error">{{ $message }}</p>@enderror
                    </section>

                    <section class="profile-preference-group">
                        <h3>Display Preferences</h3>
                        <label for="profile-calendar-view">Calendar default view</label>
                        <select id="profile-calendar-view" name="calendar_view">
                            @foreach (['month' => 'Month', 'week' => 'Week', 'day' => 'Day'] as $value => $label)
                                <option value="{{ $value }}" @selected(old('calendar_view', $preferences['display']['calendar_view']) === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <label for="profile-date-format">Date format</label>
                        <select id="profile-date-format" name="date_format">
                            @foreach (['M j, Y' => 'Jun 12, 2026', 'Y-m-d' => '2026-06-12', 'd/m/Y' => '12/06/2026', 'm/d/Y' => '06/12/2026'] as $value => $label)
                                <option value="{{ $value }}" @selected(old('date_format', $preferences['display']['date_format']) === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <label for="profile-time-format">Time format</label>
                        <select id="profile-time-format" name="time_format">
                            <option value="12h" @selected(old('time_format', $preferences['display']['time_format']) === '12h')>12-hour</option>
                            <option value="24h" @selected(old('time_format', $preferences['display']['time_format']) === '24h')>24-hour</option>
                        </select>
                    </section>

                    <section class="profile-preference-group profile-preference-toggles">
                        <h3>Notification Preferences</h3>
                        @foreach ($notificationLabels as $key => $label)
                            <label class="profile-preference-toggle">
                                <span>{{ $label }}</span>
                                <span class="profile-switch">
                                    <input type="hidden" name="notifications[{{ $key }}]" value="0">
                                    <input type="checkbox" name="notifications[{{ $key }}]" value="1" @checked(old('notifications.'.$key, $preferences['notifications'][$key]))>
                                    <i aria-hidden="true"></i>
                                </span>
                            </label>
                        @endforeach
                    </section>

                    @if (count($dashboardWidgetOptions) || count($quickAccessOptions))
                        <section class="profile-preference-group profile-preference-toggles">
                            <h3>Dashboard Preferences</h3>
                            @if ($user->hasRole('staff'))
                                <label for="profile-dashboard-view">Default dashboard view</label>
                                <select id="profile-dashboard-view" name="default_dashboard_view">
                                    <option value="overview" @selected(old('default_dashboard_view', $preferences['dashboard']['default_view']) === 'overview')>Overview first</option>
                                    <option value="calendar" @selected(old('default_dashboard_view', $preferences['dashboard']['default_view']) === 'calendar')>Calendar first</option>
                                </select>
                            @endif
                            @foreach ($dashboardWidgetOptions as $key => $label)
                                <label class="profile-preference-toggle">
                                    <span>Show {{ $label }}</span>
                                    <span class="profile-switch">
                                        <input type="checkbox" name="dashboard_widgets[]" value="{{ $key }}" @checked(in_array($key, old('dashboard_widgets', $preferences['dashboard']['widgets']), true))>
                                        <i aria-hidden="true"></i>
                                    </span>
                                </label>
                            @endforeach
                            @foreach ($quickAccessOptions as $key => $label)
                                <label class="profile-preference-toggle">
                                    <span>Quick access: {{ $label }}</span>
                                    <span class="profile-switch">
                                        <input type="checkbox" name="quick_access[]" value="{{ $key }}" @checked(in_array($key, old('quick_access', $preferences['dashboard']['quick_access']), true))>
                                        <i aria-hidden="true"></i>
                                    </span>
                                </label>
                            @endforeach
                        </section>
                    @endif
                </div>
                @if ($errors->hasAny(['theme', 'notifications', 'calendar_view', 'date_format', 'time_format', 'dashboard_widgets', 'quick_access', 'default_dashboard_view']))
                    <p class="field-error" role="alert">Please review the highlighted preference fields.</p>
                @endif
                <button class="profile-button profile-button-primary" type="submit">Save Preferences</button>
            </form>
        </section>

        <button class="profile-activity-card" type="button" data-profile-activity-open aria-haspopup="dialog">
            <span class="profile-card-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24"><path d="M4 4h16v16H4zM8 8h8M8 12h8M8 16h4" /></svg>
            </span>
            <span><strong>My Activity Logs</strong><small>View your own sign-ins, profile changes, and event or equipment activity.</small></span>
            <span class="profile-card-arrow" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 12h14m-6-6 6 6-6 6" /></svg></span>
        </button>

        <section class="profile-security-section" aria-labelledby="account-security-title">
            <div class="profile-section-intro">
                <p class="profile-eyebrow">PROTECT YOUR ACCOUNT</p>
                <h2 id="account-security-title">Account Security</h2>
                <p>Manage your password, review sign-in activity, and protect your sessions.</p>
            </div>

            <div class="profile-security-grid">
                <section class="profile-card profile-password-card" aria-labelledby="change-password-title">
                    <div class="profile-card-heading">
                        <span class="profile-card-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24"><rect x="4" y="10" width="16" height="11" rx="2" /><path d="M8 10V7a4 4 0 0 1 8 0v3m-4 5v2" /></svg>
                        </span>
                        <div><h3 id="change-password-title">Change Password</h3><p>Use your current password to set a new one.</p></div>
                    </div>
                    <form class="profile-security-form" method="POST" action="{{ route('password.change.update') }}">
                        @csrf
                        @method('PUT')
                        <label for="profile-current-password">Current Password</label>
                        <div class="profile-password-field">
                            <input id="profile-current-password" name="current_password" type="password" autocomplete="current-password" required>
                            <button class="profile-password-toggle" type="button" data-profile-password-toggle="profile-current-password" aria-label="Show current password" aria-pressed="false">
                                <svg viewBox="0 0 24 24" aria-hidden="true" data-eye-open><path d="M2.5 12s3.4-6 9.5-6 9.5 6 9.5 6-3.4 6-9.5 6-9.5-6-9.5-6Z"/><circle cx="12" cy="12" r="2.7"/></svg>
                                <svg viewBox="0 0 24 24" aria-hidden="true" data-eye-closed hidden><path d="m3 3 18 18M10.6 6.2A10.7 10.7 0 0 1 12 6c6.1 0 9.5 6 9.5 6a15 15 0 0 1-3 3.6M6.2 6.2C3.9 7.7 2.5 12 2.5 12s3.4 6 9.5 6c1 0 2-.2 2.8-.5"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg>
                            </button>
                        </div>
                        @error('current_password')<p class="field-error">{{ $message }}</p>@enderror

                        <label for="profile-new-password">New Password</label>
                        <div class="profile-password-field">
                            <input id="profile-new-password" name="password" type="password" autocomplete="new-password" required data-profile-password-strength>
                            <button class="profile-password-toggle" type="button" data-profile-password-toggle="profile-new-password" aria-label="Show new password" aria-pressed="false">
                                <svg viewBox="0 0 24 24" aria-hidden="true" data-eye-open><path d="M2.5 12s3.4-6 9.5-6 9.5 6 9.5 6-3.4 6-9.5 6-9.5-6-9.5-6Z"/><circle cx="12" cy="12" r="2.7"/></svg>
                                <svg viewBox="0 0 24 24" aria-hidden="true" data-eye-closed hidden><path d="m3 3 18 18M10.6 6.2A10.7 10.7 0 0 1 12 6c6.1 0 9.5 6 9.5 6a15 15 0 0 1-3 3.6M6.2 6.2C3.9 7.7 2.5 12 2.5 12s3.4 6 9.5 6c1 0 2-.2 2.8-.5"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg>
                            </button>
                        </div>
                        @error('password')<p class="field-error">{{ $message }}</p>@enderror
                        <div class="profile-password-strength" data-profile-strength-indicator data-strength="empty">
                            <div class="profile-strength-copy"><span>Password strength</span><strong data-profile-strength-label>—</strong></div>
                            <div class="profile-strength-track"><span data-profile-strength-meter></span></div>
                        </div>

                        <label for="profile-password-confirmation">Confirm New Password</label>
                        <div class="profile-password-field">
                            <input id="profile-password-confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
                            <button class="profile-password-toggle" type="button" data-profile-password-toggle="profile-password-confirmation" aria-label="Show password confirmation" aria-pressed="false">
                                <svg viewBox="0 0 24 24" aria-hidden="true" data-eye-open><path d="M2.5 12s3.4-6 9.5-6 9.5 6 9.5 6-3.4 6-9.5 6-9.5-6-9.5-6Z"/><circle cx="12" cy="12" r="2.7"/></svg>
                                <svg viewBox="0 0 24 24" aria-hidden="true" data-eye-closed hidden><path d="m3 3 18 18M10.6 6.2A10.7 10.7 0 0 1 12 6c6.1 0 9.5 6 9.5 6a15 15 0 0 1-3 3.6M6.2 6.2C3.9 7.7 2.5 12 2.5 12s3.4 6 9.5 6c1 0 2-.2 2.8-.5"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg>
                            </button>
                        </div>
                        @error('password_confirmation')<p class="field-error">{{ $message }}</p>@enderror
                        <p class="profile-form-hint">At least 12 characters with uppercase and lowercase letters, a number, and a symbol.</p>
                        <button class="profile-button profile-button-primary" type="submit">Save Password</button>
                    </form>
                </section>

                <section class="profile-card profile-security-details" aria-labelledby="security-settings-title">
                    <div class="profile-card-heading">
                        <span class="profile-card-icon profile-card-icon-gold" aria-hidden="true">
                            <svg viewBox="0 0 24 24"><path d="M12 3 20 6v5c0 5-3.1 8.2-8 10-4.9-1.8-8-5-8-10V6l8-3Z" /><path d="m9 12 2 2 4-4" /></svg>
                        </span>
                        <div><h3 id="security-settings-title">Security Settings</h3><p>Recent login details and account protection.</p></div>
                    </div>
                    <div class="profile-security-fact">
                        <span>Last Login</span>
                        <strong>{{ $user->last_login_at?->format($preferences['display']['date_format'].' · '.($preferences['display']['time_format'] === '24h' ? 'H:i' : 'g:i A')) ?? 'No login recorded yet' }}</strong>
                        @if ($loginActivity->firstWhere('action', 'Login')?->ip_address)
                            <small>IP address: {{ $loginActivity->firstWhere('action', 'Login')->ip_address }}</small>
                        @endif
                    </div>
                    <div class="profile-security-guidance">
                        <h4>Account Protection</h4>
                        <p>Never share your password. Choose a unique password and contact the administrator if you notice unfamiliar activity.</p>
                        <p>Two-factor authentication is not enabled for this system.</p>
                        <p>Password recovery uses a verification code sent to your registered email address.</p>
                    </div>
                    <button class="profile-button profile-button-light profile-sessions-open" type="button" data-profile-sessions-open aria-haspopup="dialog">Manage Login Sessions</button>
                </section>
            </div>
        </section>
    </div>

    @if ($user->profile_photo_path)
        <form id="remove-profile-photo-form" method="POST" action="{{ route('profile.photo.destroy') }}" hidden>
            @csrf
            @method('DELETE')
        </form>
    @endif

    <dialog class="profile-dialog" aria-labelledby="edit-profile-title" data-profile-edit-dialog data-open-on-load="{{ $profileFormHasErrors ? 'true' : 'false' }}">
        <form method="POST" action="{{ route('profile.update') }}" class="profile-edit-form">
            @csrf
            @method('PUT')
            <header><div><p class="profile-eyebrow">PERSONAL INFORMATION</p><h2 id="edit-profile-title">Edit Profile</h2><p>Role, department, and designation are managed by the administrator.</p></div><button class="profile-dialog-close" type="button" aria-label="Close edit profile" data-profile-dialog-close>&times;</button></header>
            <label for="edit-profile-name">Full Name</label>
            <input id="edit-profile-name" name="name" type="text" value="{{ old('name', $user->name) }}" autocomplete="name" required>
            @error('name')<p class="field-error">{{ $message }}</p>@enderror
            <label for="edit-profile-email">Email Address</label>
            <input id="edit-profile-email" name="email" type="email" value="{{ old('email', $user->email) }}" autocomplete="email" required>
            @error('email')<p class="field-error">{{ $message }}</p>@enderror
            <label for="edit-profile-contact">Contact Number <span>Optional</span></label>
            <input id="edit-profile-contact" name="contact_number" type="tel" value="{{ old('contact_number', $user->contact_number) }}" autocomplete="tel">
            @error('contact_number')<p class="field-error">{{ $message }}</p>@enderror
            <footer><button class="profile-button profile-button-light" type="button" data-profile-dialog-close>Cancel</button><button class="profile-button profile-button-primary" type="submit">Save Profile</button></footer>
        </form>
    </dialog>

    <dialog class="profile-dialog profile-activity-dialog" aria-labelledby="activity-log-title" data-profile-activity-dialog data-activity-url="{{ route('profile.activity-logs') }}">
        <section class="profile-activity-dialog-content">
            <header class="profile-dialog-heading">
                <div><p class="profile-eyebrow">YOUR ACCOUNT</p><h2 id="activity-log-title">My Activity Logs</h2><p>Only activity from your account is shown here. Latest activity appears first.</p></div>
                <button class="profile-dialog-close" type="button" aria-label="Close activity logs" data-profile-dialog-close>&times;</button>
            </header>
            <form class="profile-log-filters" method="GET" action="{{ route('profile.activity-logs') }}" data-profile-activity-form>
                <label class="profile-log-search"><span>Search activity</span><input name="search" type="search" placeholder="Search descriptions or activity type"></label>
                <label><span>Activity category</span><select name="category" data-activity-category><option value="">All categories</option></select></label>
                <label><span>From</span><input type="date" name="from"></label>
                <label><span>To</span><input type="date" name="to"></label>
                <div class="profile-log-filter-actions">
                    <button class="profile-button profile-button-primary" type="submit">Apply Filters</button>
                    <button class="profile-button profile-button-light" type="reset" data-activity-clear>Clear</button>
                </div>
            </form>
            <section class="profile-card profile-log-card" aria-label="Your recent activity">
                <div class="profile-log-card-heading">
                    <div><h3>Activity History</h3><p data-activity-summary aria-live="polite">Loading your activity…</p></div>
                    <span class="profile-log-user"><x-user-avatar :user="$user" size="small" />{{ $user->name }}</span>
                </div>
                <div class="profile-log-table-wrap">
                    <table class="profile-log-table">
                        <thead><tr><th>Activity</th><th>Category</th><th>Date &amp; Time</th><th>Related Event or Equipment</th></tr></thead>
                        <tbody data-activity-rows><tr><td class="profile-log-empty" colspan="4">Loading your activity…</td></tr></tbody>
                    </table>
                </div>
            </section>
            <footer class="profile-modal-pagination">
                <button class="profile-button profile-button-light" type="button" data-activity-prev disabled>Previous</button>
                <span data-activity-page aria-live="polite">Page 1 of 1</span>
                <button class="profile-button profile-button-light" type="button" data-activity-next disabled>Next</button>
            </footer>
        </section>
    </dialog>

    <dialog class="profile-dialog profile-sessions-dialog" aria-labelledby="login-sessions-title" data-profile-sessions-dialog data-open-on-load="{{ session('open_login_sessions') && $sessionManagementAvailable ? 'true' : 'false' }}">
        <section class="profile-sessions-dialog-content">
            <header class="profile-dialog-heading">
                <div><p class="profile-eyebrow">ACCOUNT SECURITY</p><h2 id="login-sessions-title">Login Sessions</h2><p>Review devices and recent sign-in activity for your account.</p></div>
                <button class="profile-dialog-close" type="button" aria-label="Close login sessions" data-profile-dialog-close>&times;</button>
            </header>
            @if ($sessionManagementAvailable)
                <div class="profile-session-list">
                    @forelse ($activeSessions as $activeSession)
                        <article class="profile-session-item">
                            <span class="profile-session-device" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="13" rx="2" /><path d="M8 21h8m-4-4v4" /></svg></span>
                            <span><strong>{{ $activeSession['is_current'] ? 'This device' : 'Active device' }}</strong><small>{{ $activeSession['device'] }}</small><small>{{ $activeSession['ip_address'] }} · {{ $activeSession['last_activity']->diffForHumans() }}</small></span>
                            @if ($activeSession['is_current'])<span class="profile-current-session">Current</span>@endif
                        </article>
                    @empty
                        <p class="profile-muted-copy">No active database sessions were found.</p>
                    @endforelse
                </div>
                <button class="profile-button profile-button-light profile-logout-all-open" type="button" data-profile-logout-all-open>Sign Out All Devices</button>
            @else
                <p class="profile-muted-copy">Session listing and remote sign-out are unavailable with the current session storage driver.</p>
            @endif
            <section class="profile-session-activity" aria-labelledby="session-activity-title">
                <h3 id="session-activity-title">Login Activity</h3>
                @forelse ($loginActivity as $entry)
                    <div class="profile-login-entry">
                        <span class="profile-login-dot {{ $entry->action === 'Login' ? 'is-login' : '' }}" aria-hidden="true"></span>
                        <span><strong>{{ $entry->action === 'Login' ? 'Signed in' : 'Signed out' }}</strong><small>{{ $entry->created_at->format('M j, Y · g:i A') }} · {{ $entry->ip_address ?: 'IP unavailable' }}</small></span>
                    </div>
                @empty
                    <p class="profile-muted-copy">Login activity will appear here after your next sign-in.</p>
                @endforelse
            </section>
        </section>
    </dialog>

    @if ($sessionManagementAvailable)
        <dialog class="profile-dialog profile-confirm-dialog" aria-labelledby="confirm-logout-all-title" data-profile-logout-all-dialog data-open-on-load="{{ $errors->has('logout_all_current_password') ? 'true' : 'false' }}">
            <div class="profile-confirm-content">
                <span class="profile-confirm-icon" aria-hidden="true">!</span>
                <h2 id="confirm-logout-all-title">Sign out all devices?</h2>
                <p>This will end every active session for your account, including this one. Confirm your current password to continue.</p>
                <form method="POST" action="{{ route('profile.sessions.destroy') }}">
                    @csrf
                    <label for="logout-all-current-password">Current Password</label>
                    <input id="logout-all-current-password" type="password" name="logout_all_current_password" autocomplete="current-password" required>
                    @error('logout_all_current_password')<p class="field-error">{{ $message }}</p>@enderror
                    <footer><button class="profile-button profile-button-light" type="button" data-profile-dialog-close>Cancel</button><button class="profile-button profile-button-danger" type="submit">Sign Out All</button></footer>
                </form>
            </div>
        </dialog>
    @endif
@endsection

@push('scripts')
    <script src="{{ asset('js/profile-settings.js') }}" defer></script>
@endpush
