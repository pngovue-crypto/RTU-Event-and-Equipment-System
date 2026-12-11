<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Role;
use App\Models\User;
use App\Support\StaffImportValues;
use App\Support\SystemSettings;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class UserManagementController extends Controller
{
    private const DEPARTMENTS = [
        'College of Arts and Sciences (CAS)',
        'College of Business, Entrepreneurship and Accountancy (CBEA)',
        'College of Education (CEd)',
        'College of Engineering (CEng)',
        'Institute of Architecture (IA)',
        'Institute of Human Kinetics (IHK)',
        'Institute of Computer Studies (ICS)',
        'Institute of Industrial Technology (IIT)',
        'Institute of Flexible Learning and Digital Education (IFLDE)',
    ];

    private const DEPARTMENT_USER_TYPES = ['Dean', 'Faculty Member'];

    private const DEACTIVATION_REASONS = [
        'No longer affiliated with the department or organization',
        'Requested by account holder',
        'Duplicate or obsolete account',
        'Access no longer required',
        'Other',
    ];

    public function admins(Request $request): View
    {
        return $this->index($request, 'admin', 'Administrator Accounts', 'admins');
    }

    public function staff(Request $request): View
    {
        return $this->index($request, 'staff', 'MISO Staff', 'staff');
    }

    public function departmentUsers(Request $request): View
    {
        return $this->index($request, 'department_user', 'Department Users', 'department-users');
    }

    public function export(Request $request, string $target): StreamedResponse
    {
        abort_unless(in_array($target, ['staff', 'department'], true), 404);
        $role = $target === 'department' ? 'department_user' : 'staff';
        $headers = $target === 'staff'
            ? ['Staff ID', 'First Name', 'Middle Initial', 'Last Name', 'Gmail Address', 'Contact Number']
            : ['Dep ID', 'Full Name', 'Department', 'Gmail Address', 'Contact Number', 'Account Status'];

        $users = $this->usersQuery($request, $role)->get();
        $spreadsheet = new Spreadsheet;
        $worksheet = $spreadsheet->getActiveSheet();
        $worksheet->setTitle($target === 'staff' ? 'MISO Staff' : 'Department Users');
        $worksheet->fromArray([$headers], null, 'A1');
        $lastColumn = chr(ord('A') + count($headers) - 1);
        $worksheet->getStyle("A1:{$lastColumn}1")->getFont()->setBold(true);
        $worksheet->freezePane('A2');

        foreach ($users as $index => $user) {
            $rowNumber = $index + 2;
            $values = $target === 'staff'
                ? StaffImportValues::fromUser($user)
                : [
                    $user->employee_id ?: $user->account_id,
                    $user->name,
                    $user->department,
                    $user->email,
                    $user->contact_number,
                    ucfirst($user->account_status),
                ];

            foreach ($values as $columnIndex => $value) {
                $column = chr(ord('A') + $columnIndex);
                $worksheet->setCellValueExplicit(
                    "{$column}{$rowNumber}",
                    (string) ($value ?? ''),
                    DataType::TYPE_STRING,
                );
            }
        }

        foreach (range('A', $lastColumn) as $column) {
            $worksheet->getColumnDimension($column)->setAutoSize(true);
        }

        $filename = $target === 'staff' ? 'miso-staff-import-sheet.xlsx' : 'department-user-accounts.xlsx';

        return response()->streamDownload(function () use ($spreadsheet): void {
            (new Xlsx($spreadsheet))->save('php://output');
            $spreadsheet->disconnectWorksheets();
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function deactivatedAccounts(Request $request, string $target): JsonResponse
    {
        abort_unless(in_array($target, ['staff', 'department'], true), 404);
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
        ]);
        $role = $target === 'department' ? 'department_user' : 'staff';
        $search = trim($validated['search'] ?? '');
        $accounts = $this->roleUsersQuery($role)
            ->where('account_status', 'deactivated')
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('account_id', 'like', "%{$search}%")
                        ->orWhere('employee_id', 'like', "%{$search}%")
                        ->orWhere('username', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('contact_number', 'like', "%{$search}%");
                });
            })
            ->latest()
            ->paginate(10);

        return response()->json([
            'accounts' => $accounts->getCollection()->map(fn (User $user): array => [
                'name' => $user->name,
                'account_id' => $user->employee_id ?: $user->account_id,
                'reason' => $user->deactivation_reason ?: 'No reason recorded',
                'restore_url' => route('admin.users.status', $user),
            ])->values(),
            'current_page' => $accounts->currentPage(),
            'last_page' => $accounts->lastPage(),
            'total' => $accounts->total(),
        ]);
    }

    public function show(User $user): View
    {
        abort_unless(in_array($user->role, ['super_admin', 'admin', 'staff', 'department_user'], true), 404);

        return view('admin.users.show', [
            'userAccount' => $user,
            'activityLogs' => $user->activityLogs()->latest()->limit(20)->get(),
        ]);
    }

    public function store(Request $request, SystemSettings $systemSettings): RedirectResponse|JsonResponse
    {
        $role = $request->input('role');
        abort_unless(in_array($role, ['staff', 'department_user'], true), 403);

        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);
        $validated = $this->validateUser($request, $role, true, $systemSettings);
        $roleRecord = Role::where('slug', $role)->firstOrFail();

        $user = DB::transaction(function () use ($validated, $role, $roleRecord, $request) {
            $accountId = in_array($role, ['staff', 'department_user'], true) && filled($validated['employee_id'] ?? null)
                ? strtoupper(trim($validated['employee_id']))
                : $this->generateAccountId($role);
            $middleName = trim((string) ($validated['middle_name'] ?? ''));
            $name = implode(' ', array_filter([
                $validated['first_name'],
                $middleName,
                $validated['last_name'],
            ]));
            $user = User::create([
                ...$validated,
                'name' => $name,
                'account_id' => $accountId,
                'employee_id' => $accountId,
                'username' => $accountId,
                'role' => $role,
                'role_id' => $roleRecord->id,
                'password' => Hash::make($validated['password']),
                'department' => $role === 'staff' ? 'MISO' : ($validated['department'] ?? null),
                'user_type' => $role === 'department_user' ? $validated['user_type'] : null,
                'position' => null,
                'course' => null,
                'year_level' => null,
                'account_status' => $validated['account_status'] ?? 'active',
                'status' => ($validated['account_status'] ?? 'active') === 'active' ? 'active' : 'inactive',
                'registration_eligible' => false,
                'must_change_password' => false,
                'temp_password_issued_at' => null,
            ]);

            $this->logActivity($request, 'Account Created', "Created {$role} account {$user->account_id}.", $user);

            return $user;
        });

        if ($request->expectsJson()) {
            $response = [
                'message' => 'Account created successfully.',
                'account' => [
                    'id' => $user->id,
                    'account_id' => $user->account_id,
                    'employee_id' => $user->employee_id,
                    'username' => $user->username,
                    'name' => $user->name,
                    'email' => $user->email,
                    'contact_number' => $user->contact_number,
                    'address' => $user->address,
                    'role' => $user->assignedRole?->slug,
                    'user_type' => $user->user_type,
                    'position' => $user->position,
                    'department' => $user->department,
                    'course' => $user->course,
                    'year_level' => $user->year_level,
                    'account_status' => $user->account_status,
                    'created_at' => $user->created_at?->toISOString(),
                    'show_url' => route('admin.users.show', $user),
                ],
            ];

            return response()->json($response, 201);
        }

        return redirect($request->input('redirect_to', route('admin.dashboard')))
            ->with('status', "Account {$user->account_id} created.");
    }

    public function update(Request $request, User $user, SystemSettings $systemSettings): RedirectResponse|JsonResponse
    {
        $currentRole = $user->assignedRole?->slug ?? match ($user->role) {
            'super_admin', 'admin' => 'admin',
            'staff' => 'staff',
            default => 'department_user',
        };
        $role = $request->input('role', $currentRole);

        if ($user->isInitialAdmin()) {
            abort_unless($role === 'admin', 403);
            abort_unless($request->input('account_status', 'active') === 'active', 403);
        } elseif ($request->exists('role')) {
            abort_unless(in_array($role, ['staff', 'department_user'], true), 403);
        } else {
            $role = $currentRole;
        }

        abort_unless(in_array($role, ['admin', 'staff', 'department_user'], true), 403);

        $validated = $this->validateUser($request, $role, false, $systemSettings);
        if (in_array($role, ['staff', 'department_user'], true)) {
            $validated['email'] = $user->email;
        }

        $roleRecord = Role::where('slug', $role)->firstOrFail();
        $updates = [
            ...$validated,
            'name' => implode(' ', array_filter([
                $validated['first_name'],
                trim((string) ($validated['middle_name'] ?? '')),
                $validated['last_name'],
            ])),
            'role' => $role,
            'role_id' => $roleRecord->id,
            'user_type' => $role === 'department_user' ? ($validated['user_type'] ?? $user->user_type) : null,
            'position' => $role === 'department_user' ? ($validated['position'] ?? $user->position) : ($validated['position'] ?? null),
            'course' => null,
            'year_level' => null,
            'status' => $validated['account_status'] === 'active' ? 'active' : 'inactive',
        ];
        if ($validated['account_status'] === 'active') {
            $updates['auto_inactive_at'] = null;
        }
        if ($role === 'staff' && filled($validated['employee_id'] ?? null)) {
            $updates['account_id'] = strtoupper(trim($validated['employee_id']));
            $updates['username'] = strtoupper(trim($validated['employee_id']));
        }
        if ($role === 'department_user') {
            unset($updates['employee_id']);
            if (filled($validated['employee_id'] ?? null)) {
                $departmentId = strtoupper(trim($validated['employee_id']));
                $currentIdentifier = $user->employee_id ?: $user->account_id;
                if ($currentIdentifier === null || strcasecmp($departmentId, $currentIdentifier) !== 0) {
                    $updates['account_id'] = $departmentId;
                    $updates['employee_id'] = $departmentId;
                    $updates['username'] = $departmentId;
                }
            }
        }
        $user->update($updates);

        $this->logActivity($request, 'Account Updated', "Updated account {$user->account_id}.", $user);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $role === 'staff' ? 'Staff account updated.' : 'Department user account updated.',
            ]);
        }

        return back()->with('status', 'Account updated.');
    }

    public function toggleStatus(Request $request, User $user): RedirectResponse|JsonResponse
    {
        abort_unless(! $user->isInitialAdmin(), 403);
        abort_unless(in_array($user->role, ['admin', 'staff', 'department_user'], true), 403);

        if ($user->role === 'admin') {
            $status = $user->account_status === 'active' ? 'inactive' : 'active';
            $user->update([
                'account_status' => $status,
                'status' => $status === 'active' ? 'active' : 'inactive',
            ]);
            $this->logActivity($request, $status === 'active' ? 'Account Activated' : 'Account Deactivated', "Changed account {$user->account_id} to {$status}.", $user);

            if ($request->expectsJson()) {
                return response()->json(['message' => "Account is now {$status}."]);
            }

            return back()->with('status', "Account is now {$status}.");
        }

        if ($user->account_status === 'active') {
            $validated = $request->validate([
                'deactivation_reason' => ['required', Rule::in(self::DEACTIVATION_REASONS)],
                'other_reason' => ['nullable', 'required_if:deactivation_reason,Other', 'string', 'max:1000'],
            ]);
            $reason = $validated['deactivation_reason'] === 'Other'
                ? 'Other: '.trim($validated['other_reason'])
                : $validated['deactivation_reason'];

            $user->update([
                'account_status' => 'deactivated',
                'status' => 'inactive',
                'deactivation_reason' => $reason,
                'auto_inactive_at' => null,
            ]);
            $this->logActivity($request, 'Account Deactivated', "Deactivated {$user->account_id}. Reason: {$reason}", $user);

            return back()->with('status', 'Account deactivated.');
        }

        $user->update([
            'account_status' => 'active',
            'status' => 'active',
            'deactivation_reason' => null,
            'auto_inactive_at' => null,
        ]);
        $this->logActivity($request, 'Account Restored', "Restored {$user->account_id} to active status.", $user);

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Account restored.']);
        }

        return back()->with('status', 'Account restored.');
    }

    public function resetPassword(Request $request, User $user): RedirectResponse
    {
        abort_unless(in_array($user->role, ['super_admin', 'admin', 'staff', 'department_user'], true), 403);

        $temporaryPassword = $this->generateTemporaryPassword();
        $user->update([
            'password' => Hash::make($temporaryPassword),
            'must_change_password' => true,
            'temp_password_issued_at' => now(),
        ]);
        $this->logActivity($request, 'Password Reset', "Issued temporary credentials for {$user->account_id}.", $user);

        return back()
            ->with('status', 'Temporary password generated.')
            ->with('temporary_password', $temporaryPassword);
    }

    private function index(Request $request, string $role, string $title, string $activeNav): View
    {
        $departmentFilterOptions = collect(self::DEPARTMENTS);
        $departmentFilters = [];
        if ($role === 'department_user') {
            $departmentFilterOptions = $departmentFilterOptions
                ->merge($this->roleUsersQuery($role)
                    ->where('account_status', '!=', 'deactivated')
                    ->whereNotNull('department')
                    ->distinct()
                    ->orderBy('department')
                    ->pluck('department'))
                ->filter(fn ($department): bool => filled($department))
                ->unique()
                ->sort()
                ->values();
            $departmentFilters = $request->validate([
                'user_type' => ['nullable', Rule::in(self::DEPARTMENT_USER_TYPES)],
                'department' => ['nullable', Rule::in($departmentFilterOptions->all())],
            ]);
        }

        $users = $this->usersQuery($request, $role, $departmentFilters)
            ->paginate(15)
            ->withQueryString();

        return view('admin.users.index', [
            'users' => $users,
            'role' => $role,
            'title' => $title,
            'activeNav' => $activeNav,
            'deactivationReasons' => self::DEACTIVATION_REASONS,
            'departments' => self::DEPARTMENTS,
            'departmentFilterOptions' => $departmentFilterOptions,
            'departmentUserTypes' => self::DEPARTMENT_USER_TYPES,
        ]);
    }

    private function usersQuery(Request $request, string $role, array $departmentFilters = []): Builder
    {
        return $this->roleUsersQuery($role)
            ->with('assignedRole')
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = $request->string('search')->toString();
                $query->where(function ($query) use ($search) {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('account_id', 'like', "%{$search}%")
                        ->orWhere('employee_id', 'like', "%{$search}%")
                        ->orWhere('username', 'like', "%{$search}%");
                });
            })
            ->when($request->filled('status'), fn ($query) => $query->where('account_status', $request->string('status')))
            ->when($role === 'department_user' && filled($departmentFilters['user_type'] ?? null), function (Builder $query) use ($departmentFilters): void {
                $userType = mb_strtolower($departmentFilters['user_type']);
                if ($userType === 'faculty member') {
                    $query->whereIn(DB::raw('LOWER(user_type)'), ['faculty member', 'faculty']);

                    return;
                }

                $query->whereRaw('LOWER(user_type) = ?', [$userType]);
            })
            ->when($role === 'department_user' && filled($departmentFilters['department'] ?? null), fn (Builder $query) => $query->where('department', $departmentFilters['department']))
            ->when($role !== 'admin', fn ($query) => $query->where('account_status', '!=', 'deactivated'))
            ->latest();
    }

    private function roleUsersQuery(string $role): Builder
    {
        return User::query()
            ->where(function ($query) use ($role): void {
                if ($role === 'admin') {
                    $query->whereHas('assignedRole', fn ($roleQuery) => $roleQuery->where('slug', 'admin'))
                        ->orWhereIn('role', ['admin', 'super_admin']);
                } else {
                    $query->whereHas('assignedRole', fn ($roleQuery) => $roleQuery->where('slug', $role))
                        ->orWhere('role', $role);
                }
            });
    }

    private function validateUser(Request $request, string $role, bool $creating, SystemSettings $systemSettings): array
    {
        if (filled($request->input('email'))) {
            $request->merge([
                'email' => Str::lower(trim((string) $request->input('email'))),
            ]);
        }
        $emailMustBeUnique = function (string $attribute, mixed $value, Closure $fail) use ($request): void {
            if (! is_string($value) || trim($value) === '') {
                return;
            }

            $matchingEmail = User::query()
                ->whereRaw('LOWER(email) = ?', [mb_strtolower(trim($value))]);
            $currentUser = $request->route('user');
            if ($currentUser instanceof User) {
                $matchingEmail->where('id', '!=', $currentUser->getKey());
            }

            if ($matchingEmail->exists()) {
                $fail('This email address is already assigned to another account.');
            }
        };
        $rules = [
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:10'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => [
                $creating ? 'required' : 'nullable',
                'email:rfc',
                'max:255',
                $emailMustBeUnique,
            ],
            'contact_number' => ['nullable', 'string', 'max:18', 'regex:/^(?:09(?:[ -]?\d){9}|\+63 ?9(?:[ -]?\d){9})$/'],
            'address' => ['nullable', 'string', 'max:500'],
            'department' => ['nullable', 'string', 'max:150'],
            'account_status' => [
                $creating ? 'sometimes' : 'required',
                Rule::in($role === 'admin' ? ['active', 'inactive', 'deactivated'] : ['active', 'inactive']),
            ],
        ];

        if (! $creating && $role !== 'admin' && $request->route('user')?->account_status === 'deactivated') {
            $rules['account_status'] = ['required', Rule::in(['deactivated'])];
        }

        if ($creating) {
            $rules['email'][] = 'regex:/^[A-Z0-9._%+-]+@gmail\.com$/i';
        }

        if (in_array($role, ['staff', 'department_user'], true)) {
            $rules['middle_name'] = ['nullable', 'string', 'max:2', 'regex:/^[A-Za-z]\.?$/'];
        }

        if ($role === 'staff') {
            $rules['employee_id'] = [
                'nullable',
                'string',
                'max:255',
                function (string $attribute, mixed $value, Closure $fail) use ($request, $creating): void {
                    if (! is_string($value) || trim($value) === '') {
                        return;
                    }

                    $identifierValue = trim($value);
                    $currentUser = $request->route('user');
                    $currentIdentifier = $currentUser?->employee_id ?: $currentUser?->account_id;
                    $isUnchangedLegacyIdentifier = ! $creating
                        && $currentIdentifier !== null
                        && mb_strtolower($identifierValue) === mb_strtolower($currentIdentifier)
                        && ! preg_match('/^STF\d{4}-/i', $identifierValue);
                    if (! preg_match('/^STF\d{4}-\d{2}$/i', $identifierValue) && ! $isUnchangedLegacyIdentifier) {
                        $fail('Use the STFYYYY-## format with exactly two digits after the hyphen (for example, STF2026-05).');

                        return;
                    }

                    $identifier = mb_strtolower($identifierValue);
                    $existingAccount = User::query()
                        ->where(function ($query) use ($identifier): void {
                            $query->whereRaw('LOWER(employee_id) = ?', [$identifier])
                                ->orWhereRaw('LOWER(account_id) = ?', [$identifier])
                                ->orWhereRaw('LOWER(username) = ?', [$identifier]);
                        });
                    $currentUserId = $creating ? null : $request->route('user')?->id;
                    if ($currentUserId !== null) {
                        $existingAccount->where('id', '!=', $currentUserId);
                    }

                    if ($existingAccount->exists()) {
                        $fail('This staff ID already has an account.');
                    }
                },
            ];
            if (! $creating) {
                $rules['position'] = ['nullable', 'string', 'max:150'];
            }
        }
        if ($creating) {
            $rules['password'] = ['required', 'string', 'confirmed', $systemSettings->passwordRule()];
        }
        if ($role === 'department_user') {
            if ($creating) {
                $rules['employee_id'] = [
                    'nullable',
                    'string',
                    'max:10',
                    'regex:/^DEP\d{4}-\d{2}$/i',
                    function (string $attribute, mixed $value, Closure $fail): void {
                        if (! is_string($value) || trim($value) === '') {
                            return;
                        }

                        $identifier = mb_strtolower(trim($value));
                        $exists = User::query()
                            ->where(function (Builder $query) use ($identifier): void {
                                $query->whereRaw('LOWER(account_id) = ?', [$identifier])
                                    ->orWhereRaw('LOWER(employee_id) = ?', [$identifier])
                                    ->orWhereRaw('LOWER(username) = ?', [$identifier]);
                            })
                            ->exists();
                        if ($exists) {
                            $fail('This Dep ID already has an account.');
                        }
                    },
                ];
                $rules['user_type'] = ['required', Rule::in(self::DEPARTMENT_USER_TYPES)];
                $rules['department'] = ['required', Rule::in(self::DEPARTMENTS)];
            } else {
                $rules['employee_id'] = [
                    'sometimes',
                    'nullable',
                    'string',
                    'max:255',
                    function (string $attribute, mixed $value, Closure $fail) use ($request): void {
                        if (! is_string($value) || trim($value) === '') {
                            return;
                        }

                        $identifierValue = trim($value);
                        $currentUser = $request->route('user');
                        $currentIdentifier = $currentUser?->employee_id ?: $currentUser?->account_id;
                        $isUnchangedLegacyIdentifier = $currentIdentifier !== null
                            && strcasecmp($identifierValue, $currentIdentifier) === 0
                            && ! preg_match('/^DEP\d{4}-\d{2}$/i', $identifierValue);
                        if (! preg_match('/^DEP\d{4}-\d{2}$/i', $identifierValue) && ! $isUnchangedLegacyIdentifier) {
                            $fail('Use the DEPYYYY-## format with exactly two digits after the hyphen (for example, DEP2026-03).');

                            return;
                        }

                        $identifier = mb_strtolower($identifierValue);
                        $existingAccount = User::query()
                            ->where(function (Builder $query) use ($identifier): void {
                                $query->whereRaw('LOWER(account_id) = ?', [$identifier])
                                    ->orWhereRaw('LOWER(employee_id) = ?', [$identifier])
                                    ->orWhereRaw('LOWER(username) = ?', [$identifier]);
                            })
                            ->where('id', '!=', $currentUser->id);
                        if ($existingAccount->exists()) {
                            $fail('This Dep ID already has an account.');
                        }
                    },
                ];
                $rules['department'] = ['required', 'string', 'max:150'];
                $rules['user_type'] = ['sometimes', 'nullable', Rule::in(self::DEPARTMENT_USER_TYPES)];
            }
        }

        $validated = $request->validate($rules, [
            'contact_number.regex' => 'Use 09 followed by 9 digits, or the +63 9XX XXX XXXX format.',
            'middle_name.regex' => 'Middle Initial must be one letter, with or without a period (for example, N.).',
            'employee_id.max' => 'Use the DEPYYYY-## format with exactly two digits after the hyphen (for example, DEP2026-03).',
            'employee_id.regex' => 'Use the DEPYYYY-## format with exactly two digits after the hyphen (for example, DEP2026-03).',
        ]);
        if (in_array($role, ['staff', 'department_user'], true) && filled($validated['middle_name'] ?? null)) {
            $validated['middle_name'] = mb_strtoupper($validated['middle_name'][0]).'.';
        }

        return $validated;
    }

    private function generateAccountId(string $role): string
    {
        $prefix = match ($role) {
            'admin' => 'ADM',
            'staff' => 'STF',
            default => 'DEP',
        };
        $year = date('Y');

        if (in_array($role, ['staff', 'department_user'], true)) {
            $idPrefix = $role === 'staff' ? 'STF' : 'DEP';
            $candidateIds = array_map(
                fn (int $sequence): string => sprintf('%s%s-%02d', $idPrefix, $year, $sequence),
                range(1, 99),
            );
            $normalizedCandidateIds = array_map('mb_strtolower', $candidateIds);
            $existingIds = User::query()
                ->where(function (Builder $query) use ($normalizedCandidateIds): void {
                    $query->whereIn(DB::raw('LOWER(account_id)'), $normalizedCandidateIds)
                        ->orWhereIn(DB::raw('LOWER(employee_id)'), $normalizedCandidateIds)
                        ->orWhereIn(DB::raw('LOWER(username)'), $normalizedCandidateIds);
                })
                ->get(['account_id', 'employee_id', 'username'])
                ->flatMap(fn (User $user): array => [
                    mb_strtolower((string) $user->account_id),
                    mb_strtolower((string) $user->employee_id),
                    mb_strtolower((string) $user->username),
                ])
                ->filter()
                ->unique()
                ->all();

            foreach ($candidateIds as $candidateId) {
                if (! in_array(mb_strtolower($candidateId), $existingIds, true)) {
                    return $candidateId;
                }
            }

            throw ValidationException::withMessages([
                'employee_id' => $role === 'staff'
                    ? 'No two-digit staff ID remains for the current year. Contact the administrator.'
                    : 'No two-digit Dep ID remains for the current year. Contact the administrator.',
            ]);
        }

        $count = User::where('account_id', 'like', "{$prefix}{$year}-%")->count();

        do {
            $count++;
            $accountId = sprintf('%s%s-%02d', $prefix, $year, $count);
        } while (User::query()
            ->where('account_id', $accountId)
            ->orWhere('employee_id', $accountId)
            ->orWhere('username', $accountId)
            ->exists());

        return $accountId;
    }

    private function generateTemporaryPassword(): string
    {
        return Str::password(16);
    }

    private function logActivity(Request $request, string $action, string $description, User $relatedUser): void
    {
        $actor = $request->user();
        ActivityLog::create([
            'user_id' => $actor?->id,
            'user_name' => $actor?->name ?? 'System',
            'role' => $actor?->role ?? 'system',
            'action' => $action,
            'description' => $description,
            'related_type' => User::class,
            'related_id' => $relatedUser->id,
            'department' => $actor?->department,
            'ip_address' => $request->ip(),
        ]);
    }
}
