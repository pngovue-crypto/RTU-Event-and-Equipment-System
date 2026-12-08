@extends('auth.layout')

@section('title', 'Reset password')

@section('content')
    <header class="form-heading">
        <h2>Reset Password</h2>
        <p>Choose a new password for {{ $email }}.</p>
    </header>

    <form method="POST" action="{{ route('password.update') }}" class="auth-form">
        @csrf
        <div class="field">
            <label for="password">New password</label>
            <div class="password-input">
                <input id="password" name="password" type="password" autocomplete="new-password" required autofocus
                       class="@error('password') is-invalid @enderror" aria-describedby="@error('password') password-error @enderror">
                <button class="password-toggle" type="button" data-password-toggle="password" aria-label="Show password" aria-pressed="false">
                    <svg class="eye-icon" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M2.5 12s3.4-6 9.5-6 9.5 6 9.5 6-3.4 6-9.5 6-9.5-6-9.5-6Z" stroke="currentColor" stroke-width="1.7"/>
                        <circle cx="12" cy="12" r="2.8" stroke="currentColor" stroke-width="1.7"/>
                    </svg>
                </button>
            </div>
            @error('password')
                <p class="field-error" id="password-error">{{ $message }}</p>
            @enderror
        </div>

        <div class="field">
            <label for="password_confirmation">Confirm new password</label>
            <div class="password-input">
                <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
                <button class="password-toggle" type="button" data-password-toggle="password_confirmation" aria-label="Show password" aria-pressed="false">
                    <svg class="eye-icon" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M2.5 12s3.4-6 9.5-6 9.5 6 9.5 6-3.4 6-9.5 6-9.5-6-9.5-6Z" stroke="currentColor" stroke-width="1.7"/>
                        <circle cx="12" cy="12" r="2.8" stroke="currentColor" stroke-width="1.7"/>
                    </svg>
                </button>
            </div>
        </div>

        <button class="submit-button" type="submit">Reset Password</button>
    </form>

    <p class="back-link"><a href="{{ route('login') }}">← Back to Sign In</a></p>
@endsection
