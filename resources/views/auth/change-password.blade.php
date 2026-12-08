@extends(auth()->user()->hasRole('department_user') ? 'admin.layout' : 'auth.layout')
@section('title', auth()->user()->hasRole('department_user') ? 'Profile Settings' : 'Change Password')
@section('content')
@if (auth()->user()->hasRole('department_user'))
    <div class="page-heading">
        <div>
            <p class="dashboard-eyebrow">ACCOUNT SETTINGS</p>
            <h2>Profile Settings</h2>
            <p>Update your account password.</p>
        </div>
    </div>
    <section class="panel department-profile-settings">
@else
    <header class="form-heading"><h2>Change Temporary Password</h2><p>Create a secure password before continuing.</p></header>
@endif
<form method="POST" action="{{ route('password.change.update') }}" class="{{ auth()->user()->hasRole('department_user') ? 'department-profile-form' : 'auth-form' }}">
    @csrf @method('PUT')
    <div class="field"><label for="current_password">{{ auth()->user()->hasRole('department_user') ? 'Current Password' : 'Temporary Password' }}</label><input id="current_password" name="current_password" type="password" required autocomplete="current-password"></div>
    <div class="field"><label for="password">New Password</label><input id="password" name="password" type="password" required autocomplete="new-password"></div>
    <div class="field"><label for="password_confirmation">Confirm New Password</label><input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password"></div>
    @foreach($errors->all() as $error)<p class="field-error">{{ $error }}</p>@endforeach
    <button class="{{ auth()->user()->hasRole('department_user') ? 'button-primary' : 'submit-button' }}" type="submit">Update Password</button>
</form>
@if (auth()->user()->hasRole('department_user'))
    </section>
@endif
@endsection
