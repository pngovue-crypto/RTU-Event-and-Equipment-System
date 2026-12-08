@extends('admin.layout')
@section('title', 'Account Details')
@section('content')
<div class="page-heading"><div><h2>{{ $userAccount->name }}</h2><p>{{ $userAccount->employee_id ?: $userAccount->account_id ?: 'Account ID pending' }} · {{ $userAccount->username ?: 'No username' }} · {{ $userAccount->assignedRole?->role_name ?: ucwords(str_replace('_', ' ', $userAccount->role)) }}</p></div></div>
<section class="panel" style="padding:22px;margin-bottom:18px">
    <form method="POST" action="{{ route('admin.users.update', $userAccount) }}">@csrf @method('PUT')
        <div class="form-grid">
            <label>First Name<input name="first_name" value="{{ old('first_name', $userAccount->first_name ?: explode(' ', $userAccount->name)[0]) }}" required></label>
            <label>Middle Name<input name="middle_name" value="{{ old('middle_name', $userAccount->middle_name) }}"></label>
            <label>Last Name<input name="last_name" value="{{ old('last_name', $userAccount->last_name) }}" required></label>
            <label>Contact Email (optional)<input type="email" name="email" value="{{ old('email', $userAccount->email) }}"></label>
            <label>Contact Number<input name="contact_number" type="tel" value="{{ old('contact_number', $userAccount->contact_number) }}"></label>
            <label>Department<input name="department" value="{{ old('department', $userAccount->department) }}"></label>
            @if($userAccount->account_status === 'deactivated' && ! $userAccount->isAdmin())
                <label>Account Status<input value="Deactivated" disabled></label>
                <input type="hidden" name="account_status" value="deactivated">
            @else
                <label>Account Status<select name="account_status"><option value="active" @selected($userAccount->account_status==='active')>Active</option><option value="inactive" @selected($userAccount->account_status==='inactive')>Inactive</option>@if($userAccount->isAdmin())<option value="deactivated" @selected($userAccount->account_status==='deactivated')>Deactivated</option>@endif</select></label>
            @endif
            @if(!$userAccount->isInitialAdmin() && !$userAccount->isAdmin())<label>Assigned Role<select name="role"><option value="staff" @selected($userAccount->assignedRole?->slug==='staff')>MISO Staff</option><option value="department_user" @selected($userAccount->assignedRole?->slug==='department_user')>Department User</option></select></label>@endif
            @if($userAccount->role === 'staff')
                <label>Position<input name="position" value="{{ old('position', $userAccount->position) }}"></label>
            @endif
        </div>
        <div style="margin-top:14px"><button class="button-primary" type="submit">Save Changes</button></div>
    </form>
</section>
<section class="panel"><div class="panel-header"><h3>Recent Account Activity</h3></div><table class="data-table"><thead><tr><th>Action</th><th>Description</th><th>Date</th></tr></thead><tbody>@foreach($activityLogs as $log)<tr><td>{{ $log->action }}</td><td>{{ $log->description }}</td><td>{{ $log->created_at->format('Y-m-d g:i A') }}</td></tr>@endforeach</tbody></table></section>
@endsection
