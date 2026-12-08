<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ResetPasswordControllerTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('roleDashboards')]
    public function test_password_reset_clears_temporary_requirement_and_login_redirects_to_role_dashboard(
        string $roleSlug,
        string $dashboardRoute,
    ): void {
        $this->seed();
        $role = Role::where('slug', $roleSlug)->firstOrFail();
        $user = User::factory()->create([
            'email' => "reset-{$roleSlug}@example.com",
            'username' => "reset-{$roleSlug}",
            'account_id' => strtoupper($roleSlug).'-2026-01',
            'employee_id' => strtoupper($roleSlug).'-2026-01',
            'role' => $roleSlug,
            'role_id' => $role->id,
            'status' => 'active',
            'account_status' => 'active',
            'password' => Hash::make('TemporaryPassword@2026'),
            'must_change_password' => true,
        ]);
        DB::table('password_reset_codes')->insert([
            'email' => mb_strtolower($user->email),
            'code_hash' => Hash::make('4827'),
            'expires_at' => now()->addMinutes(10),
            'attempts' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->withSession(['password_reset_code_email' => $user->email])
            ->post(route('password.code.verify'), ['code' => '4827'])
            ->assertRedirect(route('password.reset'));

        $newPassword = 'RtuSecurePassword@2026';
        $this->post(route('password.update'), [
            'password' => $newPassword,
            'password_confirmation' => $newPassword,
        ])->assertRedirect(route('login'));

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'must_change_password' => false,
        ]);
        $this->assertTrue(Hash::check($newPassword, $user->fresh()->password));

        $this->post(route('login.store'), [
            'username' => $user->username,
            'password' => $newPassword,
        ])->assertRedirect(route($dashboardRoute));

        $this->assertAuthenticatedAs($user);
    }

    public static function roleDashboards(): array
    {
        return [
            'MISO staff' => ['staff', 'staff.dashboard'],
            'department user' => ['department_user', 'department.dashboard'],
        ];
    }
}
