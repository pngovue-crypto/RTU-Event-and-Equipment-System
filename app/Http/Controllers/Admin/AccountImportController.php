<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\ImportBatch;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AccountImportController extends Controller
{
    private const SESSION_KEY = 'eventora_account_import';

    private const REQUIRED_HEADERS = ['employee_id', 'username', 'password', 'role'];

    public function create(): View
    {
        return view('admin.users.account-import');
    }

    public function template(): StreamedResponse
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray([self::REQUIRED_HEADERS]);

        return response()->streamDownload(function () use ($spreadsheet): void {
            (new Xlsx($spreadsheet))->save('php://output');
            $spreadsheet->disconnectWorksheets();
        }, 'account-import-template.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function preview(Request $request): View
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls', 'max:10240'],
        ]);
        $file = $validated['file'];
        $parsed = $this->parseWorkbook($file->getRealPath());
        $contents = file_get_contents($file->getRealPath());

        if ($contents === false) {
            throw ValidationException::withMessages(['file' => 'The uploaded workbook could not be read.']);
        }

        $path = 'account-imports/'.Str::uuid().'.encrypted';
        abort_unless(Storage::disk('local')->put($path, Crypt::encryptString($contents)), 500);

        $previousImport = $request->session()->get(self::SESSION_KEY);
        if (is_array($previousImport) && isset($previousImport['path'])) {
            Storage::disk('local')->delete($previousImport['path']);
        }

        $safeRows = array_map(fn (array $row): array => array_intersect_key($row, array_flip([
            'row_number', 'employee_id', 'username', 'role_label', 'status', 'errors',
        ])), $parsed['rows']);

        $request->session()->put(self::SESSION_KEY, [
            'path' => $path,
            'filename' => $file->getClientOriginalName(),
            'rows' => $safeRows,
            'created_at' => now()->toIso8601String(),
        ]);

        return view('admin.users.account-import-preview', [
            'filename' => $file->getClientOriginalName(),
            'rows' => $safeRows,
            'summary' => $this->summarizePreview($parsed['rows']),
        ]);
    }

    public function confirm(Request $request): RedirectResponse
    {
        $request->validate(['confirmed' => ['accepted']]);
        $preview = $request->session()->get(self::SESSION_KEY);
        abort_unless(is_array($preview) && isset($preview['path'], $preview['filename']), 422, 'Import preview expired. Upload the workbook again.');

        $parsed = $this->parseEncryptedWorkbook($preview['path']);
        $actor = $request->user();

        $result = DB::transaction(function () use ($parsed, $preview, $actor): array {
            $batch = ImportBatch::create([
                'uploaded_by' => $actor->id,
                'filename' => $preview['filename'],
                'target_role' => 'account',
                'mode' => 'add',
            ]);
            $summary = ['total' => 0, 'successful' => 0, 'skipped' => 0, 'failed' => 0];
            $roleIds = Role::query()->whereIn('slug', ['staff', 'department_user'])->pluck('id', 'slug');

            foreach ($parsed['rows'] as $row) {
                $summary['total']++;
                $errors = $row['errors'];
                $status = $row['status'];

                if ($status === 'ready') {
                    $usernameExists = User::query()
                        ->whereRaw('LOWER(username) = ?', [mb_strtolower($row['username'])])
                        ->exists();
                    $employeeIdExists = User::query()
                        ->whereRaw('LOWER(employee_id) = ?', [mb_strtolower($row['employee_id'])])
                        ->orWhereRaw('LOWER(account_id) = ?', [mb_strtolower($row['employee_id'])])
                        ->exists();

                    if ($usernameExists || $employeeIdExists) {
                        $status = 'skipped';
                        $errors[] = 'Username or employee ID already exists.';
                    } else {
                        $roleSlug = $row['role_slug'];
                        $user = User::create([
                            'name' => $row['username'],
                            'first_name' => $row['username'],
                            'last_name' => 'Account',
                            'department' => $roleSlug === 'staff' ? 'MISO' : null,
                            'email' => null,
                            'account_id' => $row['employee_id'],
                            'employee_id' => $row['employee_id'],
                            'username' => $row['username'],
                            'role' => $roleSlug,
                            'role_id' => $roleIds[$roleSlug],
                            'account_status' => 'active',
                            'status' => 'active',
                            'must_change_password' => true,
                            'temp_password_issued_at' => now(),
                            'password' => Hash::make($row['password']),
                        ]);

                        ActivityLog::create([
                            'user_id' => $actor->id,
                            'user_name' => $actor->name,
                            'role' => $actor->role,
                            'action' => 'Account Imported',
                            'description' => "Imported account {$user->username}.",
                            'related_type' => User::class,
                            'related_id' => $user->id,
                            'department' => $actor->department,
                        ]);
                        $summary['successful']++;
                    }
                }

                if ($status === 'skipped') {
                    $summary['skipped']++;
                } elseif ($status === 'failed') {
                    $summary['failed']++;
                }

                $batch->rows()->create([
                    'sheet_name' => $row['sheet_name'],
                    'row_number' => $row['row_number'],
                    'account_id' => $row['employee_id'] ?: null,
                    'username' => $row['username'] ?: null,
                    'status' => $status === 'ready' ? 'successful' : $status,
                    'errors' => implode('; ', $errors),
                    'error_message' => $errors ? implode('; ', $errors) : null,
                ]);
            }

            $batch->update([
                'total_rows' => $summary['total'],
                'created_count' => $summary['successful'],
                'updated_count' => 0,
                'invalid_count' => $summary['failed'],
                'skipped_count' => $summary['skipped'],
                'successful_records' => $summary['successful'],
                'failed_records' => $summary['failed'],
            ]);

            ActivityLog::create([
                'user_id' => $actor->id,
                'user_name' => $actor->name,
                'role' => $actor->role,
                'action' => 'Account Import',
                'description' => "Imported {$summary['successful']} accounts; {$summary['skipped']} skipped and {$summary['failed']} failed.",
                'related_type' => ImportBatch::class,
                'related_id' => $batch->id,
                'department' => $actor->department,
            ]);

            return ['batch' => $batch, 'summary' => $summary];
        });

        Storage::disk('local')->delete($preview['path']);
        $request->session()->forget(self::SESSION_KEY);

        return redirect()->route('admin.account-imports.show', $result['batch'])
            ->with('status', "Import complete: {$result['summary']['successful']} successful, {$result['summary']['skipped']} skipped, {$result['summary']['failed']} failed.");
    }

    public function history(): View
    {
        $imports = ImportBatch::query()
            ->where('target_role', 'account')
            ->withCount('rows')
            ->latest('id')
            ->paginate(15);

        return view('admin.users.account-import-history', ['imports' => $imports]);
    }

    public function show(ImportBatch $importBatch): View
    {
        abort_unless($importBatch->target_role === 'account', 404);

        return view('admin.users.account-import-details', [
            'importBatch' => $importBatch,
            'rows' => $importBatch->rows()->orderBy('row_number')->paginate(25),
        ]);
    }

    private function parseEncryptedWorkbook(string $path): array
    {
        abort_unless(Storage::disk('local')->exists($path), 422, 'Import preview expired. Upload the workbook again.');

        $temporaryPath = tempnam(sys_get_temp_dir(), 'account-import-');
        if ($temporaryPath === false) {
            throw new \RuntimeException('A temporary workbook could not be created.');
        }

        try {
            file_put_contents($temporaryPath, Crypt::decryptString(Storage::disk('local')->get($path)));

            return $this->parseWorkbook($temporaryPath);
        } finally {
            unlink($temporaryPath);
        }
    }

    private function parseWorkbook(string $path): array
    {
        $spreadsheet = IOFactory::load($path);

        try {
            $worksheet = $spreadsheet->getActiveSheet();
            $sheetName = $worksheet->getTitle();
            $rows = $worksheet->toArray(null, true, true, false);
        } finally {
            $spreadsheet->disconnectWorksheets();
        }

        $headers = array_shift($rows) ?? [];
        $headerIndexes = [];

        foreach ($headers as $index => $header) {
            $normalized = Str::of((string) $header)
                ->lower()
                ->trim()
                ->replaceMatches('/[^a-z0-9]+/', '_')
                ->trim('_')
                ->toString();
            $normalized = $normalized === 'institutional_id' ? 'employee_id' : $normalized;

            if ($normalized !== '' && isset($headerIndexes[$normalized])) {
                throw ValidationException::withMessages(['file' => "Duplicate column header: {$normalized}."]);
            }

            if ($normalized !== '') {
                $headerIndexes[$normalized] = $index;
            }
        }

        $missingHeaders = array_diff(self::REQUIRED_HEADERS, array_keys($headerIndexes));
        if ($missingHeaders !== []) {
            throw ValidationException::withMessages([
                'file' => 'Missing required columns: '.implode(', ', $missingHeaders).'.',
            ]);
        }

        if (count($rows) > 5000) {
            throw ValidationException::withMessages(['file' => 'A workbook may contain at most 5,000 data rows.']);
        }

        $seenUsernames = [];
        $seenEmployeeIds = [];
        $parsedRows = [];

        foreach ($rows as $offset => $cells) {
            $values = [];
            foreach (self::REQUIRED_HEADERS as $field) {
                $values[$field] = trim((string) ($cells[$headerIndexes[$field]] ?? ''));
            }

            if (count(array_filter($values, fn (string $value): bool => $value !== '')) === 0) {
                continue;
            }

            $errors = [];
            $duplicateErrors = [];
            $employeeId = $values['employee_id'];
            $username = $values['username'];
            $password = $values['password'];
            $roleSlug = $this->roleSlug($values['role']);

            if ($employeeId === '' || mb_strlen($employeeId) > 64 || ! preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/D', $employeeId)) {
                $errors[] = 'Employee ID is required and may contain letters, numbers, dots, underscores, and hyphens.';
            }
            if (! preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{2,63}$/D', $username)) {
                $errors[] = 'Username must be 3 to 64 characters and use letters, numbers, dots, underscores, or hyphens.';
            }
            if (mb_strlen($password) < 8 || mb_strlen($password) > 128) {
                $errors[] = 'Password must be between 8 and 128 characters.';
            }
            if ($roleSlug === null) {
                $errors[] = in_array(Str::lower($values['role']), ['admin', 'administrator', 'super_admin'], true)
                    ? 'Admin accounts cannot be created through Excel.'
                    : 'Role must be MISO Staff or Department User.';
            }

            $duplicate = false;
            $usernameKey = mb_strtolower($username);
            $employeeIdKey = mb_strtolower($employeeId);

            if ($username !== '') {
                if (isset($seenUsernames[$usernameKey]) || User::query()->whereRaw('LOWER(username) = ?', [$usernameKey])->exists()) {
                    $duplicate = true;
                    $duplicateErrors[] = 'Username already exists in this file or database.';
                }
                $seenUsernames[$usernameKey] = true;
            }

            if ($employeeId !== '') {
                $employeeIdExists = User::query()
                    ->whereRaw('LOWER(employee_id) = ?', [$employeeIdKey])
                    ->orWhereRaw('LOWER(account_id) = ?', [$employeeIdKey])
                    ->exists();
                if (isset($seenEmployeeIds[$employeeIdKey]) || $employeeIdExists) {
                    $duplicate = true;
                    $duplicateErrors[] = 'Employee ID already exists in this file or database.';
                }
                $seenEmployeeIds[$employeeIdKey] = true;
            }

            $allErrors = [...$errors, ...$duplicateErrors];
            $status = $errors !== [] ? 'failed' : ($duplicate ? 'skipped' : 'ready');
            $roleLabel = match ($roleSlug) {
                'staff' => 'MISO Staff',
                'department_user' => 'Department User',
                default => $values['role'],
            };

            $parsedRows[] = [
                'sheet_name' => $sheetName,
                'row_number' => $offset + 2,
                'employee_id' => $employeeId,
                'username' => $username,
                'password' => $password,
                'role_slug' => $roleSlug,
                'role_label' => $roleLabel,
                'duplicate' => $duplicate,
                'status' => $status,
                'errors' => $allErrors,
            ];
        }

        if ($parsedRows === []) {
            throw ValidationException::withMessages(['file' => 'The workbook contains no account rows.']);
        }

        return ['rows' => $parsedRows];
    }

    private function roleSlug(string $role): ?string
    {
        return match (Str::lower(trim($role))) {
            'miso staff', 'staff' => 'staff',
            'department user', 'department_user' => 'department_user',
            default => null,
        };
    }

    private function summarizePreview(array $rows): array
    {
        return [
            'total' => count($rows),
            'ready' => count(array_filter($rows, fn (array $row): bool => $row['status'] === 'ready')),
            'skipped' => count(array_filter($rows, fn (array $row): bool => $row['status'] === 'skipped')),
            'failed' => count(array_filter($rows, fn (array $row): bool => $row['status'] === 'failed')),
        ];
    }
}
