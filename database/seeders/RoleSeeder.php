<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $roles = [
            'admin' => ['Admin', 'Full administrative access.'],
            'staff' => ['MISO Staff', 'Authorized MISO operations access.'],
            'department_user' => ['Department User', 'Department event and equipment request access.'],
        ];

        foreach ($roles as $slug => [$name, $description]) {
            Role::updateOrCreate(
                ['slug' => $slug],
                ['role_name' => $name, 'description' => $description],
            );
        }

        $permissions = [
            'admin.dashboard.view' => 'View the administrative dashboard.',
            'accounts.manage' => 'Create and manage user accounts.',
            'accounts.import' => 'Preview and import account spreadsheets.',
            'imports.view' => 'View account import history.',
            'roles.manage' => 'Manage roles and role permissions.',
            'settings.manage' => 'Manage administrative settings.',
            'reports.view' => 'View and export administrative reports.',
            'activity.view' => 'View account and system activity logs.',
            'staff.dashboard.view' => 'View MISO staff operations.',
            'events.review' => 'Review event requests.',
            'equipment.manage' => 'Manage equipment and reservations.',
            'department.dashboard.view' => 'View the department dashboard.',
            'requests.submit' => 'Submit event and equipment requests.',
            'requests.view_own' => 'View requests submitted by the signed-in user.',
        ];

        $permissionIds = [];

        foreach ($permissions as $slug => $description) {
            $permission = Permission::updateOrCreate(
                ['slug' => $slug],
                ['permission_name' => $slug, 'description' => $description],
            );
            $permissionIds[$slug] = $permission->id;
        }

        Role::where('slug', 'admin')->firstOrFail()->permissions()->sync(array_values($permissionIds));
        Role::where('slug', 'staff')->firstOrFail()->permissions()->sync([
            $permissionIds['staff.dashboard.view'],
            $permissionIds['events.review'],
            $permissionIds['equipment.manage'],
        ]);
        Role::where('slug', 'department_user')->firstOrFail()->permissions()->sync([
            $permissionIds['department.dashboard.view'],
            $permissionIds['requests.submit'],
            $permissionIds['requests.view_own'],
        ]);
    }
}
