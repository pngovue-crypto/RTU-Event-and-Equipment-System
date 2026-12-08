<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RoleManagementController extends Controller
{
    public function index(): View
    {
        $roles = Role::with('permissions')
            ->whereIn('slug', ['admin', 'staff', 'department_user'])
            ->orderBy('id')
            ->get();
        $permissions = Permission::orderBy('permission_name')->get();

        return view('admin.roles.index', compact('roles', 'permissions'));
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        abort_unless(in_array($role->slug, ['staff', 'department_user'], true), 403);

        $validated = $request->validate([
            'permissions' => ['nullable', 'array', 'max:20'],
            'permissions.*' => ['integer', 'distinct', Rule::exists('permissions', 'id')],
        ]);
        $permissionIds = $validated['permissions'] ?? [];
        $allowedPermissions = $role->slug === 'staff'
            ? ['staff.dashboard.view', 'events.review', 'equipment.manage']
            : ['department.dashboard.view', 'requests.submit', 'requests.view_own'];
        $selectedPermissions = Permission::whereKey($permissionIds)->get();

        abort_if(
            $selectedPermissions->contains(fn (Permission $permission): bool => ! in_array($permission->slug, $allowedPermissions, true)),
            403,
        );

        DB::transaction(function () use ($permissionIds, $request, $role): void {
            $role->permissions()->sync($permissionIds);
            $actor = $request->user();

            ActivityLog::create([
                'user_id' => $actor->id,
                'user_name' => $actor->name,
                'role' => $actor->role,
                'action' => 'Role Permissions Updated',
                'description' => "Updated permissions for {$role->role_name}.",
                'related_type' => Role::class,
                'related_id' => $role->id,
                'department' => $actor->department,
            ]);
        });

        return back()->with('status', "Permissions updated for {$role->role_name}.");
    }
}
