<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AccountRegistrationToken;
use App\Models\User;
use App\Support\SystemSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class RegistrationController extends Controller
{
    public function create(): View
    {
        return view('auth.register');
    }

    public function check(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_id' => ['required', 'string', 'max:255'],
        ]);

        $user = $this->rosterAccount($validated['employee_id']);
        $eligibilityError = $this->registrationEligibilityError($user);

        if ($eligibilityError !== null) {
            return response()->json([
                'message' => $eligibilityError,
            ], 422);
        }

        return response()->json(['message' => 'ID verified. You can now set your password.']);
    }

    public function store(Request $request, SystemSettings $systemSettings): RedirectResponse
    {
        $validated = $request->validate([
            'employee_id' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'confirmed', $systemSettings->passwordRule()],
        ]);

        $eligibilityError = DB::transaction(function () use ($validated): ?string {
            $user = $this->rosterAccount($validated['employee_id'], true);
            $eligibilityError = $this->registrationEligibilityError($user);

            if ($eligibilityError !== null) {
                return $eligibilityError;
            }

            if ($user === null) {
                return 'No roster account matches this ID number. Check it or contact the administrator.';
            }

            $user->forceFill([
                'password' => Hash::make($validated['password']),
                'registration_eligible' => false,
                'must_change_password' => false,
                'temp_password_issued_at' => null,
            ])->save();

            AccountRegistrationToken::query()->where('user_id', $user->id)->delete();

            return null;
        });

        if ($eligibilityError !== null) {
            return back()
                ->withErrors(['employee_id' => $eligibilityError])
                ->withInput(['employee_id' => $validated['employee_id']]);
        }

        return redirect()->route('login')
            ->with('status', 'Account setup is complete. You can now sign in with your Account ID and password.');
    }

    public function verify(Request $request, User $user, string $token, SystemSettings $systemSettings): View|RedirectResponse
    {
        if ($this->pendingRegistration($user, $token) === null) {
            return redirect()->route('login')
                ->with('status', 'This verification link is invalid or has expired. Please start sign-up again.');
        }

        if ($request->isMethod('get')) {
            return view('auth.complete-registration', [
                'verificationUrl' => $request->fullUrl(),
            ]);
        }

        $validated = $request->validate([
            'password' => ['required', 'string', 'confirmed', $systemSettings->passwordRule()],
        ]);

        $activated = DB::transaction(function () use ($user, $token, $validated): bool {
            $registration = AccountRegistrationToken::query()
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            if ($registration === null
                || $registration->expires_at->isPast()
                || ! hash_equals($registration->token_hash, hash('sha256', $token))) {
                return false;
            }

            $account = User::query()->lockForUpdate()->find($user->id);
            if ($account === null
                || ! $account->registration_eligible
                || $account->account_status !== 'active'
                || $account->status !== 'active'
                || mb_strtolower($account->email) !== $registration->email
                || ! in_array($account->role, ['staff', 'department_user'], true)) {
                $registration->delete();

                return false;
            }

            $account->forceFill([
                'password' => Hash::make($validated['password']),
                'email_verified_at' => now(),
                'registration_eligible' => false,
                'must_change_password' => false,
                'temp_password_issued_at' => null,
            ])->save();
            $registration->delete();

            return true;
        });

        return redirect()->route('login')->with(
            'status',
            $activated
                ? 'Your email is verified and your account is ready. You can now sign in.'
                : 'This verification link is invalid or has expired. Please start sign-up again.',
        );
    }

    private function pendingRegistration(User $user, string $token): ?AccountRegistrationToken
    {
        $registration = AccountRegistrationToken::query()
            ->where('user_id', $user->id)
            ->first();

        if ($registration === null
            || $registration->expires_at->isPast()
            || ! hash_equals($registration->token_hash, hash('sha256', $token))) {
            return null;
        }

        if (! $user->registration_eligible
            || $user->account_status !== 'active'
            || $user->status !== 'active'
            || mb_strtolower($user->email) !== $registration->email
            || ! in_array($user->role, ['staff', 'department_user'], true)) {
            $registration->delete();

            return null;
        }

        return $registration;
    }

    private function rosterAccount(string $employeeId, bool $lockForUpdate = false): ?User
    {
        $normalizedId = mb_strtolower(trim($employeeId));
        $query = User::query()
            ->where(function ($query) use ($normalizedId): void {
                $query->whereRaw('LOWER(employee_id) = ?', [$normalizedId])
                    ->orWhereRaw('LOWER(account_id) = ?', [$normalizedId])
                    ->orWhereRaw('LOWER(username) = ?', [$normalizedId]);
            })
            ->whereIn('role', ['staff', 'department_user']);

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        return $query->first();
    }

    private function registrationEligibilityError(?User $user): ?string
    {
        if ($user === null) {
            return 'No roster account matches this ID number. Check it or contact the administrator.';
        }

        if ($user->account_status === 'deactivated' || $user->status === 'deactivated') {
            return 'This account has been deactivated. Please contact the administrator.';
        }

        if (! $user->registration_eligible) {
            return 'This account is already registered. Please sign in or contact the administrator.';
        }

        if ($user->account_status !== 'active' || $user->status !== 'active') {
            return 'This account is inactive and cannot be registered. Please contact the administrator.';
        }

        return null;
    }
}
