<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class DepartmentAccountCreationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_a_department_user_with_a_user_selected_password(): void
    {
        $admin = $this->authenticateAdmin();

        $response = $this->postJson(route('admin.users.store'), [
            'role' => 'department_user',
            'first_name' => 'Avery',
            'last_name' => 'Dean',
            'middle_name' => 'Q',
            'email' => 'avery.dean@gmail.com',
            'employee_id' => 'DEP2026-03',
            'contact_number' => '09171234567',
            'department' => 'College of Engineering (CEng)',
            'user_type' => 'Dean',
            'password' => 'DepA1!xy',
            'password_confirmation' => 'DepA1!xy',
        ]);

        $response->assertCreated()
            ->assertJsonMissingPath('temporary_password');
        $user = User::where('email', 'avery.dean@gmail.com')->firstOrFail();
        $this->assertSame('department_user', $user->assignedRole->slug);
        $this->assertSame('DEP2026-03', $user->account_id);
        $this->assertSame('DEP2026-03', $user->employee_id);
        $this->assertSame('DEP2026-03', $user->username);
        $this->assertSame('College of Engineering (CEng)', $user->department);
        $this->assertSame('Q.', $user->middle_name);
        $this->assertSame('Avery Q. Dean', $user->name);
        $this->assertSame('Dean', $user->user_type);
        $this->assertNull($user->course);
        $this->assertNull($user->year_level);
        $this->assertSame('09171234567', $user->contact_number);
        $this->assertNull($user->address);
        $this->assertFalse($user->must_change_password);
        $this->assertFalse($user->registration_eligible);
        $this->assertTrue(Hash::check('DepA1!xy', $user->password));
        $this->assertAuthenticatedAs($admin);

        $this->get(route('admin.users.departments'))
            ->assertOk()
            ->assertSee('name="department"', false)
            ->assertSee('name="user_type"', false)
            ->assertSee('name="employee_id"', false)
            ->assertSee('DEP2026-03')
            ->assertSee('College of Engineering (CEng)')
            ->assertSee('Dean')
            ->assertSee('Faculty Member')
            ->assertDontSee('Other Personnel')
            ->assertDontSee('data-department-user-type', false)
            ->assertDontSee('name="course"', false)
            ->assertDontSee('name="year_level"', false)
            ->assertDontSee('name="address"', false)
            ->assertDontSee('data-edit-email=', false)
            ->assertSee('data-password-toggle="create-account-password"', false)
            ->assertSee('data-password-strength-input="create-account-password-strength"', false);

        auth()->logout();
        $this->post(route('login.store'), [
            'username' => $user->username,
            'password' => 'DepA1!xy',
        ])->assertRedirect(route('department.dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_admin_can_create_staff_with_a_confirmed_password_and_without_a_position(): void
    {
        $this->authenticateAdmin();

        $response = $this->postJson(route('admin.users.store'), [
            'role' => 'staff',
            'first_name' => 'Morgan',
            'last_name' => 'Staff',
            'email' => 'morgan.staff@gmail.com',
            'contact_number' => '09181234567',
            'password' => 'StaffA1!',
            'password_confirmation' => 'StaffA1!',
        ]);

        $response->assertCreated()
            ->assertJsonMissingPath('temporary_password')
            ->assertJsonMissingPath('account.password');

        $user = User::where('email', 'morgan.staff@gmail.com')->firstOrFail();
        $this->assertTrue(Hash::check('StaffA1!', $user->password));
        $this->assertFalse($user->must_change_password);
        $this->assertNull($user->position);
        $this->assertFalse($user->registration_eligible);
        $this->assertSame('09181234567', $user->contact_number);

        auth()->logout();
        $this->post(route('login.store'), [
            'username' => $user->username,
            'password' => 'StaffA1!',
        ])->assertRedirect(route('staff.dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_admin_can_create_staff_with_a_formatted_id_and_philippine_mobile_number(): void
    {
        $this->authenticateAdmin();

        $response = $this->postJson(route('admin.users.store'), [
            'role' => 'staff',
            'first_name' => 'Riley',
            'middle_name' => 'N',
            'last_name' => 'Staff',
            'email' => 'riley.staff@gmail.com',
            'employee_id' => 'STF2026-05',
            'contact_number' => '+63 917 123 4567',
            'password' => 'StaffPassword!2026',
            'password_confirmation' => 'StaffPassword!2026',
        ]);

        $response->assertCreated();
        $staff = User::where('email', 'riley.staff@gmail.com')->firstOrFail();
        $this->assertSame('STF2026-05', $staff->employee_id);
        $this->assertSame('STF2026-05', $staff->account_id);
        $this->assertSame('STF2026-05', $staff->username);
        $this->assertSame('N.', $staff->middle_name);
        $this->assertSame('Riley N. Staff', $staff->name);
        $this->assertSame('+63 917 123 4567', $staff->contact_number);
    }

    public function test_department_account_creation_rejects_a_gmail_address_used_by_another_account(): void
    {
        $this->authenticateAdmin();
        User::factory()->create([
            'account_id' => 'DEP2026-90',
            'email' => 'shared.department@gmail.com',
        ]);

        $this->postJson(route('admin.users.store'), [
            'role' => 'department_user',
            'first_name' => 'Taylor',
            'last_name' => 'Dean',
            'email' => 'SHARED.DEPARTMENT@GMAIL.COM',
            'employee_id' => 'DEP2026-91',
            'department' => 'College of Education (CEd)',
            'user_type' => 'Dean',
            'password' => 'DepartmentPassword!2026',
            'password_confirmation' => 'DepartmentPassword!2026',
        ])->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'This email address is already assigned to another account.');

        $this->assertSame(1, User::where('email', 'shared.department@gmail.com')->count());
    }

    public function test_department_account_update_rejects_an_email_used_by_another_account(): void
    {
        $this->authenticateAdmin();
        $departmentRole = Role::where('slug', 'department_user')->firstOrFail();
        $departmentUser = User::factory()->create([
            'account_id' => 'DEP2026-24',
            'employee_id' => 'DEP2026-24',
            'username' => 'DEP2026-24',
            'role' => 'department_user',
            'role_id' => $departmentRole->id,
            'first_name' => 'Jordan',
            'last_name' => 'Dean',
            'name' => 'Jordan Dean',
            'email' => 'jordan.dean@gmail.com',
            'department' => 'College of Education (CEd)',
            'user_type' => 'Dean',
            'account_status' => 'active',
            'status' => 'active',
        ]);
        User::factory()->create([
            'account_id' => 'DEP2026-25',
            'email' => 'taken.department@gmail.com',
        ]);

        $this->putJson(route('admin.users.update', $departmentUser), [
            'employee_id' => 'DEP2026-24',
            'first_name' => 'Jordan',
            'last_name' => 'Dean',
            'email' => 'TAKEN.DEPARTMENT@GMAIL.COM',
            'account_status' => 'active',
            'user_type' => 'Dean',
            'department' => 'College of Education (CEd)',
        ])->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'This email address is already assigned to another account.');

        $this->assertSame('jordan.dean@gmail.com', $departmentUser->fresh()->email);
    }

    public function test_admin_cannot_change_existing_staff_or_department_user_email(): void
    {
        $this->authenticateAdmin();
        $staffRole = Role::where('slug', 'staff')->firstOrFail();
        $departmentRole = Role::where('slug', 'department_user')->firstOrFail();
        $staff = User::factory()->create([
            'account_id' => 'STF2026-31',
            'employee_id' => 'STF2026-31',
            'username' => 'STF2026-31',
            'role' => 'staff',
            'role_id' => $staffRole->id,
            'first_name' => 'Morgan',
            'last_name' => 'Staff',
            'name' => 'Morgan Staff',
            'email' => 'morgan.staff@gmail.com',
            'account_status' => 'active',
            'status' => 'active',
        ]);
        $departmentUser = User::factory()->create([
            'account_id' => 'DEP2026-31',
            'employee_id' => 'DEP2026-31',
            'username' => 'DEP2026-31',
            'role' => 'department_user',
            'role_id' => $departmentRole->id,
            'first_name' => 'Jordan',
            'last_name' => 'Dean',
            'name' => 'Jordan Dean',
            'email' => 'jordan.dean@gmail.com',
            'department' => 'College of Education (CEd)',
            'user_type' => 'Dean',
            'account_status' => 'active',
            'status' => 'active',
        ]);

        $this->putJson(route('admin.users.update', $staff), [
            'first_name' => 'Morgan',
            'last_name' => 'Staff',
            'email' => 'new.staff@gmail.com',
            'account_status' => 'active',
        ])->assertOk();

        $this->putJson(route('admin.users.update', $departmentUser), [
            'employee_id' => 'DEP2026-31',
            'first_name' => 'Jordan',
            'last_name' => 'Dean',
            'email' => 'new.department@gmail.com',
            'account_status' => 'active',
            'user_type' => 'Dean',
            'department' => 'College of Education (CEd)',
        ])->assertOk();

        $this->assertSame('morgan.staff@gmail.com', $staff->fresh()->email);
        $this->assertSame('jordan.dean@gmail.com', $departmentUser->fresh()->email);
    }

    public function test_department_account_creation_requires_a_confirmed_complex_password(): void
    {
        $this->authenticateAdmin();

        $this->postJson(route('admin.users.store'), [
            'role' => 'department_user',
            'first_name' => 'Invalid',
            'last_name' => 'Password',
            'email' => 'invalid.password@gmail.com',
            'department' => 'College of Engineering (CEng)',
            'user_type' => 'Dean',
            'password' => 'weakpassword!AA',
            'password_confirmation' => 'weakpassword!AA',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('password');

        $this->assertDatabaseMissing('users', ['email' => 'invalid.password@gmail.com']);
    }

    public function test_staff_creation_rejects_a_middle_name_longer_than_one_initial(): void
    {
        $this->authenticateAdmin();

        $this->postJson(route('admin.users.store'), [
            'role' => 'staff',
            'first_name' => 'Invalid',
            'middle_name' => 'AB.',
            'last_name' => 'Initial',
            'email' => 'invalid.initial@gmail.com',
            'password' => 'StaffPassword!2026',
            'password_confirmation' => 'StaffPassword!2026',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('middle_name');

        $this->assertDatabaseMissing('users', ['email' => 'invalid.initial@gmail.com']);
    }

    public function test_staff_creation_rejects_ids_outside_the_system_format(): void
    {
        $this->authenticateAdmin();

        $this->postJson(route('admin.users.store'), [
            'role' => 'staff',
            'first_name' => 'Invalid',
            'last_name' => 'ID',
            'email' => 'invalid.id@gmail.com',
            'employee_id' => 'MISO-EMP-741',
            'password' => 'StaffPassword!2026',
            'password_confirmation' => 'StaffPassword!2026',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('employee_id')
            ->assertJsonPath('errors.employee_id.0', 'Use the STFYYYY-## format with exactly two digits after the hyphen (for example, STF2026-05).');

        $this->assertDatabaseMissing('users', ['email' => 'invalid.id@gmail.com']);
    }

    public function test_staff_creation_rejects_ids_with_more_than_two_digits_after_the_hyphen(): void
    {
        $this->authenticateAdmin();

        $this->postJson(route('admin.users.store'), [
            'role' => 'staff',
            'first_name' => 'Invalid',
            'last_name' => 'LongID',
            'email' => 'invalid.long-id@gmail.com',
            'employee_id' => 'STF2026-0333333333333333333',
            'password' => 'StaffPassword!2026',
            'password_confirmation' => 'StaffPassword!2026',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('employee_id')
            ->assertJsonPath('errors.employee_id.0', 'Use the STFYYYY-## format with exactly two digits after the hyphen (for example, STF2026-05).');

        $this->assertDatabaseMissing('users', ['email' => 'invalid.long-id@gmail.com']);
    }

    public function test_generated_staff_id_does_not_exceed_two_suffix_digits(): void
    {
        $this->authenticateAdmin();
        $staffRole = Role::where('slug', 'staff')->firstOrFail();
        $year = date('Y');

        for ($sequence = 1; $sequence <= 99; $sequence++) {
            $staffId = sprintf('STF%s-%02d', $year, $sequence);
            User::factory()->create([
                'account_id' => $staffId,
                'employee_id' => $staffId,
                'username' => $staffId,
                'email' => "existing.staff.{$sequence}@example.com",
                'role' => 'staff',
                'role_id' => $staffRole->id,
                'status' => 'active',
                'account_status' => 'active',
            ]);
        }

        $this->postJson(route('admin.users.store'), [
            'role' => 'staff',
            'first_name' => 'Overflow',
            'last_name' => 'Staff',
            'email' => 'overflow.staff@gmail.com',
            'password' => 'StaffPassword!2026',
            'password_confirmation' => 'StaffPassword!2026',
        ])->assertUnprocessable()
            ->assertJsonPath('errors.employee_id.0', 'No two-digit staff ID remains for the current year. Contact the administrator.');

        $this->assertDatabaseMissing('users', ['email' => 'overflow.staff@gmail.com']);
    }

    public function test_staff_creation_rejects_an_id_already_used_by_an_account(): void
    {
        $this->authenticateAdmin();
        $staffRole = Role::where('slug', 'staff')->firstOrFail();
        User::factory()->create([
            'account_id' => 'STF2026-01',
            'employee_id' => 'STF2026-01',
            'username' => 'STF2026-01',
            'role' => 'staff',
            'role_id' => $staffRole->id,
            'status' => 'active',
            'account_status' => 'active',
        ]);

        $this->postJson(route('admin.users.store'), [
            'role' => 'staff',
            'first_name' => 'Duplicate',
            'last_name' => 'Staff',
            'email' => 'duplicate.staff@gmail.com',
            'employee_id' => 'stf2026-01',
            'password' => 'StaffPassword!2026',
            'password_confirmation' => 'StaffPassword!2026',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('employee_id')
            ->assertJsonPath('errors.employee_id.0', 'This staff ID already has an account.');

        $this->assertDatabaseMissing('users', ['email' => 'duplicate.staff@gmail.com']);
    }

    public function test_staff_creation_rejects_non_philippine_mobile_numbers_with_a_clear_message(): void
    {
        $this->authenticateAdmin();

        $this->postJson(route('admin.users.store'), [
            'role' => 'staff',
            'first_name' => 'Invalid',
            'last_name' => 'Number',
            'email' => 'invalid.number@gmail.com',
            'contact_number' => '+1 555 010 1234',
            'password' => 'StaffPassword!2026',
            'password_confirmation' => 'StaffPassword!2026',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('contact_number')
            ->assertJsonPath('errors.contact_number.0', 'Use 09 followed by 9 digits, or the +63 9XX XXX XXXX format.');
    }

    public function test_staff_account_can_be_updated_from_the_in_page_edit_modal(): void
    {
        $this->authenticateAdmin();
        $staffRole = Role::where('slug', 'staff')->firstOrFail();
        $staff = User::factory()->create([
            'account_id' => 'STF2026-02',
            'employee_id' => 'STF2026-02',
            'username' => 'STF2026-02',
            'role' => 'staff',
            'role_id' => $staffRole->id,
            'status' => 'active',
            'account_status' => 'active',
        ]);

        $this->postJson(route('admin.users.update', $staff), [
            '_method' => 'PUT',
            'employee_id' => 'STF2026-03',
            'first_name' => 'Jamie',
            'middle_name' => 'n',
            'last_name' => 'Updated',
            'email' => $staff->email,
            'contact_number' => '+63 918 555 0101',
            'account_status' => 'active',
        ])->assertOk()
            ->assertJsonPath('message', 'Staff account updated.');

        $staff->refresh();
        $this->assertSame('STF2026-03', $staff->employee_id);
        $this->assertSame('STF2026-03', $staff->account_id);
        $this->assertSame('STF2026-03', $staff->username);
        $this->assertSame('Jamie N. Updated', $staff->name);
        $this->assertSame('N.', $staff->middle_name);
        $this->assertSame('+63 918 555 0101', $staff->contact_number);
    }

    public function test_department_user_can_be_edited_from_the_management_page_and_middle_initial_is_normalized(): void
    {
        $admin = $this->authenticateAdmin();
        $departmentRole = Role::where('slug', 'department_user')->firstOrFail();
        $departmentUser = User::factory()->create([
            'account_id' => 'DEP2026-21',
            'employee_id' => 'DEP2026-21',
            'username' => 'DEP2026-21',
            'role' => 'department_user',
            'role_id' => $departmentRole->id,
            'name' => 'Jordan N. Dean',
            'first_name' => 'Jordan',
            'middle_name' => 'N.',
            'last_name' => 'Dean',
            'email' => 'jordan.dean@gmail.com',
            'user_type' => 'Faculty Member',
            'department' => 'College of Arts and Sciences (CAS)',
            'account_status' => 'active',
            'status' => 'active',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.users.departments'))
            ->assertOk()
            ->assertSee('data-open-edit-modal', false)
            ->assertSee('data-edit-modal', false)
            ->assertSee('data-edit-employee-id="DEP2026-21"', false)
            ->assertSee('Dep ID Number')
            ->assertSee('Edit Department User')
            ->assertDontSee('href="'.route('admin.users.show', $departmentUser).'"', false)
            ->assertSee('name="middle_name" maxlength="2" pattern="[A-Za-z]\\.?"', false);

        $this->postJson(route('admin.users.update', $departmentUser), [
            '_method' => 'PUT',
            'employee_id' => 'dep2026-23',
            'first_name' => 'Jordan',
            'middle_name' => 'q',
            'last_name' => 'Updated',
            'email' => 'jordan.dean@gmail.com',
            'contact_number' => '09171234567',
            'account_status' => 'active',
            'user_type' => 'Faculty Member',
            'department' => 'College of Engineering (CEng)',
        ])->assertOk()
            ->assertJsonPath('message', 'Department user account updated.');

        $departmentUser->refresh();
        $this->assertSame('DEP2026-23', $departmentUser->account_id);
        $this->assertSame('DEP2026-23', $departmentUser->employee_id);
        $this->assertSame('DEP2026-23', $departmentUser->username);
        $this->assertSame('Jordan Q. Updated', $departmentUser->name);
        $this->assertSame('Q.', $departmentUser->middle_name);
        $this->assertSame('Faculty Member', $departmentUser->user_type);
        $this->assertSame('College of Engineering (CEng)', $departmentUser->department);
    }

    public function test_department_user_update_rejects_middle_initial_with_more_than_one_letter(): void
    {
        $this->authenticateAdmin();
        $departmentRole = Role::where('slug', 'department_user')->firstOrFail();
        $departmentUser = User::factory()->create([
            'account_id' => 'DEP2026-22',
            'employee_id' => 'DEP2026-22',
            'role' => 'department_user',
            'role_id' => $departmentRole->id,
            'first_name' => 'Jordan',
            'last_name' => 'Dean',
            'user_type' => 'Dean',
            'department' => 'College of Arts and Sciences (CAS)',
            'account_status' => 'active',
            'status' => 'active',
        ]);

        $this->postJson(route('admin.users.update', $departmentUser), [
            '_method' => 'PUT',
            'first_name' => 'Jordan',
            'middle_name' => 'AB',
            'last_name' => 'Dean',
            'email' => $departmentUser->email,
            'account_status' => 'active',
            'department' => 'College of Arts and Sciences (CAS)',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('middle_name')
            ->assertJsonPath('errors.middle_name.0', 'Middle Initial must be one letter, with or without a period (for example, N.).');

        $this->assertNull($departmentUser->fresh()->middle_name);
    }

    public function test_department_user_update_rejects_ids_with_more_than_two_suffix_digits(): void
    {
        $this->authenticateAdmin();
        $departmentRole = Role::where('slug', 'department_user')->firstOrFail();
        $departmentUser = User::factory()->create([
            'account_id' => 'DEP2026-23',
            'employee_id' => 'DEP2026-23',
            'username' => 'DEP2026-23',
            'role' => 'department_user',
            'role_id' => $departmentRole->id,
            'user_type' => 'Dean',
            'department' => 'College of Arts and Sciences (CAS)',
            'account_status' => 'active',
            'status' => 'active',
        ]);

        $this->postJson(route('admin.users.update', $departmentUser), [
            '_method' => 'PUT',
            'employee_id' => 'DEP2026-123',
            'first_name' => 'Jordan',
            'last_name' => 'Dean',
            'email' => $departmentUser->email,
            'account_status' => 'active',
            'department' => 'College of Arts and Sciences (CAS)',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('employee_id')
            ->assertJsonPath('errors.employee_id.0', 'Use the DEPYYYY-## format with exactly two digits after the hyphen (for example, DEP2026-03).');

        $this->assertSame('DEP2026-23', $departmentUser->fresh()->account_id);
    }

    public function test_department_user_update_rejects_an_id_already_used_by_another_account(): void
    {
        $this->authenticateAdmin();
        $departmentRole = Role::where('slug', 'department_user')->firstOrFail();
        $departmentUser = User::factory()->create([
            'account_id' => 'DEP2026-24',
            'employee_id' => 'DEP2026-24',
            'username' => 'DEP2026-24',
            'role' => 'department_user',
            'role_id' => $departmentRole->id,
            'user_type' => 'Dean',
            'department' => 'College of Arts and Sciences (CAS)',
            'account_status' => 'active',
            'status' => 'active',
        ]);
        User::factory()->create([
            'account_id' => 'DEP2026-25',
            'employee_id' => 'DEP2026-25',
            'username' => 'DEP2026-25',
            'role' => 'department_user',
            'role_id' => $departmentRole->id,
        ]);

        $this->postJson(route('admin.users.update', $departmentUser), [
            '_method' => 'PUT',
            'employee_id' => 'DEP2026-25',
            'first_name' => 'Jordan',
            'last_name' => 'Dean',
            'email' => $departmentUser->email,
            'account_status' => 'active',
            'department' => 'College of Arts and Sciences (CAS)',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('employee_id')
            ->assertJsonPath('errors.employee_id.0', 'This Dep ID already has an account.');

        $this->assertSame('DEP2026-24', $departmentUser->fresh()->account_id);
    }

    public function test_staff_account_update_rejects_ids_with_more_than_two_suffix_digits(): void
    {
        $this->authenticateAdmin();
        $staffRole = Role::where('slug', 'staff')->firstOrFail();
        $staff = User::factory()->create([
            'account_id' => 'STF2026-02',
            'employee_id' => 'STF2026-02',
            'username' => 'STF2026-02',
            'role' => 'staff',
            'role_id' => $staffRole->id,
            'status' => 'active',
            'account_status' => 'active',
        ]);

        $this->postJson(route('admin.users.update', $staff), [
            '_method' => 'PUT',
            'employee_id' => 'STF2026-0333333333333333333',
            'first_name' => 'Jamie',
            'last_name' => 'Updated',
            'email' => $staff->email,
            'account_status' => 'active',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('employee_id')
            ->assertJsonPath('errors.employee_id.0', 'Use the STFYYYY-## format with exactly two digits after the hyphen (for example, STF2026-05).');

        $this->assertSame('STF2026-02', $staff->fresh()->employee_id);
    }

    public function test_staff_position_remains_editable_on_the_account_details_page(): void
    {
        $this->authenticateAdmin();
        $role = Role::where('slug', 'staff')->firstOrFail();
        $staff = User::factory()->create([
            'account_id' => 'STF-EDIT-01',
            'employee_id' => 'STF-EDIT-01',
            'username' => 'staff-edit-01',
            'role' => 'staff',
            'role_id' => $role->id,
            'status' => 'active',
            'account_status' => 'active',
        ]);

        $this->put(route('admin.users.update', $staff), [
            'first_name' => 'Taylor',
            'last_name' => 'Staff',
            'email' => $staff->email,
            'account_status' => 'active',
            'role' => 'staff',
            'position' => 'Systems Analyst',
        ])->assertRedirect();

        $this->assertSame('Systems Analyst', $staff->fresh()->position);
    }

    public function test_staff_account_actions_appear_above_the_live_search(): void
    {
        $admin = $this->authenticateAdmin();

        $response = $this->actingAs($admin)
            ->get(route('admin.users.staff'))
            ->assertOk()
            ->assertSee('Create Account')
            ->assertSee('View Deactivated Accounts')
            ->assertSee('aria-label="Import Legacy Accounts"', false)
            ->assertSee('class="button-secondary button-import-icon"', false)
            ->assertDontSee('Import Legacy Accounts</button>', false)
            ->assertSee('Download Staff Import Template')
            ->assertDontSee('Download Staff Import Sheet')
            ->assertSee('data-deactivated-search', false)
            ->assertSee('data-user-list-url="'.route('admin.users.staff').'"', false)
            ->assertSee('data-live-search', false)
            ->assertDontSee('name="address"', false)
            ->assertDontSee('name="position"', false)
            ->assertSee('data-edit-account-form', false)
            ->assertSeeInOrder([
                'name="employee_id"',
                'name="first_name"',
                'name="middle_name"',
                'name="last_name"',
                'name="contact_number"',
                'name="email"',
                'name="password"',
            ], false)
            ->assertSee('class="import-mode-select"', false)
            ->assertDontSee('type="submit">Filter</button>', false)
            ->assertDontSee('Reset')
            ->assertDontSee('table-secondary-line')
            ->assertSeeInOrder([
                'management-heading-actions',
                'Create Account',
                'View Deactivated Accounts',
                'aria-label="Import Legacy Accounts"',
                'management-search-toolbar',
            ], false);
    }

    public function test_staff_details_page_does_not_render_student_only_fields(): void
    {
        $admin = $this->authenticateAdmin();
        $staffRole = Role::where('slug', 'staff')->firstOrFail();
        $staff = User::factory()->create([
            'role' => 'staff',
            'role_id' => $staffRole->id,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.users.show', $staff))
            ->assertOk()
            ->assertDontSee('name="user_type"', false)
            ->assertDontSee('name="course"', false)
            ->assertDontSee('name="year_level"', false);
    }

    public function test_department_account_ignores_legacy_student_fields(): void
    {
        $this->authenticateAdmin();

        $this->postJson(route('admin.users.store'), [
            'role' => 'department_user',
            'first_name' => 'Dana',
            'last_name' => 'Dean',
            'email' => 'dana.dean@gmail.com',
            'department' => 'College of Engineering (CEng)',
            'user_type' => 'Dean',
            'course' => 'Tampered Course',
            'year_level' => 'Tampered Year',
            'password' => 'DepartmentPassword!2026',
            'password_confirmation' => 'DepartmentPassword!2026',
        ])->assertCreated();

        $dean = User::where('email', 'dana.dean@gmail.com')->firstOrFail();
        $this->assertSame('Dean', $dean->user_type);
        $this->assertNull($dean->course);
        $this->assertNull($dean->year_level);
    }

    public function test_department_account_creation_requires_gmail_and_department(): void
    {
        $this->authenticateAdmin();

        $this->postJson(route('admin.users.store'), [
            'role' => 'department_user',
            'first_name' => 'Invalid',
            'last_name' => 'Department User',
            'email' => 'invalid@example.com',
            'user_type' => 'Dean',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'department']);

        $this->assertDatabaseMissing('users', ['email' => 'invalid@example.com']);
    }

    public function test_department_creation_rejects_ids_with_more_than_two_suffix_digits(): void
    {
        $this->authenticateAdmin();

        $this->postJson(route('admin.users.store'), [
            'role' => 'department_user',
            'first_name' => 'Invalid',
            'last_name' => 'Long ID',
            'email' => 'invalid.department-id@gmail.com',
            'employee_id' => 'DEP2026-033',
            'department' => 'College of Engineering (CEng)',
            'user_type' => 'Dean',
            'password' => 'DepartmentPassword!2026',
            'password_confirmation' => 'DepartmentPassword!2026',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('employee_id')
            ->assertJsonPath('errors.employee_id.0', 'Use the DEPYYYY-## format with exactly two digits after the hyphen (for example, DEP2026-03).');

        $this->assertDatabaseMissing('users', ['email' => 'invalid.department-id@gmail.com']);
    }

    public function test_generated_department_id_uses_a_two_digit_suffix(): void
    {
        $this->authenticateAdmin();

        $this->postJson(route('admin.users.store'), [
            'role' => 'department_user',
            'first_name' => 'Generated',
            'last_name' => 'Department',
            'email' => 'generated.department@gmail.com',
            'department' => 'College of Education (CEd)',
            'user_type' => 'Dean',
            'password' => 'DepartmentPassword!2026',
            'password_confirmation' => 'DepartmentPassword!2026',
        ])->assertCreated();

        $this->assertDatabaseHas('users', [
            'account_id' => 'DEP'.date('Y').'-01',
            'employee_id' => 'DEP'.date('Y').'-01',
            'username' => 'DEP'.date('Y').'-01',
        ]);
    }

    public function test_other_personnel_is_not_an_allowed_department_user_role(): void
    {
        $this->authenticateAdmin();
        $account = [
            'role' => 'department_user',
            'first_name' => 'Casey',
            'last_name' => 'Registrar',
            'email' => 'casey.registrar@gmail.com',
            'department' => 'Institute of Computer Studies (ICS)',
            'user_type' => 'Other Personnel',
            'password' => 'DepartmentPassword!2026',
            'password_confirmation' => 'DepartmentPassword!2026',
        ];

        $this->postJson(route('admin.users.store'), $account)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('user_type');

        $this->assertDatabaseMissing('users', ['email' => 'casey.registrar@gmail.com']);
    }

    public function test_department_users_can_be_filtered_by_role_and_department(): void
    {
        $admin = $this->authenticateAdmin();
        $departmentRole = Role::where('slug', 'department_user')->firstOrFail();
        User::factory()->create([
            'name' => 'Dean CAS',
            'account_id' => 'DEP-FILTER-01',
            'employee_id' => 'DEP-FILTER-01',
            'role' => 'department_user',
            'role_id' => $departmentRole->id,
            'user_type' => 'Dean',
            'department' => 'College of Arts and Sciences (CAS)',
            'account_status' => 'active',
            'status' => 'active',
        ]);
        User::factory()->create([
            'name' => 'Dean CBEA',
            'account_id' => 'DEP-FILTER-02',
            'employee_id' => 'DEP-FILTER-02',
            'role' => 'department_user',
            'role_id' => $departmentRole->id,
            'user_type' => 'Dean',
            'department' => 'College of Business, Entrepreneurship and Accountancy (CBEA)',
            'account_status' => 'active',
            'status' => 'active',
        ]);
        User::factory()->create([
            'name' => 'Faculty CAS',
            'account_id' => 'DEP-FILTER-03',
            'employee_id' => 'DEP-FILTER-03',
            'role' => 'department_user',
            'role_id' => $departmentRole->id,
            'user_type' => 'Faculty Member',
            'department' => 'College of Arts and Sciences (CAS)',
            'account_status' => 'active',
            'status' => 'active',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.users.departments', [
                'user_type' => 'Dean',
                'department' => 'College of Arts and Sciences (CAS)',
            ]))
            ->assertOk()
            ->assertSee('Dean CAS')
            ->assertDontSee('Dean CBEA')
            ->assertDontSee('Faculty CAS');
    }

    public function test_department_user_table_shows_only_the_requested_account_columns(): void
    {
        $admin = $this->authenticateAdmin();
        $role = Role::where('slug', 'department_user')->firstOrFail();
        User::factory()->create([
            'name' => 'Jordan Dean',
            'account_id' => 'DEP-TABLE-01',
            'employee_id' => 'DEP-TABLE-01',
            'role' => 'department_user',
            'role_id' => $role->id,
            'user_type' => 'Faculty Member',
            'department' => 'College of Science',
            'email' => 'jordan.dean@gmail.com',
            'contact_number' => '+63 917 123 4567',
            'status' => 'active',
            'account_status' => 'active',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.users.departments'))
            ->assertOk()
            ->assertSee('<th>Dep ID</th>', false)
            ->assertSee('<th>Full Name</th>', false)
            ->assertSee('<th>Role</th>', false)
            ->assertSee('<th>Department</th>', false)
            ->assertSee('<th>Gmail Address</th>', false)
            ->assertSee('<th>Contact Number</th>', false)
            ->assertSee('<th>Account Status</th>', false)
            ->assertSee('<th>Actions</th>', false)
            ->assertSee('DEP-TABLE-01')
            ->assertSee('Jordan Dean')
            ->assertSee('Faculty Member')
            ->assertSee('College of Science')
            ->assertSee('jordan.dean@gmail.com')
            ->assertSee('+63 917 123 4567')
            ->assertDontSee('>Download Excel</a>', false)
            ->assertSee('Download Department User Import Template')
            ->assertSeeInOrder([
                'data-open-account-modal',
                'Create Account',
                'View Deactivated Accounts',
                'aria-label="Import Legacy Accounts"',
            ], false)
            ->assertDontSee('<th>Course</th>', false)
            ->assertDontSee('<th>Year Level</th>', false)
            ->assertDontSee('<th>Date Created</th>', false);
    }

    public function test_staff_and_department_downloads_export_their_matching_table_data(): void
    {
        $this->authenticateAdmin();
        $staffRole = Role::where('slug', 'staff')->firstOrFail();
        $departmentRole = Role::where('slug', 'department_user')->firstOrFail();
        User::factory()->create([
            'name' => 'Casey Miso Staff',
            'first_name' => 'Casey',
            'middle_name' => 'M.',
            'last_name' => 'Staff',
            'account_id' => 'STF-EXPORT-01',
            'employee_id' => 'STF-EXPORT-01',
            'role' => 'staff',
            'role_id' => $staffRole->id,
            'email' => 'casey.staff@gmail.com',
            'contact_number' => '+63 917 123 4567',
            'status' => 'active',
            'account_status' => 'active',
        ]);
        User::factory()->create([
            'name' => 'Avery Department User',
            'account_id' => 'DEP-EXPORT-01',
            'employee_id' => 'DEP-EXPORT-01',
            'role' => 'department_user',
            'role_id' => $departmentRole->id,
            'department' => 'College of Engineering',
            'email' => 'avery.department@gmail.com',
            'contact_number' => '+63 918 555 0101',
            'status' => 'active',
            'account_status' => 'active',
        ]);
        User::factory()->create([
            'name' => 'Unrelated Department User',
            'account_id' => 'DEP-EXPORT-02',
            'employee_id' => 'DEP-EXPORT-02',
            'role' => 'department_user',
            'role_id' => $departmentRole->id,
            'department' => 'College of Arts',
            'email' => 'unrelated.department@gmail.com',
            'status' => 'active',
            'account_status' => 'active',
        ]);

        $staffResponse = $this->get(route('admin.users.export', ['target' => 'staff']))
            ->assertDownload('miso-staff-import-sheet.xlsx');
        $staffRows = $this->readWorkbookRows($staffResponse->streamedContent());

        $this->assertSame([
            'Staff ID', 'First Name', 'Middle Initial', 'Last Name', 'Gmail Address', 'Contact Number',
        ], $staffRows[0]);
        $this->assertSame('STF-EXPORT-01', $staffRows[1][0]);
        $this->assertSame('Casey', $staffRows[1][1]);
        $this->assertSame('M.', $staffRows[1][2]);
        $this->assertSame('Staff', $staffRows[1][3]);
        $this->assertSame('casey.staff@gmail.com', $staffRows[1][4]);
        $this->assertSame('+63 917 123 4567', $staffRows[1][5]);

        $departmentResponse = $this->get(route('admin.users.export', [
            'target' => 'department',
            'search' => 'Avery',
        ]))->assertDownload('department-user-accounts.xlsx');
        $departmentRows = $this->readWorkbookRows($departmentResponse->streamedContent());

        $this->assertSame([
            'Dep ID', 'Full Name', 'Department', 'Gmail Address', 'Contact Number', 'Account Status',
        ], $departmentRows[0]);
        $this->assertSame('DEP-EXPORT-01', $departmentRows[1][0]);
        $this->assertSame('College of Engineering', $departmentRows[1][2]);
        $this->assertSame('avery.department@gmail.com', $departmentRows[1][3]);
        $this->assertCount(2, $departmentRows);
    }

    private function readWorkbookRows(string $contents): array
    {
        $path = tempnam(sys_get_temp_dir(), 'account-export-test-');
        file_put_contents($path, $contents);

        try {
            $spreadsheet = IOFactory::load($path);

            try {
                return $spreadsheet->getActiveSheet()->toArray();
            } finally {
                $spreadsheet->disconnectWorksheets();
            }
        } finally {
            unlink($path);
        }
    }

    public function test_staff_role_and_accessible_icon_actions_are_shown_in_the_staff_table(): void
    {
        $admin = $this->authenticateAdmin();
        $role = Role::where('slug', 'staff')->firstOrFail();
        User::factory()->create([
            'name' => 'Casey Miso Staff',
            'account_id' => 'STF-TABLE-01',
            'employee_id' => 'STF-TABLE-01',
            'username' => 'staff-table-01',
            'email' => 'casey.staff@gmail.com',
            'role' => 'staff',
            'role_id' => $role->id,
            'position' => 'staff',
            'status' => 'active',
            'account_status' => 'active',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.users.staff'))
            ->assertOk()
            ->assertSee('<th>Role</th>', false)
            ->assertSee('<span class="identity-badge">Staff</span>', false)
            ->assertDontSee('<small class="table-secondary-line">staff</small>', false)
            ->assertSee('aria-label="Edit Casey Miso Staff"', false)
            ->assertSee('aria-label="Deactivate Casey Miso Staff"', false)
            ->assertSee('class="table-action table-action-icon table-action-danger"', false)
            ->assertSeeInOrder([
                '<div class="account-action-buttons">',
                'aria-label="Edit Casey Miso Staff"',
                'aria-label="Deactivate Casey Miso Staff"',
                '</div>',
            ], false)
            ->assertDontSee('>Deactivate</button>', false);
    }

    public function test_staff_and_department_accounts_require_a_reason_to_deactivate_and_can_be_restored(): void
    {
        $this->authenticateAdmin();
        $role = Role::where('slug', 'staff')->firstOrFail();
        $staff = User::factory()->create([
            'name' => 'Jamie Staff',
            'account_id' => 'STF-STATUS-01',
            'employee_id' => 'STF-STATUS-01',
            'username' => 'staff-status-01',
            'role' => 'staff',
            'role_id' => $role->id,
            'status' => 'active',
            'account_status' => 'active',
        ]);
        $statusUrl = route('admin.users.status', $staff);

        $this->from(route('admin.users.staff'))
            ->patch($statusUrl)
            ->assertRedirect(route('admin.users.staff'))
            ->assertSessionHasErrors('deactivation_reason');

        $this->assertSame('active', $staff->fresh()->account_status);

        $reason = 'No longer affiliated with the department or organization';
        $this->from(route('admin.users.staff'))
            ->patch($statusUrl, ['deactivation_reason' => $reason])
            ->assertRedirect(route('admin.users.staff'))
            ->assertSessionHas('status', 'Account deactivated.');

        $staff->refresh();
        $this->assertSame('deactivated', $staff->account_status);
        $this->assertSame('inactive', $staff->status);
        $this->assertSame($reason, $staff->deactivation_reason);
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'Account Deactivated',
            'related_id' => $staff->id,
            'description' => "Deactivated {$staff->account_id}. Reason: {$reason}",
        ]);

        $this->from(route('admin.users.staff', ['status' => 'deactivated']))
            ->patch($statusUrl)
            ->assertRedirect(route('admin.users.staff', ['status' => 'deactivated']))
            ->assertSessionHas('status', 'Account restored.');

        $staff->refresh();
        $this->assertSame('active', $staff->account_status);
        $this->assertSame('active', $staff->status);
        $this->assertNull($staff->deactivation_reason);
        $this->get(route('admin.users.staff'))
            ->assertOk()
            ->assertSee($staff->name);

        $this->assertSame(1, ActivityLog::where('related_id', $staff->id)->where('action', 'Account Restored')->count());
    }

    public function test_deactivation_reason_other_requires_details_and_json_restore_succeeds(): void
    {
        $this->authenticateAdmin();
        $role = Role::where('slug', 'staff')->firstOrFail();
        $staff = User::factory()->create([
            'account_id' => 'STF-OTHER-01',
            'employee_id' => 'STF-OTHER-01',
            'role' => 'staff',
            'role_id' => $role->id,
            'status' => 'active',
            'account_status' => 'active',
        ]);
        $statusUrl = route('admin.users.status', $staff);

        $this->patch($statusUrl, ['deactivation_reason' => 'Other'])
            ->assertSessionHasErrors('other_reason');

        $this->patch($statusUrl, [
            'deactivation_reason' => 'Other',
            'other_reason' => 'Temporary access review',
        ])->assertRedirect();

        $this->assertSame('Other: Temporary access review', $staff->fresh()->deactivation_reason);

        $this->patchJson($statusUrl)
            ->assertOk()
            ->assertJsonPath('message', 'Account restored.');

        $this->assertSame('active', $staff->fresh()->account_status);
        $this->assertNull($staff->fresh()->deactivation_reason);
    }

    public function test_account_details_cannot_bypass_the_deactivation_confirmation_workflow(): void
    {
        $this->authenticateAdmin();
        $role = Role::where('slug', 'staff')->firstOrFail();
        $staff = User::factory()->create([
            'account_id' => 'STF-DIRECT-01',
            'employee_id' => 'STF-DIRECT-01',
            'username' => 'staff-direct-01',
            'role' => 'staff',
            'role_id' => $role->id,
            'status' => 'active',
            'account_status' => 'active',
        ]);

        $this->from(route('admin.users.show', $staff))
            ->put(route('admin.users.update', $staff), [
                'first_name' => 'Jordan',
                'last_name' => 'Staff',
                'email' => $staff->email,
                'account_status' => 'deactivated',
                'role' => 'staff',
            ])
            ->assertRedirect(route('admin.users.show', $staff))
            ->assertSessionHasErrors('account_status');

        $this->assertSame('active', $staff->fresh()->account_status);
    }

    public function test_deactivated_accounts_are_hidden_from_tables_and_remain_available_in_the_restore_modal(): void
    {
        $admin = $this->authenticateAdmin();
        $staffRole = Role::where('slug', 'staff')->firstOrFail();
        $departmentRole = Role::where('slug', 'department_user')->firstOrFail();

        User::factory()->create([
            'name' => 'Active MISO Staff',
            'account_id' => 'STF-ACTIVE-01',
            'employee_id' => 'STF-ACTIVE-01',
            'username' => 'staff-active-01',
            'role' => 'staff',
            'role_id' => $staffRole->id,
            'status' => 'active',
            'account_status' => 'active',
        ]);
        User::factory()->create([
            'name' => 'Deactivated MISO Staff',
            'account_id' => 'STF-DEACT-01',
            'employee_id' => 'STF-DEACT-01',
            'username' => 'staff-deact-01',
            'role' => 'staff',
            'role_id' => $staffRole->id,
            'status' => 'inactive',
            'account_status' => 'deactivated',
            'deactivation_reason' => 'No longer assigned to the team.',
        ]);
        User::factory()->create([
            'name' => 'Deactivated Department User',
            'account_id' => 'DPT-DEACT-01',
            'employee_id' => 'DPT-DEACT-01',
            'username' => 'dept-deact-01',
            'role' => 'department_user',
            'role_id' => $departmentRole->id,
            'user_type' => 'Dean',
            'status' => 'inactive',
            'account_status' => 'deactivated',
            'deactivation_reason' => 'Account access is no longer needed.',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.users.staff'))
            ->assertOk()
            ->assertSee('View Deactivated Accounts')
            ->assertDontSee('View Active Accounts')
            ->assertDontSee('<option value="deactivated"', false)
            ->assertDontSee('Deactivated MISO Staff')
            ->assertSee('data-status-action="deactivate"', false)
            ->assertSee('data-status-modal', false)
            ->assertSee('name="deactivation_reason"', false)
            ->assertSee('Other (please specify)');

        $this->get(route('admin.users.staff', ['status' => 'deactivated']))
            ->assertOk()
            ->assertDontSee('View Active Accounts')
            ->assertDontSee('Deactivated MISO Staff')
            ->assertDontSee('data-status-action="restore"', false);

        $this->get(route('admin.users.departments', ['status' => 'deactivated']))
            ->assertOk()
            ->assertDontSee('Deactivated Department User')
            ->assertDontSee('data-status-action="restore"', false);

        $this->getJson(route('admin.users.deactivated', ['target' => 'staff']))
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('accounts.0.name', 'Deactivated MISO Staff')
            ->assertJsonPath('accounts.0.account_id', 'STF-DEACT-01')
            ->assertJsonPath('accounts.0.reason', 'No longer assigned to the team.')
            ->assertJsonStructure(['accounts' => [['restore_url']]]);

        $this->getJson(route('admin.users.deactivated', ['target' => 'department']))
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('accounts.0.name', 'Deactivated Department User')
            ->assertJsonPath('accounts.0.reason', 'Account access is no longer needed.');

        $this->getJson(route('admin.users.deactivated', ['target' => 'staff', 'search' => 'STF-DEACT-01']))
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('accounts.0.account_id', 'STF-DEACT-01');

        $this->getJson(route('admin.users.deactivated', ['target' => 'staff', 'search' => 'not-a-staff-account']))
            ->assertOk()
            ->assertJsonPath('total', 0)
            ->assertJsonPath('accounts', []);
    }

    private function authenticateAdmin(): User
    {
        $this->seed();
        $admin = User::where('is_initial_admin', true)->firstOrFail();
        $admin->forceFill(['must_change_password' => false])->save();
        $this->actingAs($admin);

        return $admin;
    }
}
