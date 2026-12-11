<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\AccountActivityLogger;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function show(): View
    {
        return view('auth.login');
    }

    public function start(Request $request, AccountActivityLogger $activityLogger): RedirectResponse
    {
        if (Auth::check()) {
            $this->recordLogout($request, $activityLogger);
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return redirect()->route('login');
    }

    public function store(Request $request, AccountActivityLogger $activityLogger): RedirectResponse
    {
        $credentials = $request->validate([
            'username' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        $username = mb_strtolower(trim($credentials['username']));

        try {
            $user = User::query()
                ->where(function ($query) use ($username): void {
                    $query->whereRaw('LOWER(username) = ?', [$username])
                        ->orWhereRaw('LOWER(account_id) = ?', [$username]);
                })
                ->first();
        } catch (QueryException $exception) {
            report($exception);
            abort(503, 'Authentication is temporarily unavailable. Please try again later.');
        }

        if ($user === null || ! Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages([
                'username' => __('auth.failed'),
            ]);
        }

        if ($user->account_status === 'deactivated') {
            throw ValidationException::withMessages([
                'username' => 'Your account has been deactivated. Please contact the administrator.',
            ]);
        }

        if ($user->account_status === 'inactive' && $user->auto_inactive_at !== null) {
            $user->forceFill([
                'account_status' => 'active',
                'status' => 'active',
                'auto_inactive_at' => null,
            ])->save();
        }

        if ($user->status !== 'active' || $user->account_status !== 'active') {
            throw ValidationException::withMessages([
                'username' => __('auth.failed'),
            ]);
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();
        $user->forceFill([
            'last_login_at' => now(),
            'last_activity_at' => now(),
        ])->save();
        if (in_array($user->role, ['super_admin', 'admin', 'staff', 'department_user'], true)) {
            $activityLogger->record($request, $user, 'Login', 'User signed in.');
        }

        if ($user->must_change_password) {
            return redirect()->route('password.change');
        }

        $roleRedirect = $user->hasRole('admin')
            ? route('admin.dashboard')
            : ($user->hasRole('staff') ? route('staff.dashboard') : route('department.dashboard'));

        return redirect()->intended($roleRedirect);
    }

    public function destroy(Request $request, AccountActivityLogger $activityLogger): RedirectResponse
    {
        $this->recordLogout($request, $activityLogger);

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    private function recordLogout(Request $request, AccountActivityLogger $activityLogger): void
    {
        $user = $request->user();
        if ($user instanceof User && in_array($user->role, ['super_admin', 'admin', 'staff', 'department_user'], true)) {
            $activityLogger->record($request, $user, 'Logout', 'User signed out.');
        }
    }
}
