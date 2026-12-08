<?php

namespace Tests\Feature;

use App\Models\ImportBatch;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class RosterImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_roster_template_can_be_downloaded_from_the_staff_page(): void
    {
        $this->authenticateAdmin();
        $staffRole = Role::where('slug', 'staff')->firstOrFail();
        User::factory()->create([
            'account_id' => 'STF2026-91',
            'employee_id' => 'STF2026-91',
            'username' => 'STF2026-91',
            'role' => 'staff',
            'role_id' => $staffRole->id,
            'name' => 'Taylor N. Existing',
            'first_name' => 'Taylor',
            'middle_name' => 'N.',
            'last_name' => 'Existing',
            'email' => 'taylor.existing@gmail.com',
            'contact_number' => '+63 917 111 2233',
            'account_status' => 'active',
            'status' => 'active',
        ]);
        User::factory()->create([
            'account_id' => 'STF2026-92',
            'employee_id' => 'STF2026-92',
            'username' => 'STF2026-92',
            'role' => 'staff',
            'role_id' => $staffRole->id,
            'account_status' => 'deactivated',
            'status' => 'inactive',
        ]);

        $response = $this->get(route('admin.imports.template', ['target' => 'staff']));
        $response->assertDownload('eventora-staff-roster-template.xlsx');

        $path = tempnam(sys_get_temp_dir(), 'staff-template-test-');
        file_put_contents($path, $response->streamedContent());
        $spreadsheet = IOFactory::load($path);
        $worksheet = $spreadsheet->getActiveSheet();
        $headers = $worksheet->rangeToArray('A1:F1')[0];
        $highestRow = $worksheet->getHighestRow();
        $spreadsheet->disconnectWorksheets();
        unlink($path);

        $this->assertSame([
            'Staff ID', 'First Name', 'Middle Initial', 'Last Name', 'Gmail Address', 'Contact Number',
        ], $headers);
        $this->assertSame(1, $highestRow);
    }

    public function test_department_roster_template_is_available(): void
    {
        $this->authenticateAdmin();
        $departmentRole = Role::where('slug', 'department_user')->firstOrFail();
        User::factory()->create([
            'account_id' => 'DEP-TEMPLATE-01',
            'employee_id' => 'DEP-TEMPLATE-01',
            'role' => 'department_user',
            'role_id' => $departmentRole->id,
            'name' => 'Avery N. Dean',
            'first_name' => 'Avery',
            'middle_name' => 'N.',
            'last_name' => 'Dean',
            'user_type' => 'Dean',
            'department' => 'College of Science',
            'email' => 'avery.dean@gmail.com',
            'contact_number' => '09171234567',
            'account_status' => 'active',
            'status' => 'active',
        ]);
        User::factory()->create([
            'account_id' => 'DEP-TEMPLATE-02',
            'employee_id' => 'DEP-TEMPLATE-02',
            'role' => 'department_user',
            'role_id' => $departmentRole->id,
            'name' => 'Taylor Faculty',
            'first_name' => 'Taylor',
            'last_name' => 'Faculty',
            'user_type' => 'Faculty Member',
            'department' => 'College of Arts',
            'email' => 'taylor.faculty@gmail.com',
            'account_status' => 'active',
            'status' => 'active',
        ]);
        User::factory()->create([
            'account_id' => 'DEP-TEMPLATE-03',
            'employee_id' => 'DEP-TEMPLATE-03',
            'role' => 'department_user',
            'role_id' => $departmentRole->id,
            'name' => 'Jordan Personnel',
            'first_name' => 'Jordan',
            'last_name' => 'Personnel',
            'user_type' => 'Other Personnel',
            'position' => 'Registrar',
            'department' => 'Registrar Office',
            'email' => 'jordan.personnel@gmail.com',
            'account_status' => 'active',
            'status' => 'active',
        ]);
        User::factory()->create([
            'account_id' => 'DEP-TEMPLATE-04',
            'employee_id' => 'DEP-TEMPLATE-04',
            'role' => 'department_user',
            'role_id' => $departmentRole->id,
            'name' => 'Inactive Dean',
            'user_type' => 'Dean',
            'account_status' => 'deactivated',
            'status' => 'inactive',
        ]);

        $response = $this->get(route('admin.imports.template', ['target' => 'department']));
        $response->assertDownload('eventora-department-roster-template.xlsx');

        $path = tempnam(sys_get_temp_dir(), 'department-template-test-');
        file_put_contents($path, $response->streamedContent());
        $spreadsheet = IOFactory::load($path);
        $deanSheet = $spreadsheet->getSheetByName('Dean');
        $facultySheet = $spreadsheet->getSheetByName('Faculty Member');
        $headers = $deanSheet->rangeToArray('A1:G1')[0];
        $sheetNames = $spreadsheet->getSheetNames();
        $deanHighestRow = $deanSheet->getHighestRow();
        $facultyHighestRow = $facultySheet->getHighestRow();
        $otherPersonnelSheet = $spreadsheet->getSheetByName('Other Personnel');
        $spreadsheet->disconnectWorksheets();
        unlink($path);

        $this->assertSame([
            'Dep ID', 'First Name', 'Middle Initial', 'Last Name', 'Department', 'Gmail Address', 'Contact Number',
        ], $headers);
        $this->assertNull($otherPersonnelSheet);
        $this->assertSame(['Dean', 'Faculty Member'], $sheetNames);
        $this->assertSame(1, $deanHighestRow);
        $this->assertSame(1, $facultyHighestRow);
    }

    public function test_department_template_excludes_legacy_other_personnel_accounts(): void
    {
        $this->authenticateAdmin();
        $departmentRole = Role::where('slug', 'department_user')->firstOrFail();
        $existing = User::factory()->create([
            'account_id' => 'DEP-TEMPLATE-05',
            'employee_id' => 'DEP-TEMPLATE-05',
            'role' => 'department_user',
            'role_id' => $departmentRole->id,
            'name' => 'Casey Personnel',
            'first_name' => 'Casey',
            'last_name' => 'Personnel',
            'user_type' => 'Other Personnel',
            'position' => 'Records Officer',
            'department' => 'Registrar Office',
            'email' => 'casey.personnel@gmail.com',
            'account_status' => 'inactive',
            'status' => 'inactive',
        ]);
        $template = $this->get(route('admin.imports.template', ['target' => 'department']));
        $template->assertDownload('eventora-department-roster-template.xlsx');
        $path = tempnam(sys_get_temp_dir(), 'department-template-test-');
        file_put_contents($path, $template->streamedContent());
        $spreadsheet = IOFactory::load($path);
        $sheetNames = $spreadsheet->getSheetNames();
        $records = array_merge(
            $spreadsheet->getSheetByName('Dean')->toArray(),
            $spreadsheet->getSheetByName('Faculty Member')->toArray(),
        );
        $spreadsheet->disconnectWorksheets();
        unlink($path);

        $this->assertSame(['Dean', 'Faculty Member'], $sheetNames);
        $this->assertStringNotContainsString('DEP-TEMPLATE-05', json_encode($records));
        $this->assertSame('inactive', $existing->fresh()->account_status);
        $this->assertSame('Records Officer', $existing->fresh()->position);
    }

    public function test_staff_import_replaces_existing_records_with_matching_staff_ids(): void
    {
        $this->authenticateAdmin();
        $staffRole = Role::where('slug', 'staff')->firstOrFail();
        $existing = User::factory()->create([
            'account_id' => 'STF2026-03',
            'employee_id' => 'STF2026-03',
            'username' => 'STF2026-03',
            'role' => 'staff',
            'role_id' => $staffRole->id,
            'first_name' => 'Alex',
            'last_name' => 'Old',
            'name' => 'Alex Old',
            'email' => 'alex.staff@gmail.com',
            'account_status' => 'active',
            'status' => 'active',
        ]);

        $this->get(route('admin.users.staff'))
            ->assertOk()
            ->assertSee('<option value="add" selected>Add new records</option>', false)
            ->assertSee('<option value="replace">Replace existing records</option>', false);

        $this->post(route('admin.imports.preview', ['target' => 'staff']), [
            'file' => $this->workbookUploadWithHeaders(
                ['Staff ID', 'First Name', 'Middle Initial', 'Last Name', 'Gmail Address', 'Contact Number'],
                [['STF2026-03', 'Alex', '', 'Updated', 'alex.staff@gmail.com', '']],
            ),
            'mode' => 'replace',
        ], ['Accept' => 'application/json'])->assertOk();

        $this->postJson(route('admin.imports.validate', ['target' => 'staff']))
            ->assertOk()
            ->assertJsonPath('summary.valid', 1)
            ->assertJsonPath('summary.skipped', 0);

        $this->postJson(route('admin.imports.confirm', ['target' => 'staff']), [
            'replace_confirmed' => true,
        ])
            ->assertOk()
            ->assertJsonPath('summary.updated', 1)
            ->assertJsonPath('summary.created', 0);

        $this->assertSame('Alex Updated', $existing->fresh()->name);
    }

    public function test_staff_roster_can_be_scanned_validated_and_imported_without_leaving_the_page(): void
    {
        $admin = $this->authenticateAdmin();
        $rows = [
            ['STF2026-01', 'staff100', 'Alex', 'One', 'alex.one@example.edu', 'staff', 'MISO'],
            ['STF2026-01', 'staff-duplicate', 'Alex', 'Duplicate', 'alex.duplicate@example.edu', 'staff', 'MISO'],
            ['STF2026-02', 'staff102', 'Taylor', 'Invalid', 'not-an-email', 'staff', 'MISO'],
            ['STF2026-03', 'staff103', 'Jordan', 'Wrong Role', 'jordan@example.edu', 'admin', 'MISO'],
        ];
        $this->post(route('admin.imports.preview', ['target' => 'staff']), [
            'file' => $this->workbookUpload($rows),
            'mode' => 'add',
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('sheets.0.headers.0', 'employee_id')
            ->assertJsonPath('sheets.0.total_rows', 4);

        $this->postJson(route('admin.imports.validate', ['target' => 'staff']))
            ->assertOk()
            ->assertJsonPath('summary.total', 4)
            ->assertJsonPath('summary.valid', 1)
            ->assertJsonPath('summary.duplicate', 0)
            ->assertJsonPath('summary.invalid', 3)
            ->assertJsonPath('rows.1.status', 'invalid')
            ->assertJsonPath('rows.1.errors.0', 'Staff ID is repeated in this workbook.');

        $this->postJson(route('admin.imports.confirm', ['target' => 'staff']))
            ->assertOk()
            ->assertJsonPath('summary.created', 1)
            ->assertJsonPath('summary.duplicate', 0)
            ->assertJsonPath('summary.invalid', 3);

        $user = User::where('employee_id', 'STF2026-03')->firstOrFail();
        $this->assertSame('STF2026-03', $user->username);
        $this->assertSame('jordan@example.edu', $user->email);
        $this->assertSame('staff', $user->role);
        $this->assertSame('active', $user->account_status);
        $this->assertTrue($user->registration_eligible);
        $this->assertTrue($user->must_change_password);
        $this->assertFalse(Hash::needsRehash($user->password));
        $this->assertSame('staff', User::where('employee_id', 'STF2026-03')->firstOrFail()->role);
        $this->assertDatabaseHas('import_batches', [
            'uploaded_by' => $admin->id,
            'target_role' => 'staff',
            'created_count' => 1,
            'invalid_count' => 3,
            'skipped_count' => 0,
        ]);
        $this->assertSame(1, ImportBatch::where('target_role', 'staff')->count());
    }

    public function test_staff_import_rejects_repeated_emails_but_allows_repeated_profile_details(): void
    {
        $this->authenticateAdmin();
        $headers = ['Staff ID', 'First Name', 'Middle Initial', 'Last Name', 'Gmail Address', 'Contact Number'];

        $this->post(route('admin.imports.preview', ['target' => 'staff']), [
            'file' => $this->workbookUploadWithHeaders($headers, [
                ['stf2026-21', 'Alex', 'N.', 'One', 'alex.shared@gmail.com', ''],
                ['STF2026-22', 'Alex', 'N.', 'One', 'alex.shared@gmail.com', ''],
                ['STF2026-23', 'Alex', 'N.', 'One', 'alex.unique@gmail.com', ''],
            ]),
            'mode' => 'add',
        ], ['Accept' => 'application/json'])->assertOk();

        $this->postJson(route('admin.imports.validate', ['target' => 'staff']))
            ->assertOk()
            ->assertJsonPath('summary.valid', 1)
            ->assertJsonPath('summary.invalid', 2)
            ->assertJsonPath('summary.skipped', 0);

        $this->postJson(route('admin.imports.confirm', ['target' => 'staff']))
            ->assertOk()
            ->assertJsonPath('summary.created', 1)
            ->assertJsonPath('summary.skipped', 0)
            ->assertJsonPath('summary.invalid', 2);

        $this->assertDatabaseHas('users', [
            'employee_id' => 'STF2026-23',
            'username' => 'STF2026-23',
        ]);
        $this->assertDatabaseMissing('users', ['email' => 'alex.shared@gmail.com']);
        $this->assertDatabaseHas('users', ['email' => 'alex.unique@gmail.com']);
    }

    public function test_staff_table_export_columns_import_without_manual_role_status_or_date_fields(): void
    {
        $this->authenticateAdmin();
        $headers = ['Staff ID', 'Full Name', 'Role', 'Gmail Address', 'Contact Number', 'Account Status', 'Date Created'];

        $this->post(route('admin.imports.preview', ['target' => 'staff']), [
            'file' => $this->workbookUploadWithHeaders($headers, [
                ['STF2026-05', 'Alex Marie One', 'admin', 'alex.one@gmail.com', '+63 917 123 4567', 'inactive', 'Jan 1, 2000'],
            ]),
            'mode' => 'add',
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('sheets.0.fields.0', 'account_id')
            ->assertJsonPath('sheets.0.fields.1', 'full_name')
            ->assertJsonPath('sheets.0.fields.3', 'email')
            ->assertJsonPath('sheets.0.fields.4', 'contact_number');

        $this->postJson(route('admin.imports.validate', ['target' => 'staff']))
            ->assertOk()
            ->assertJsonPath('summary.valid', 1)
            ->assertJsonPath('summary.skipped', 0);

        $this->postJson(route('admin.imports.confirm', ['target' => 'staff']))
            ->assertOk()
            ->assertJsonPath('summary.created', 1);

        $user = User::where('employee_id', 'STF2026-05')->firstOrFail();
        $this->assertSame('Alex M. One', $user->name);
        $this->assertSame('Alex', $user->first_name);
        $this->assertSame('M.', $user->middle_name);
        $this->assertSame('One', $user->last_name);
        $this->assertSame('STF2026-05', $user->username);
        $this->assertSame('staff', $user->role);
        $this->assertSame('active', $user->account_status);
        $this->assertSame('+63 917 123 4567', $user->contact_number);
        $this->assertNotNull($user->created_at);
        $this->assertNotSame('2000-01-01', $user->created_at->format('Y-m-d'));
    }

    public function test_staff_import_accepts_template_fields_and_rejects_an_invalid_middle_initial(): void
    {
        $this->authenticateAdmin();
        $headers = ['Staff ID', 'First Name', 'Middle Initial', 'Last Name', 'Gmail Address', 'Contact Number'];

        $this->post(route('admin.imports.preview', ['target' => 'staff']), [
            'file' => $this->workbookUploadWithHeaders($headers, [
                ['STF2026-11', 'Taylor', 'n', 'One', 'taylor.one@gmail.com', '+63 917 123 4567'],
                ['STF2026-12', 'Jordan', '', 'Two', 'jordan.two@gmail.com', '+63 918 123 4567'],
                ['STF2026-13', 'Casey', 'AB.', 'Three', 'casey.three@gmail.com', '+63 919 123 4567'],
            ]),
            'mode' => 'add',
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('sheets.0.fields.0', 'account_id')
            ->assertJsonPath('sheets.0.fields.1', 'first_name')
            ->assertJsonPath('sheets.0.fields.2', 'middle_name')
            ->assertJsonPath('sheets.0.fields.3', 'last_name');

        $this->postJson(route('admin.imports.validate', ['target' => 'staff']))
            ->assertOk()
            ->assertJsonPath('summary.valid', 2)
            ->assertJsonPath('summary.invalid', 1)
            ->assertJsonPath('rows.2.errors.0', 'Middle Initial must be one letter, with or without a period (for example, N.).');

        $this->postJson(route('admin.imports.confirm', ['target' => 'staff']))
            ->assertOk()
            ->assertJsonPath('summary.created', 2)
            ->assertJsonPath('summary.invalid', 1);

        $staffWithInitial = User::where('employee_id', 'STF2026-11')->firstOrFail();
        $staffWithoutInitial = User::where('employee_id', 'STF2026-12')->firstOrFail();
        $this->assertSame('Taylor N. One', $staffWithInitial->name);
        $this->assertSame('N.', $staffWithInitial->middle_name);
        $this->assertSame('Jordan Two', $staffWithoutInitial->name);
        $this->assertNull($staffWithoutInitial->middle_name);
        $this->assertDatabaseMissing('users', ['employee_id' => 'STF2026-13']);
    }

    public function test_staff_import_rejects_ids_outside_the_system_format(): void
    {
        $this->authenticateAdmin();

        $this->post(route('admin.imports.preview', ['target' => 'staff']), [
            'file' => $this->workbookUploadWithHeaders(
                ['Staff ID', 'Full Name', 'Gmail Address', 'Contact Number'],
                [
                    ['STF2026-0333333333333333333', 'Alex One', 'alex.one@gmail.com', '+63 917 123 4567'],
                    ['MISO-EMP-741', 'Jamie Two', 'jamie.two@gmail.com', '+63 918 123 4567'],
                ],
            ),
            'mode' => 'add',
        ], ['Accept' => 'application/json'])->assertOk();

        $this->postJson(route('admin.imports.validate', ['target' => 'staff']))
            ->assertOk()
            ->assertJsonPath('summary.invalid', 2)
            ->assertJsonPath('rows.0.errors.0', 'Staff ID must use the STFYYYY-## format with exactly two digits after the hyphen (for example, STF2026-05).')
            ->assertJsonPath('rows.1.errors.0', 'Staff ID must use the STFYYYY-## format with exactly two digits after the hyphen (for example, STF2026-05).');
    }

    public function test_staff_update_accepts_an_edited_id_and_preserves_existing_deactivation(): void
    {
        $this->authenticateAdmin();
        $user = User::factory()->create([
            'name' => 'Alex One',
            'first_name' => 'Alex',
            'last_name' => 'One',
            'account_id' => 'STF2026-01',
            'employee_id' => 'STF2026-01',
            'username' => 'STF2026-01',
            'email' => 'alex.one@gmail.com',
            'role' => 'staff',
            'account_status' => 'inactive',
            'status' => 'inactive',
        ]);

        $this->post(route('admin.imports.preview', ['target' => 'staff']), [
            'file' => $this->workbookUploadWithHeaders(
                ['Staff ID', 'Full Name', 'Gmail Address', 'Contact Number', 'Account Status', 'Date Created'],
                [['STF2026-05', 'Alex One', 'alex.one@gmail.com', '+63 917 123 4567', 'active', 'Jan 1, 2000']],
            ),
            'mode' => 'replace',
        ], ['Accept' => 'application/json'])->assertOk();

        $this->postJson(route('admin.imports.validate', ['target' => 'staff']))
            ->assertOk()
            ->assertJsonPath('summary.valid', 0)
            ->assertJsonPath('summary.invalid', 1)
            ->assertJsonPath('summary.skipped', 0);

        $user->refresh();
        $this->assertSame('STF2026-01', $user->account_id);
        $this->assertSame('STF2026-01', $user->employee_id);
        $this->assertSame('STF2026-01', $user->username);
        $this->assertSame('inactive', $user->account_status);
        $this->assertSame('inactive', $user->status);
    }

    public function test_import_rejects_deactivated_ids_but_allows_reused_emails(): void
    {
        $this->authenticateAdmin();
        $staffRole = Role::where('slug', 'staff')->firstOrFail();

        foreach ([
            ['STF2026-02', 'jessica@gmail.com'],
            ['STF2026-04', 'pngovue@gmail.com'],
        ] as [$staffId, $email]) {
            User::factory()->create([
                'account_id' => $staffId,
                'employee_id' => $staffId,
                'username' => $staffId,
                'role' => 'staff',
                'role_id' => $staffRole->id,
                'email' => $email,
                'account_status' => 'deactivated',
                'status' => 'inactive',
            ]);
        }

        $this->post(route('admin.imports.preview', ['target' => 'staff']), [
            'file' => $this->workbookUploadWithHeaders(
                ['Staff ID', 'First Name', 'Middle Initial', 'Last Name', 'Gmail Address', 'Contact Number'],
                [
                    ['STF2026-02', 'dasds', 'D.', 'dasdas', 'jessica@gmail.com', '09993274499'],
                    ['STF2026-03', 'Warren', 'M', 'Soniega', 'pngovue@gmail.com', '09747261774'],
                ],
            ),
            'mode' => 'add',
        ], ['Accept' => 'application/json'])->assertOk();

        $this->postJson(route('admin.imports.validate', ['target' => 'staff']))
            ->assertOk()
            ->assertJsonPath('summary.valid', 0)
            ->assertJsonPath('summary.invalid', 2)
            ->assertJsonPath('summary.skipped', 0)
            ->assertJsonPath('rows.0.status', 'invalid')
            ->assertJsonPath('rows.0.errors.0', 'Staff ID belongs to a deactivated account. Restore the account before importing this ID.')
            ->assertJsonPath('rows.1.status', 'invalid');

        $this->postJson(route('admin.imports.confirm', ['target' => 'staff']))
            ->assertUnprocessable();

        $this->assertDatabaseMissing('users', ['employee_id' => 'STF2026-03']);
    }

    public function test_department_roster_import_assigns_the_role_from_its_sheet(): void
    {
        $this->authenticateAdmin();
        $this->post(route('admin.imports.preview', ['target' => 'department']), [
            'file' => $this->workbookUpload([
                ['EMP-200', 'student200', 'Jamie', 'Student', 'jamie.student@example.edu', 'department_user', 'Engineering'],
            ], 'Dean'),
            'mode' => 'add',
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('sheets.0.suggested_type', 'Dean');

        $this->postJson(route('admin.imports.validate', ['target' => 'department']))
            ->assertOk()
            ->assertJsonPath('summary.valid', 1);

        $this->postJson(route('admin.imports.confirm', ['target' => 'department']))
            ->assertOk()
            ->assertJsonPath('summary.created', 1);

        $user = User::where('employee_id', 'EMP-200')->firstOrFail();
        $this->assertSame('department_user', $user->role);
        $this->assertSame('Dean', $user->user_type);
        $this->assertTrue($user->registration_eligible);
    }

    public function test_department_import_preview_uses_detected_headers_without_skip_dropdowns(): void
    {
        $this->authenticateAdmin();

        $this->post(route('admin.imports.preview', ['target' => 'department']), [
            'file' => $this->workbookUpload([
                ['EMP-201', 'department201', 'Jamie', 'Dean', 'jamie.dean@example.edu', 'department_user', 'Engineering'],
            ], 'Student'),
            'mode' => 'add',
        ])->assertOk()
            ->assertDontSee('Department User Role')
            ->assertDontSee('Other Personnel Role')
            ->assertDontSee('name="type[', false)
            ->assertDontSee('name="personnel_role[', false)
            ->assertDontSee('Default Department')
            ->assertDontSee('name="mapping[', false)
            ->assertDontSee('>Skip</option>', false);
    }

    public function test_department_import_maps_legacy_full_name_columns_on_supported_sheets(): void
    {
        $this->authenticateAdmin();
        $headers = ['Dep ID', 'Full Name', 'Department', 'Gmail Address', 'Contact Number', 'Account Status'];

        $this->post(route('admin.imports.preview', ['target' => 'department']), [
            'file' => $this->workbookUploadWithHeaders($headers, [
                ['DEP-201', 'Jamie Lee Dean', 'College of Engineering', 'jamie.dean@gmail.com', '09171234567', 'Active'],
            ], 'Faculty Member'),
            'mode' => 'add',
        ], ['Accept' => 'application/json'])
            ->assertOk();

        $this->postJson(route('admin.imports.validate', ['target' => 'department']))
            ->assertOk()
            ->assertJsonPath('summary.valid', 1);

        $this->postJson(route('admin.imports.confirm', ['target' => 'department']))
            ->assertOk()
            ->assertJsonPath('summary.created', 1);

        $user = User::where('employee_id', 'DEP-201')->firstOrFail();
        $this->assertSame('Jamie L. Dean', $user->name);
        $this->assertSame('L.', $user->middle_name);
        $this->assertSame('department_user', $user->role);
        $this->assertSame('College of Engineering', $user->department);
        $this->assertSame('09171234567', $user->contact_number);
        $this->assertSame('Faculty Member', $user->user_type);
        $this->assertNull($user->position);
    }

    public function test_department_import_normalizes_one_letter_middle_initial_and_rejects_long_values(): void
    {
        $this->authenticateAdmin();
        $headers = ['Dep ID', 'First Name', 'Middle Initial', 'Last Name', 'Department', 'Gmail Address', 'Contact Number'];

        $this->post(route('admin.imports.preview', ['target' => 'department']), [
            'file' => $this->workbookUploadWithHeaders($headers, [
                ['DEP2026-31', 'Taylor', 'n', 'Dean', 'College of Education (CEd)', 'taylor.dean@gmail.com', '09171234567'],
                ['DEP2026-32', 'Jordan', 'AB.', 'Faculty', 'College of Education (CEd)', 'jordan.faculty@gmail.com', '09181234567'],
            ], 'Dean'),
            'mode' => 'add',
        ], ['Accept' => 'application/json'])->assertOk();

        $this->postJson(route('admin.imports.validate', ['target' => 'department']))
            ->assertOk()
            ->assertJsonPath('summary.valid', 1)
            ->assertJsonPath('summary.invalid', 1)
            ->assertJsonPath('rows.1.errors.0', 'Middle Initial must be one letter, with or without a period (for example, N.).');

        $this->postJson(route('admin.imports.confirm', ['target' => 'department']))
            ->assertOk()
            ->assertJsonPath('summary.created', 1)
            ->assertJsonPath('summary.invalid', 1);

        $user = User::where('employee_id', 'DEP2026-31')->firstOrFail();
        $this->assertSame('Taylor N. Dean', $user->name);
        $this->assertSame('N.', $user->middle_name);
        $this->assertDatabaseMissing('users', ['employee_id' => 'DEP2026-32']);
    }

    public function test_department_import_uppercases_ids_and_allows_duplicate_profile_details_but_not_ids(): void
    {
        $this->authenticateAdmin();
        $headers = ['Dep ID', 'First Name', 'Middle Initial', 'Last Name', 'Department', 'Gmail Address', 'Contact Number'];
        $sharedDetails = ['Alex', 'N.', 'Dean', 'College of Education (CEd)'];
        $contactNumber = '09993274499';

        $previewResponse = $this->post(route('admin.imports.preview', ['target' => 'department']), [
            'file' => $this->workbookUploadWithSheets($headers, [
                ['Dean', [
                    ['dep2026-41', ...$sharedDetails, 'alex.41@gmail.com', $contactNumber],
                    ['DEP2026-42', ...$sharedDetails, 'alex.42@gmail.com', $contactNumber],
                ]],
                ['Faculty Member', [
                    ['DEP2026-43', ...$sharedDetails, 'alex.43@gmail.com', $contactNumber],
                ]],
                ['Other Personnel', [
                    ['dep2026-43', ...$sharedDetails, 'alex.44@gmail.com', $contactNumber],
                ]],
            ]),
            'mode' => 'add',
        ], ['Accept' => 'application/json'])->assertOk();
        $previewResponse
            ->assertJsonPath('sheets.0.suggested_type', 'Dean')
            ->assertJsonPath('sheets.1.suggested_type', 'Faculty Member');
        $validationResponse = $this->postJson(route('admin.imports.validate', ['target' => 'department']));
        $validationResponse
            ->assertOk()
            ->assertJsonPath('summary.valid', 2)
            ->assertJsonPath('summary.duplicate', 2)
            ->assertJsonPath('summary.invalid', 0)
            ->assertJsonPath('rows.0.account_id', 'DEP2026-41')
            ->assertJsonPath('rows.2.account_id', 'DEP2026-43')
            ->assertJsonPath('rows.2.errors.0', 'Dep ID is repeated in this workbook.');

        $this->postJson(route('admin.imports.confirm', ['target' => 'department']))
            ->assertOk()
            ->assertJsonPath('summary.created', 2)
            ->assertJsonPath('summary.duplicate', 2);

        $this->assertSame(2, User::whereIn('email', ['alex.41@gmail.com', 'alex.42@gmail.com'])->count());
        $this->assertDatabaseHas('users', ['employee_id' => 'DEP2026-41', 'username' => 'DEP2026-41']);
        $this->assertDatabaseHas('users', ['employee_id' => 'DEP2026-42', 'username' => 'DEP2026-42']);
        $this->assertDatabaseMissing('users', ['employee_id' => 'DEP2026-43']);
    }

    public function test_department_import_marks_emails_used_by_another_account_or_repeated_in_the_workbook_invalid(): void
    {
        $this->authenticateAdmin();
        User::factory()->create([
            'account_id' => 'DEP2026-90',
            'email' => 'already.used@gmail.com',
        ]);
        $headers = ['Dep ID', 'First Name', 'Middle Initial', 'Last Name', 'Department', 'Gmail Address', 'Contact Number'];

        $this->post(route('admin.imports.preview', ['target' => 'department']), [
            'file' => $this->workbookUploadWithHeaders($headers, [
                ['DEP2026-61', 'Taylor', 'A.', 'Dean', 'College of Education (CEd)', 'already.used@gmail.com', '09993274499'],
                ['DEP2026-62', 'Jordan', 'B.', 'Dean', 'College of Education (CEd)', 'repeated@gmail.com', '09993274498'],
                ['DEP2026-63', 'Morgan', 'C.', 'Dean', 'College of Education (CEd)', 'repeated@gmail.com', '09993274497'],
            ], 'Dean'),
            'mode' => 'add',
        ], ['Accept' => 'application/json'])->assertOk();

        $this->postJson(route('admin.imports.validate', ['target' => 'department']))
            ->assertOk()
            ->assertJsonPath('summary.valid', 0)
            ->assertJsonPath('summary.invalid', 3)
            ->assertJsonPath('rows.0.errors.0', 'Email address is already assigned to another account.')
            ->assertJsonPath('rows.1.errors.0', 'Email address is repeated in this workbook.')
            ->assertJsonPath('rows.2.errors.0', 'Email address is repeated in this workbook.');

        $this->postJson(route('admin.imports.confirm', ['target' => 'department']))
            ->assertUnprocessable();

        $this->assertSame(1, User::where('email', 'already.used@gmail.com')->count());
        $this->assertDatabaseMissing('users', ['email' => 'repeated@gmail.com']);
    }

    public function test_department_import_rejects_staff_ids_and_other_personnel_sheets(): void
    {
        $this->authenticateAdmin();
        $staffRole = Role::where('slug', 'staff')->firstOrFail();
        User::factory()->create([
            'account_id' => 'STF2026-03',
            'employee_id' => 'STF2026-03',
            'username' => 'STF2026-03',
            'role' => 'staff',
            'role_id' => $staffRole->id,
            'email' => 'existing.staff@gmail.com',
            'account_status' => 'active',
            'status' => 'active',
        ]);
        $headers = ['Dep ID', 'First Name', 'Middle Initial', 'Last Name', 'Department', 'Gmail Address', 'Contact Number'];

        $this->post(route('admin.imports.preview', ['target' => 'department']), [
            'file' => $this->workbookUploadWithHeaders($headers, [
                ['STF2026-03', 'Alex', '', 'Staff', 'Engineering', 'alex.staff@gmail.com', '09171234567'],
            ], 'Dean'),
            'mode' => 'add',
        ], ['Accept' => 'application/json'])->assertOk();

        $this->postJson(route('admin.imports.validate', ['target' => 'department']))
            ->assertOk()
            ->assertJsonPath('summary.invalid', 1)
            ->assertJsonPath('rows.0.errors.0', 'Staff IDs cannot be imported as Department User IDs.');

        $this->post(route('admin.imports.preview', ['target' => 'department']), [
            'file' => $this->workbookUploadWithHeaders($headers, [
                ['DEP2026-02', 'Jordan', 'N.', 'Personnel', 'Registrar Office', 'jordan.personnel@gmail.com', '09171234567'],
            ], 'Other Personnel'),
            'mode' => 'add',
        ], ['Accept' => 'application/json'])->assertOk();

        $this->postJson(route('admin.imports.validate', ['target' => 'department']))
            ->assertOk()
            ->assertJsonPath('summary.invalid', 1)
            ->assertJsonPath('rows.0.errors.0', 'Unsupported worksheet. Use Dean or Faculty Member.');

        $this->postJson(route('admin.imports.confirm', ['target' => 'department']))
            ->assertUnprocessable();

        $this->assertDatabaseMissing('users', ['employee_id' => 'DEP2026-02']);
    }

    private function authenticateAdmin(): User
    {
        $this->seed();
        $admin = User::where('is_initial_admin', true)->firstOrFail();
        $admin->forceFill(['must_change_password' => false])->save();
        $this->actingAs($admin);

        return $admin;
    }

    private function workbookUpload(array $rows, string $sheetName = 'MISO Staff'): UploadedFile
    {
        return $this->workbookUploadWithHeaders(
            ['employee_id', 'username', 'first_name', 'last_name', 'email', 'role', 'department'],
            $rows,
            $sheetName,
        );
    }

    private function workbookUploadWithHeaders(array $headers, array $rows, string $sheetName = 'MISO Staff'): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $worksheet = $spreadsheet->getActiveSheet();
        $worksheet->setTitle($sheetName);
        $worksheet->fromArray([
            $headers,
            ...$rows,
        ]);
        $path = tempnam(sys_get_temp_dir(), 'roster-import-test-');
        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();
        $contents = file_get_contents($path);
        unlink($path);

        return UploadedFile::fake()->createWithContent('roster.xlsx', $contents);
    }

    /**
     * @param  array<int, array{0: string, 1: array<int, array<int, string>>}>  $sheets
     */
    private function workbookUploadWithSheets(array $headers, array $sheets): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        foreach ($sheets as $index => [$sheetName, $rows]) {
            $worksheet = $index === 0
                ? $spreadsheet->getActiveSheet()
                : $spreadsheet->createSheet();
            $worksheet->setTitle($sheetName);
            $worksheet->fromArray([$headers, ...$rows]);
        }

        $path = tempnam(sys_get_temp_dir(), 'roster-import-test-');
        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();
        $contents = file_get_contents($path);
        unlink($path);

        return UploadedFile::fake()->createWithContent('roster.xlsx', $contents);
    }
}
