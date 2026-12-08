@extends('auth.layout')

@section('title', 'Set your password')

@section('content')
    <header class="form-heading">
        <h2>Verify your email and set a password</h2>
        <p>Choose a password to finish setting up your roster account.</p>
    </header>

    <form method="POST" action="{{ $verificationUrl }}" class="auth-form">
        @csrf

        <div class="field">
            <label for="password">Create Password</label>
            <input id="password" name="password" type="password" autocomplete="new-password" minlength="8" required
                   class="@error('password') is-invalid @enderror" aria-describedby="@error('password') password-error @enderror">
            @error('password')
                <p class="field-error" id="password-error">{{ $message }}</p>
            @enderror
            <p class="field-hint">Use at least 8 characters with uppercase and lowercase letters, a number, and a symbol.</p>
        </div>

        <div class="field">
            <label for="password_confirmation">Confirm Password</label>
            <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="8" required>
        </div>

        <button class="submit-button" type="submit">Verify Email and Finish</button>
    </form>
@endsection
