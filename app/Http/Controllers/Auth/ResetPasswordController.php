<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\AccountActivityLogger;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

class ResetPasswordController extends Controller
{
    private const VERIFIED_CODE_LIFETIME_MINUTES = 10;

    public function create(Request $request): View|RedirectResponse
    {
        $email = $request->session()->get('password_reset_verified_email');
        $verifiedAt = $request->session()->get('password_reset_verified_at');
        if (
            ! is_string($email)
            || ! is_int($verifiedAt)
            || now()->greaterThan(Carbon::createFromTimestamp($verifiedAt)->addMinutes(self::VERIFIED_CODE_LIFETIME_MINUTES))
        ) {
            $request->session()->forget(['password_reset_verified_email', 'password_reset_verified_at']);

            return redirect()->route('password.request')
                ->withErrors(['email' => 'Verify a new email code before resetting your password.']);
        }

        return view('auth.reset-password', ['email' => $email]);
    }

    public function store(Request $request, AccountActivityLogger $activityLogger): RedirectResponse
    {
        $credentials = $request->validate([
            'password' => ['required', 'confirmed', PasswordRule::defaults()],
        ]);
        $email = $request->session()->get('password_reset_verified_email');
        $verifiedAt = $request->session()->get('password_reset_verified_at');
        if (
            ! is_string($email)
            || ! is_int($verifiedAt)
            || now()->greaterThan(Carbon::createFromTimestamp($verifiedAt)->addMinutes(self::VERIFIED_CODE_LIFETIME_MINUTES))
        ) {
            $request->session()->forget(['password_reset_verified_email', 'password_reset_verified_at']);

            return redirect()->route('password.request')
                ->withErrors(['email' => 'Verify a new email code before resetting your password.']);
        }

        $user = User::query()->whereRaw('LOWER(email) = ?', [mb_strtolower($email)])->first();
        if ($user === null) {
            $request->session()->forget(['password_reset_verified_email', 'password_reset_verified_at']);

            return redirect()->route('password.request')
                ->withErrors(['email' => 'The account email is no longer available.']);
        }

        DB::transaction(function () use ($credentials, $user): void {
            $user->forceFill([
                'password' => $credentials['password'],
                'must_change_password' => false,
            ])->setRememberToken(Str::random(60));
            $user->save();

            event(new PasswordReset($user));
        });
        $activityLogger->record($request, $user, 'Password Changed', 'Reset the account password.');

        $request->session()->forget(['password_reset_verified_email', 'password_reset_verified_at']);

        return redirect()->route('login')->with('status', __('passwords.reset'));
    }
}
