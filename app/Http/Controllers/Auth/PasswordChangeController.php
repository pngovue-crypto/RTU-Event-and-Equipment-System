<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\AccountActivityLogger;
use App\Support\SystemSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class PasswordChangeController extends Controller
{
    public function create(): View
    {
        return view('auth.change-password');
    }

    public function update(Request $request, AccountActivityLogger $activityLogger, SystemSettings $systemSettings): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', $systemSettings->passwordRule()],
        ]);

        $isRequiredPasswordChange = $request->user()->must_change_password;
        $request->user()->update([
            'password' => Hash::make($validated['password']),
            'must_change_password' => false,
        ]);
        $activityLogger->record($request, $request->user(), 'Password Changed', 'Changed the account password.');

        if (! $isRequiredPasswordChange) {
            return redirect()->route('profile.settings')
                ->with('toast', 'Password changed successfully.')
                ->with('open_login_sessions', true);
        }

        return redirect()->route(match ($request->user()->role) {
            'super_admin', 'admin' => 'admin.dashboard',
            'staff' => 'staff.dashboard',
            default => 'department.dashboard',
        })->with('status', 'Password changed successfully.');
    }
}
