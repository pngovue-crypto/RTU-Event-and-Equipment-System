<?php

namespace Tests\Feature;

use App\Models\ImportBatch;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class AccountImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_template_can_be_downloaded_by_an_admin(): void
    {
        $this->authenticateAdmin();

        $this->get(route('admin.account-imports.template'))
            ->assertDownload('account-import-template.xlsx');
    }

    public function test_import_rejects_unsupported_files_and_missing_columns(): void
    {
        $this->authenticateAdmin();

        $this->post(route('admin.account-imports.preview'), [
            'file' => UploadedFile::fake()->create('accounts.csv', 1, 'text/csv'),
        ])->assertSessionHasErrors('file');

        $this->post(route('admin.account-imports.preview'), [
            'file' => $this->workbookUpload(['employee_id', 'username', 'role'], [
                ['EMP-001', 'staff001', 'MISO Staff'],
            ]),
        ])->assertSessionHasErrors('file');
    }

    public function test_preview_does_not_render_or_store_plaintext_passwords_in_session(): void
    {
        $this->authenticateAdmin();
        Storage::fake('local');

        $this->post(route('admin.account-imports.preview'), [
            'file' => $this->workbookUpload(['employee_id', 'username', 'password', 'role'], [
                ['EMP-001', 'staff001', 'Staff@123', 'MISO Staff'],
            ]),
        ])->assertOk()
            ->assertSee('staff001')
            ->assertDontSee('Staff@123');

        $preview = session('eventora_account_import');
        $this->assertArrayNotHasKey('password', $preview['rows'][0]);
        $this->assertStringNotContainsString('Staff@123', Storage::disk('local')->get($preview['path']));
    }

    public function test_confirmation_creates_a_staff_account_with_a_hashed_password_and_row_history(): void
    {
        $this->authenticateAdmin();
        Storage::fake('local');

        $this->post(route('admin.account-imports.preview'), [
            'file' => $this->workbookUpload(['employee_id', 'username', 'password', 'role'], [
                ['EMP-001', 'staff001', 'Staff@123', 'MISO Staff'],
            ]),
        ])->assertOk();

        $response = $this->post(route('admin.account-imports.confirm'), ['confirmed' => '1']);
        $batch = ImportBatch::where('target_role', 'account')->firstOrFail();
        $user = User::where('username', 'staff001')->firstOrFail();

        $response->assertRedirect(route('admin.account-imports.show', $batch));
        $this->assertTrue(Hash::check('Staff@123', $user->password));
        $this->assertSame('staff', $user->assignedRole->slug);
        $this->assertTrue($user->must_change_password);
        $this->assertDatabaseHas('import_batches', ['id' => $batch->id, 'successful_records' => 1, 'failed_records' => 0]);
        $this->assertDatabaseHas('import_errors', ['import_batch_id' => $batch->id, 'username' => 'staff001', 'status' => 'successful']);
        $this->assertDatabaseMissing('users', ['username' => 'staff001', 'password' => 'Staff@123']);
    }

    public function test_existing_username_or_employee_id_is_skipped_without_overwriting_accounts(): void
    {
        $this->authenticateAdmin();
        Storage::fake('local');
        $staffRole = Role::where('slug', 'staff')->firstOrFail();
        $existing = User::factory()->create([
            'account_id' => 'EMP-OLD',
            'employee_id' => 'EMP-OLD',
            'username' => 'staff001',
            'role' => 'staff',
            'role_id' => $staffRole->id,
            'status' => 'active',
            'account_status' => 'active',
            'password' => Hash::make('original-password'),
        ]);

        $this->post(route('admin.account-imports.preview'), [
            'file' => $this->workbookUpload(['employee_id', 'username', 'password', 'role'], [
                ['EMP-002', 'staff001', 'Changed@123', 'MISO Staff'],
                ['EMP-OLD', 'staff002', 'Staff@456', 'MISO Staff'],
            ]),
        ])->assertOk();

        $response = $this->post(route('admin.account-imports.confirm'), ['confirmed' => '1']);
        $batch = ImportBatch::where('target_role', 'account')->firstOrFail();

        $response->assertRedirect(route('admin.account-imports.show', $batch));
        $this->assertSame(1, User::where('username', 'staff001')->count());
        $this->assertSame(0, User::where('username', 'staff002')->count());
        $this->assertTrue(Hash::check('original-password', $existing->fresh()->password));
        $this->assertDatabaseHas('import_batches', ['id' => $batch->id, 'skipped_count' => 2]);
    }

    public function test_admin_role_is_rejected_by_excel_import(): void
    {
        $this->authenticateAdmin();
        Storage::fake('local');

        $this->post(route('admin.account-imports.preview'), [
            'file' => $this->workbookUpload(['employee_id', 'username', 'password', 'role'], [
                ['ADM-002', 'admin002', 'Admin@123', 'Admin'],
            ]),
        ])->assertOk()->assertSee('Admin accounts cannot be created through Excel.');

        $this->post(route('admin.account-imports.confirm'), ['confirmed' => '1']);

        $this->assertSame(0, User::where('username', 'admin002')->count());
        $this->assertDatabaseHas('import_batches', ['target_role' => 'account', 'failed_records' => 1]);
    }

    private function authenticateAdmin(): User
    {
        $this->seed();
        $admin = User::where('is_initial_admin', true)->firstOrFail();
        $admin->forceFill(['must_change_password' => false])->save();
        $this->actingAs($admin);

        return $admin;
    }

    private function workbookUpload(array $headers, array $rows): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray([$headers, ...$rows]);
        $path = tempnam(sys_get_temp_dir(), 'account-import-test-');
        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();
        $contents = file_get_contents($path);
        unlink($path);

        return UploadedFile::fake()->createWithContent('accounts.xlsx', $contents);
    }
}
