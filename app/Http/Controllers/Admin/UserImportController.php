<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\ImportBatch;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class UserImportController extends Controller
{
    public function create(string $target): View
    {
        abort_unless(in_array($target, ['staff', 'department'], true), 404);

        return view('admin.users.import', ['target' => $target]);
    }

    public function template(string $target): StreamedResponse
    {
        abort_unless(in_array($target, ['staff', 'department'], true), 404);

        $headers = $target === 'staff'
            ? ['Staff ID', 'First Name', 'Middle Initial', 'Last Name', 'Gmail Address', 'Contact Number']
            : ['Dep ID', 'First Name', 'Middle Initial', 'Last Name', 'Department', 'Gmail Address', 'Contact Number'];
        $spreadsheet = new Spreadsheet;
        $worksheetNames = $target === 'staff'
            ? ['MISO Staff']
            : ['Dean', 'Faculty Member'];
        foreach ($worksheetNames as $index => $worksheetName) {
            $worksheet = $index === 0
                ? $spreadsheet->getActiveSheet()
                : $spreadsheet->createSheet();
            $worksheet->setTitle($worksheetName);
            $worksheet->fromArray([$headers], null, 'A1');
            $worksheet->freezePane('A2');
            $lastColumn = $target === 'staff' ? 'F' : 'G';
            $worksheet->getStyle("A1:{$lastColumn}1")->getFont()->setBold(true);
            $worksheet->getStyle("A:{$lastColumn}")->getNumberFormat()->setFormatCode('@');
            foreach (range('A', $lastColumn) as $column) {
                $worksheet->getColumnDimension($column)->setAutoSize(true);
            }
        }

        $filename = "eventora-{$target}-roster-template.xlsx";

        return response()->streamDownload(function () use ($spreadsheet): void {
            (new Xlsx($spreadsheet))->save('php://output');
            $spreadsheet->disconnectWorksheets();
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function preview(Request $request, string $target): View|RedirectResponse|JsonResponse
    {
        abort_unless(in_array($target, ['staff', 'department'], true), 404);
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:10240'],
            'mode' => ['required', 'in:add,replace'],
        ]);

        $path = $request->file('file')->getRealPath();
        $spreadsheet = IOFactory::load($path);
        $sheets = [];

        foreach ($spreadsheet->getWorksheetIterator() as $sheetIndex => $worksheet) {
            $rows = $worksheet->toArray(null, true, true, true);
            $headers = [];
            $dataRows = [];

            foreach ($rows as $rowIndex => $row) {
                $values = array_values($row);
                if ($rowIndex === 1) {
                    $headers = $values;
                    if (collect($headers)->contains(fn ($header) => str_contains(strtolower((string) $header), 'password'))) {
                        abort(422, 'Password columns are not accepted. Each user will set a password after verifying their roster email.');
                    }

                    continue;
                }
                if (! collect($values)->filter(fn ($value) => $value !== null && $value !== '')->count()) {
                    continue;
                }
                $dataRows[] = ['row_number' => $rowIndex, 'values' => $values];
            }

            $fields = [];
            foreach ($headers as $headerIndex => $header) {
                $fields[$headerIndex] = $this->detectField((string) $header);
            }

            $sheets[] = [
                'index' => $sheetIndex,
                'name' => $worksheet->getTitle(),
                'headers' => $headers,
                'fields' => $fields,
                'rows' => $dataRows,
                'total_rows' => count($dataRows),
                'suggested_type' => $this->suggestUserType($worksheet->getTitle()),
            ];
        }

        $spreadsheet->disconnectWorksheets();
        $request->session()->put('eventora_import', [
            'target' => $target,
            'filename' => $request->file('file')->getClientOriginalName(),
            'mode' => $request->string('mode')->toString(),
            'sheets' => $sheets,
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'sheets' => array_map(fn (array $sheet): array => [
                    ...$sheet,
                    'rows' => array_slice($sheet['rows'], 0, 8),
                ], $sheets),
            ]);
        }

        return view('admin.users.import-preview', [
            'target' => $target,
            'filename' => $request->file('file')->getClientOriginalName(),
            'mode' => $request->string('mode')->toString(),
            'sheets' => $sheets,
        ]);
    }

    public function validatePreview(Request $request, string $target): JsonResponse
    {
        abort_unless(in_array($target, ['staff', 'department'], true), 404);
        $preview = $request->session()->get('eventora_import');
        abort_unless(is_array($preview) && $preview['target'] === $target, 422, 'Import preview expired. Please upload the workbook again.');
        $result = $this->validateRows($preview, $target);

        return response()->json([
            'summary' => $result['summary'],
            'rows' => array_map(fn (array $row): array => [
                'sheet_name' => $row['sheet_name'],
                'row_number' => $row['row_number'],
                'account_id' => $row['account_id'],
                'status' => $row['status'],
                'errors' => $row['errors'],
            ], $result['rows']),
        ]);
    }

    public function confirm(Request $request, string $target): RedirectResponse|JsonResponse
    {
        abort_unless(in_array($target, ['staff', 'department'], true), 404);
        $preview = $request->session()->get('eventora_import');
        abort_unless(is_array($preview) && $preview['target'] === $target, 422, 'Import preview expired. Please upload the workbook again.');
        if ($preview['mode'] === 'replace' && count($this->replaceableRows($this->validateRows($preview, $target))) > 0) {
            abort_unless($request->boolean('replace_confirmed'), 422, 'Replacement confirmation is required before existing records can be replaced.');
        }
        $role = $target === 'staff' ? 'staff' : 'department_user';
        $roleId = Role::where('slug', $role)->value('id');
        abort_if($roleId === null, 500, 'The target role has not been configured.');

        [$batch, $summary] = DB::transaction(function () use ($request, $preview, $target, $role, $roleId): array {
            $result = $this->validateRows($preview, $target);
            abort_if(
                $result['summary']['valid'] === 0,
                422,
                'No rows are ready to import. Select a mode that includes existing IDs or resolve the validation conflicts.',
            );
            $summary = [
                'total' => $result['summary']['total'],
                'created' => 0,
                'updated' => 0,
                'invalid' => 0,
                'duplicate' => $result['summary']['duplicate'],
                'skipped' => $result['summary']['skipped'],
            ];
            $batch = ImportBatch::create([
                'uploaded_by' => $request->user()->id,
                'filename' => $preview['filename'],
                'target_role' => $target,
                'mode' => $preview['mode'],
            ]);

            foreach ($result['rows'] as $row) {
                if ($row['status'] === 'invalid' || $row['status'] === 'duplicate') {
                    if ($row['status'] === 'invalid') {
                        $summary['invalid']++;
                    }
                    $batch->errors()->create([
                        'sheet_name' => $row['sheet_name'],
                        'row_number' => $row['row_number'],
                        'account_id' => $row['account_id'],
                        'username' => $row['values']['username'] ?? null,
                        'status' => $row['status'],
                        'errors' => implode('; ', $row['errors']),
                        'error_message' => implode('; ', $row['errors']),
                    ]);

                    continue;
                }

                if ($row['status'] === 'skipped') {
                    continue;
                }

                $values = $row['values'];
                $existing = $row['existing_user'];
                $status = $row['account_status'];
                $department = $target === 'staff' && ! array_key_exists('department', $values)
                    ? $existing?->department
                    : ($values['department'] ?? null);
                $middleName = filled($values['middle_name'] ?? null)
                    ? mb_strtoupper(mb_substr($values['middle_name'], 0, 1)).'.'
                    : null;
                $data = [
                    'name' => implode(' ', array_filter([
                        $values['first_name'],
                        $middleName,
                        $values['last_name'],
                    ])),
                    'first_name' => $values['first_name'],
                    'middle_name' => $middleName,
                    'last_name' => $values['last_name'],
                    'email' => $values['email'],
                    'department' => $department,
                    'position' => $target === 'staff'
                        ? ($values['position'] ?? $existing?->position)
                        : null,
                    'contact_number' => array_key_exists('contact_number', $values)
                        ? ($values['contact_number'] !== '' ? $values['contact_number'] : null)
                        : $existing?->contact_number,
                    'user_type' => $target === 'staff' ? null : $row['sheet_type'],
                    'course' => null,
                    'year_level' => null,
                    'account_status' => $status,
                    'status' => $status,
                    'role' => $role,
                    'role_id' => $roleId,
                    'account_id' => $row['account_id'],
                    'employee_id' => $row['account_id'],
                    'username' => $values['username'] ?: $row['account_id'],
                ];

                if ($existing !== null) {
                    $emailChanged = mb_strtolower((string) $existing->email) !== $values['email'];
                    $existing->update([
                        ...$data,
                        'email_verified_at' => $emailChanged ? null : $existing->email_verified_at,
                        'registration_eligible' => $status === 'active' && (! $existing->email_verified_at || $emailChanged),
                    ]);
                    $summary['updated']++;
                    $this->logImport($request, 'Account Updated', "Excel import updated {$row['account_id']}.", $existing);
                } else {
                    $user = User::create([
                        ...$data,
                        'password' => Hash::make(Str::password(16)),
                        'must_change_password' => true,
                        'temp_password_issued_at' => now(),
                        'registration_eligible' => $status === 'active',
                    ]);
                    $summary['created']++;
                    $this->logImport($request, 'Account Created', "Excel import created {$row['account_id']}.", $user);
                }
            }

            $batch->update([
                'total_rows' => $summary['total'],
                'created_count' => $summary['created'],
                'updated_count' => $summary['updated'],
                'invalid_count' => $summary['invalid'],
                'skipped_count' => $summary['skipped'] + $summary['duplicate'],
                'successful_records' => $summary['created'] + $summary['updated'],
                'failed_records' => $summary['invalid'],
            ]);

            return [$batch, $summary];
        });

        $request->session()->forget('eventora_import');
        $message = "Import complete: {$summary['created']} created, {$summary['updated']} updated, {$summary['invalid']} invalid, {$summary['duplicate']} duplicate, {$summary['skipped']} skipped.";

        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'summary' => $summary]);
        }

        return redirect()->route($target === 'staff' ? 'admin.users.staff' : 'admin.users.departments')
            ->with('status', $message);
    }

    private function detectField(string $header): string
    {
        $normalized = preg_replace('/[^a-z0-9]+/', '_', strtolower(trim($header))) ?? '';

        return match (true) {
            str_contains($normalized, 'student') || str_contains($normalized, 'employee') || str_contains($normalized, 'staff') || str_contains($normalized, 'user_id') || $normalized === 'dep_id' => 'account_id',
            $normalized === 'username' || str_contains($normalized, 'user_name') => 'username',
            str_contains($normalized, 'middle') => 'middle_name',
            $normalized === 'full_name' || $normalized === 'name' => 'full_name',
            str_contains($normalized, 'first') => 'first_name',
            str_contains($normalized, 'last') || str_contains($normalized, 'surname') => 'last_name',
            str_contains($normalized, 'email') || str_contains($normalized, 'gmail') => 'email',
            str_contains($normalized, 'contact') || str_contains($normalized, 'phone') || str_contains($normalized, 'mobile') => 'contact_number',
            $normalized === 'role' => 'role',
            'personnel_role' => 'position',
            str_contains($normalized, 'department') => 'department',
            str_contains($normalized, 'position') => 'position',
            str_contains($normalized, 'course') || str_contains($normalized, 'program') => 'course',
            str_contains($normalized, 'year') => 'year_level',
            str_contains($normalized, 'status') => 'status',
            default => '',
        };
    }

    private function suggestUserType(string $sheetName): ?string
    {
        $name = strtolower($sheetName);
        if (str_contains($name, 'dean')) {
            return 'Dean';
        }
        if (str_contains($name, 'faculty')) {
            return 'Faculty Member';
        }

        return null;
    }

    private function validateRows(array $preview, string $target): array
    {
        $mappedRows = [];
        $accountIds = [];
        $emails = [];

        foreach ($preview['sheets'] as $sheet) {
            $sheetIndex = $sheet['index'];
            $mapping = $sheet['fields'];
            $sheetType = $sheet['suggested_type'];

            foreach ($sheet['rows'] as $row) {
                $values = [];
                foreach ($mapping as $headerIndex => $field) {
                    if ($target === 'staff' && ! in_array($field, [
                        'account_id',
                        'full_name',
                        'first_name',
                        'middle_name',
                        'last_name',
                        'email',
                        'contact_number',
                        'department',
                    ], true)) {
                        continue;
                    }
                    if ($field && array_key_exists($headerIndex, $row['values'])) {
                        $values[$field] = trim((string) $row['values'][$headerIndex]);
                    }
                }

                if (isset($values['full_name'])) {
                    $nameParts = preg_split('/\s+/', trim($values['full_name'])) ?: [];
                    $values['first_name'] = array_shift($nameParts) ?? '';
                    $values['last_name'] = count($nameParts) > 0 ? array_pop($nameParts) : '';
                    $middleName = $nameParts[0] ?? '';
                    $values['middle_name'] = $middleName === ''
                        ? ''
                        : mb_strtoupper(mb_substr($middleName, 0, 1)).'.';
                    unset($values['full_name']);
                }
                if (preg_match('/^([A-Za-z])\.?$/', $values['middle_name'] ?? '', $middleInitialMatch)) {
                    $values['middle_name'] = mb_strtoupper($middleInitialMatch[1]).'.';
                }

                if (! empty($values['email'])) {
                    $values['email'] = mb_strtolower($values['email']);
                    $emails[] = $values['email'];
                }
                $accountId = strtoupper(trim((string) ($values['account_id'] ?? '')));
                $values['username'] = $accountId;
                if ($accountId !== '') {
                    $accountIds[] = mb_strtolower($accountId);
                }

                $mappedRows[] = [
                    'sheet_name' => $sheet['name'],
                    'sheet_index' => $sheetIndex,
                    'row_number' => $row['row_number'],
                    'account_id' => $accountId,
                    'values' => $values,
                    'sheet_type' => $sheetType,
                ];
            }
        }

        $accountIds = array_values(array_unique($accountIds));
        $matchedUsers = User::query()
            ->where(function ($query) use ($accountIds): void {
                $addedCondition = false;
                foreach ([
                    ['account_id', $accountIds],
                    ['employee_id', $accountIds],
                    ['username', $accountIds],
                ] as [$column, $values]) {
                    if ($values !== []) {
                        $method = $addedCondition ? 'orWhereIn' : 'whereIn';
                        $query->{$method}(DB::raw("LOWER({$column})"), $values);
                        $addedCondition = true;
                    }
                }
                if (! $addedCondition) {
                    $query->whereRaw('1 = 0');
                }
            })
            ->with('assignedRole')
            ->get();
        $usersByAccountId = $matchedUsers->filter(fn (User $user): bool => filled($user->account_id))
            ->keyBy(fn (User $user): string => mb_strtolower($user->account_id));
        $usersByEmployeeId = $matchedUsers->filter(fn (User $user): bool => filled($user->employee_id))
            ->keyBy(fn (User $user): string => mb_strtolower($user->employee_id));
        $usersByUsername = $matchedUsers->filter(fn (User $user): bool => filled($user->username))
            ->keyBy(fn (User $user): string => mb_strtolower($user->username));
        $emails = array_values(array_unique($emails));
        $usersByEmail = $emails === []
            ? collect()
            : User::query()
                ->whereIn(DB::raw('LOWER(email)'), $emails)
                ->get()
                ->keyBy(fn (User $user): string => mb_strtolower((string) $user->email));

        $workbookIdCounts = [];
        $workbookEmailCounts = [];
        foreach ($mappedRows as $mappedRow) {
            $accountIdKey = mb_strtolower($mappedRow['account_id']);
            if ($accountIdKey !== '') {
                $workbookIdCounts[$accountIdKey] = ($workbookIdCounts[$accountIdKey] ?? 0) + 1;
            }

            $email = $mappedRow['values']['email'] ?? '';
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $workbookEmailCounts[$email] = ($workbookEmailCounts[$email] ?? 0) + 1;
            }
        }
        $summary = ['total' => count($mappedRows), 'valid' => 0, 'invalid' => 0, 'duplicate' => 0, 'skipped' => 0, 'replace' => 0];

        foreach ($mappedRows as &$row) {
            $sheetType = $row['sheet_type'];
            $values = $row['values'];
            $accountId = $row['account_id'];
            $username = $values['username'];
            $email = $values['email'] ?? '';
            $existingByAccountId = $usersByAccountId->get(mb_strtolower($accountId))
                ?? $usersByEmployeeId->get(mb_strtolower($accountId));
            $existing = $existingByAccountId;
            $errors = [];
            $accountIdIsRepeated = $accountId !== ''
                && ($workbookIdCounts[mb_strtolower($accountId)] ?? 0) > 1;
            $emailIsRepeated = $email !== '' && ($workbookEmailCounts[$email] ?? 0) > 1;
            $emailOwner = $email !== '' ? $usersByEmail->get($email) : null;
            $emailBelongsToAnotherAccount = $emailOwner !== null && $emailOwner->id !== $existing?->id;

            $existingIdIsDeactivated = $existingByAccountId !== null
                && ($existingByAccountId->account_status === 'deactivated' || $existingByAccountId->status === 'deactivated');

            if ($target === 'department' && $accountId !== ''
                && (str_starts_with(mb_strtoupper($accountId), 'STF')
                    || $existingByAccountId?->role === 'staff'
                    || $existingByAccountId?->assignedRole?->slug === 'staff')) {
                $errors[] = 'Staff IDs cannot be imported as Department User IDs.';
            }
            if ($existingIdIsDeactivated) {
                $accountLabel = $target === 'staff' ? 'Staff ID' : 'Dep ID';
                $errors[] = "{$accountLabel} belongs to a deactivated account. Restore the account before importing this ID.";
            }
            if ($accountIdIsRepeated) {
                $accountLabel = $target === 'staff' ? 'Staff ID' : 'Dep ID';
                $errors[] = "{$accountLabel} is repeated in this workbook.";
            }
            if ($accountId === '') {
                $errors[] = $target === 'staff' ? 'Staff ID is required.' : 'Dep ID is required.';
            } elseif ($target === 'staff'
                && ! preg_match('/^STF\d{4}-\d{2}$/i', $accountId)
                && ! ($existingByAccountId?->role === 'staff' && ! preg_match('/^STF\d{4}-/i', $accountId) && in_array(
                    mb_strtolower($accountId),
                    array_map('mb_strtolower', array_filter([$existingByAccountId->employee_id, $existingByAccountId->account_id])),
                    true,
                ))) {
                $errors[] = 'Staff ID must use the STFYYYY-## format with exactly two digits after the hyphen (for example, STF2026-05).';
            }
            if (empty($values['first_name'])) {
                $errors[] = 'First name is required.';
            }
            if (empty($values['last_name'])) {
                $errors[] = 'Last name is required.';
            }
            if (in_array($target, ['staff', 'department'], true)
                && filled($values['middle_name'] ?? null)
                && ! preg_match('/^[A-Za-z]\.?$/', $values['middle_name'])) {
                $errors[] = 'Middle Initial must be one letter, with or without a period (for example, N.).';
            }
            if ($email === '') {
                $errors[] = 'A valid roster email address is required.';
            } elseif (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Email address is invalid.';
            }
            if ($emailIsRepeated) {
                $errors[] = 'Email address is repeated in this workbook.';
            }
            if ($emailBelongsToAnotherAccount) {
                $errors[] = 'Email address is already assigned to another account.';
            }
            if ($target !== 'staff' && array_key_exists('role', $values)) {
                $normalizedRole = mb_strtolower(trim($values['role']));
                $allowedRoles = $target === 'staff'
                    ? ['staff', 'miso staff']
                    : ['department_user', 'department user'];
                if ($normalizedRole === '') {
                    $errors[] = 'Role is required.';
                } elseif (! in_array($normalizedRole, $allowedRoles, true)) {
                    $errors[] = 'Role does not match the account page being used for this import.';
                }
            }
            if ($target === 'department' && empty($values['department'])) {
                $errors[] = 'Department is required.';
            }
            $normalizedSheetType = mb_strtolower(trim((string) $sheetType));
            if ($target === 'department' && ! in_array($normalizedSheetType, ['dean', 'faculty member'], true)) {
                $errors[] = 'Unsupported worksheet. Use Dean or Faculty Member.';
            }

            $row['existing_user'] = $existing;
            $row['account_status'] = $target === 'staff'
                ? ($existing?->account_status ?? $existing?->status ?? 'active')
                : (array_key_exists('status', $values)
                    ? (mb_strtolower((string) $values['status']) === 'inactive' ? 'inactive' : 'active')
                    : ($existing?->account_status ?? $existing?->status ?? 'active'));
            $row['errors'] = $errors;
            $row['status'] = 'valid';

            if ($errors !== []) {
                $row['status'] = $accountIdIsRepeated
                    && $target === 'department'
                    && ! $emailIsRepeated
                    && ! $emailBelongsToAnotherAccount
                    ? 'duplicate'
                    : 'invalid';
                $summary[$row['status']]++;

                continue;
            }

            if ($existing?->isAdmin()) {
                $row['status'] = 'invalid';
                $row['errors'] = ['Administrator accounts cannot be changed through Excel import.'];
                $summary['invalid']++;

                continue;
            }
            if ($existing !== null && $preview['mode'] === 'add') {
                $row['status'] = 'skipped';
                $summary['skipped']++;

                continue;
            }
            if ($existing === null && $preview['mode'] === 'replace') {
                $row['status'] = 'skipped';
                $summary['skipped']++;

                continue;
            }

            $usernameOwner = $usersByUsername->get(mb_strtolower($username));
            if ($usernameOwner !== null && $usernameOwner->id !== $existing?->id) {
                $row['status'] = 'invalid';
                $row['errors'] = ['Username conflicts with an existing account ID or username.'];
                $summary['invalid']++;

                continue;
            }
            $accountIdOwner = $usersByAccountId->get(mb_strtolower($username))
                ?? $usersByEmployeeId->get(mb_strtolower($username));
            if ($accountIdOwner !== null && $accountIdOwner->id !== $existing?->id) {
                $row['status'] = 'invalid';
                $row['errors'] = ['Username conflicts with an existing account ID or username.'];
                $summary['invalid']++;

                continue;
            }
            $usernameForAccountId = $usersByUsername->get(mb_strtolower($accountId));
            if ($usernameForAccountId !== null && $usernameForAccountId->id !== $existing?->id) {
                $row['status'] = 'invalid';
                $row['errors'] = [($target === 'staff' ? 'Staff ID' : 'Dep ID').' conflicts with an existing username.'];
                $summary['invalid']++;

                continue;
            }
            if ($preview['mode'] === 'replace' && $existing !== null) {
                $summary['replace']++;
            }
            $summary['valid']++;
        }
        unset($row);

        return ['summary' => $summary, 'rows' => $mappedRows];
    }

    private function replaceableRows(array $result): array
    {
        return array_values(array_filter(
            $result['rows'],
            fn (array $row): bool => $row['status'] === 'valid'
                && $row['existing_user'] !== null,
        ));
    }

    private function logImport(Request $request, string $action, string $description, User $user): void
    {
        ActivityLog::create([
            'user_id' => $request->user()->id,
            'user_name' => $request->user()->name,
            'role' => $request->user()->role,
            'action' => $action,
            'description' => $description,
            'related_type' => User::class,
            'related_id' => $user->id,
            'department' => $request->user()->department,
            'ip_address' => $request->ip(),
        ]);
    }

    private function departmentWorksheetFor(User $user): ?string
    {
        return match (mb_strtolower(trim((string) $user->user_type))) {
            'dean' => 'Dean',
            'faculty', 'faculty member' => 'Faculty Member',
            default => null,
        };
    }

    /**
     * @return array<int, string|null>
     */
    private function departmentImportValues(User $user): array
    {
        $nameParts = preg_split('/\s+/', trim((string) $user->name)) ?: [];
        $firstName = $user->first_name ?: ($nameParts[0] ?? '');
        $lastName = $user->last_name ?: (count($nameParts) > 1 ? $nameParts[array_key_last($nameParts)] : '');
        $middleName = $user->middle_name ?: (count($nameParts) > 2
            ? implode(' ', array_slice($nameParts, 1, -1))
            : '');

        return [
            $user->employee_id ?: $user->account_id,
            $firstName,
            $middleName,
            $lastName,
            $user->department,
            $user->email,
            $user->contact_number,
        ];
    }
}
