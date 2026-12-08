<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\PasswordResetCodeNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class ForgotPasswordController extends Controller
{
    private const CODE_LIFETIME_MINUTES = 10;

    private const MAX_CODE_ATTEMPTS = 5;

    private const RESEND_COOLDOWN_SECONDS = 60;

    public function create(): View
    {
        return view('auth.forgot-password');
    }

    public function verifyForm(Request $request): View|RedirectResponse
    {
        $email = $request->session()->get('password_reset_code_email');

        if (! is_string($email)) {
            return redirect()->route('password.request');
        }

        return view('auth.verify-password-code', ['email' => $email]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
        ]);
        $email = mb_strtolower(trim($validated['email']));
        $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();

        if ($user === null) {
            return back()
                ->withInput(['email' => $email])
                ->withErrors(['email' => "We can't find a user with that email address."]);
        }

        $existingCode = DB::table('password_reset_codes')->where('email', $email)->first();
        $cooldownSecondsRemaining = $existingCode === null
            ? 0
            : Carbon::parse($existingCode->created_at)->getTimestamp()
                + self::RESEND_COOLDOWN_SECONDS
                - now()->getTimestamp();

        if ($cooldownSecondsRemaining > 0) {
            $timeUnit = $cooldownSecondsRemaining === 1 ? 'second' : 'seconds';

            return back()
                ->withInput(['email' => $email])
                ->withErrors(['email' => "Please wait {$cooldownSecondsRemaining} {$timeUnit} before requesting another code."]);
        }

        $code = str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
        $now = now();

        try {
            DB::transaction(function () use ($code, $email, $now, $user): void {
                DB::table('password_reset_codes')->updateOrInsert(
                    ['email' => $email],
                    [
                        'code_hash' => Hash::make($code),
                        'expires_at' => $now->copy()->addMinutes(self::CODE_LIFETIME_MINUTES),
                        'attempts' => 0,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ],
                );

                $user->notify(new PasswordResetCodeNotification($code));
            });
        } catch (TransportExceptionInterface $exception) {
            Log::error('Password reset email delivery failed.', [
                'exception' => $exception::class,
            ]);

            return back()
                ->withInput(['email' => $email])
                ->withErrors(['email' => 'We could not send the verification code. Check the email service settings or try again later.']);
        }

        $request->session()->put('password_reset_code_email', $email);

        return redirect()->route('password.code')
            ->with('status', 'A 4-digit verification code was sent to your email address.');
    }

    public function verifyCode(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'regex:/^\d{4}$/'],
        ]);
        $email = $request->session()->get('password_reset_code_email');

        if (! is_string($email)) {
            return redirect()->route('password.request')
                ->withErrors(['email' => 'Request a new verification code to continue.']);
        }

        $result = DB::transaction(function () use ($email, $validated): string {
            $resetCode = DB::table('password_reset_codes')
                ->where('email', $email)
                ->lockForUpdate()
                ->first();

            if ($resetCode === null || now()->greaterThan($resetCode->expires_at)) {
                DB::table('password_reset_codes')->where('email', $email)->delete();

                return 'expired';
            }

            if ($resetCode->attempts >= self::MAX_CODE_ATTEMPTS) {
                return 'locked';
            }

            if (! Hash::check($validated['code'], $resetCode->code_hash)) {
                DB::table('password_reset_codes')
                    ->where('email', $email)
                    ->increment('attempts');

                return 'invalid';
            }

            DB::table('password_reset_codes')->where('email', $email)->delete();

            return 'verified';
        });

        if ($result !== 'verified') {
            $message = match ($result) {
                'locked' => 'Too many incorrect codes. Request a new code to try again.',
                'expired' => 'Your verification code expired. Request a new code to continue.',
                default => 'That verification code is incorrect.',
            };

            if ($result === 'locked' || $result === 'expired') {
                $request->session()->forget('password_reset_code_email');
            }

            return back()->withErrors(['code' => $message]);
        }

        $request->session()->put([
            'password_reset_verified_email' => $email,
            'password_reset_verified_at' => now()->timestamp,
        ]);
        $request->session()->forget('password_reset_code_email');

        return redirect()->route('password.reset');
    }
}
