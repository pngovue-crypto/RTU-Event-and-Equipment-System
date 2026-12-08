@extends('admin.layout')
@section('title', 'Roles & Permissions')
@section('content')
<div class="page-heading"><div><h2>Roles &amp; Permissions</h2><p>Review and assign least-privilege permissions to non-admin roles.</p></div></div>
@if (session('status')) <div class="alert-success">{{ session('status') }}</div> @endif
@foreach($roles as $role)
<section class="panel" style="padding:22px;margin-bottom:18px">
    <div class="panel-header"><h3>{{ $role->role_name }}</h3><span class="badge">{{ $role->users()->count() }} accounts</span></div>
    @if($role->slug === 'admin')
        <p>Administrative permissions are fixed to prevent accidental lockout.</p>
        <div class="form-grid">@foreach($role->permissions as $permission)<span>{{ $permission->permission_name }}</span>@endforeach</div>
    @else
        <form method="POST" action="{{ route('admin.roles.permissions.update', $role) }}">
            @csrf
            @method('PUT')
            <div class="form-grid">
                @foreach($permissions->whereIn('slug', $role->slug === 'staff' ? ['staff.dashboard.view', 'events.review', 'equipment.manage'] : ['department.dashboard.view', 'requests.submit', 'requests.view_own']) as $permission)
                    <label><input type="checkbox" name="permissions[]" value="{{ $permission->id }}" @checked($role->permissions->contains('id', $permission->id))> {{ $permission->permission_name }}</label>
                @endforeach
            </div>
            <button class="button-primary" type="submit" style="margin-top:14px">Save Permissions</button>
        </form>
    @endif
</section>
@endforeach
@endsection
