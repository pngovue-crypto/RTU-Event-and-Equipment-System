<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AdminSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::transaction(function (): void {
            $adminRole = Role::where('slug', 'admin')->firstOrFail();
            $admin = User::query()
                ->where('is_initial_admin', true)
                ->orWhere('username', 'Adm2026-01')
                ->orWhere('account_id', 'ADM2026-01')
                ->orWhereIn('role', ['super_admin', 'admin'])
                ->orderBy('id')
                ->first();

            if ($admin === null) {
                User::create([
                    'name' => 'System Administrator',
                    'email' => null,
                    'account_id' => 'ADM2026-01',
                    'employee_id' => 'ADM2026-01',
                    'username' => 'Adm2026-01',
                    'role' => 'admin',
                    'role_id' => $adminRole->id,
                    'account_status' => 'active',
                    'status' => 'active',
                    'is_initial_admin' => true,
                    'first_name' => 'System',
                    'last_name' => 'Administrator',
                    'position' => 'System Administrator',
                    'password' => Hash::make('admin@123'),
                    'must_change_password' => false,
                ]);

                return;
            }

            $admin->forceFill([
                'username' => 'Adm2026-01',
                'employee_id' => $admin->employee_id ?: $admin->account_id ?: 'ADM2026-01',
                'role_id' => $adminRole->id,
                'status' => 'active',
                'account_status' => 'active',
                'is_initial_admin' => true,
                'must_change_password' => false,
            ])->save();
        });
    }
}
