@extends('auth.layout')

@section('title', 'Sign up')

@section('content')
    <header class="form-heading">
        <h2>Create your account</h2>
        <p>Verify the ID number listed in your EVENTORA roster, then create your password. No email link is needed.</p>
    </header>

    @if (session('status'))
        <div class="alert alert-success" role="status">{{ session('status') }}</div>
    @endif

    <form method="POST" action="{{ route('registration.store') }}" class="auth-form"
          data-registration-form data-check-url="{{ route('registration.check') }}">
        @csrf

        <div class="field" data-registration-id-step @if($errors->has('password')) hidden @endif>
            <label for="employee_id">Account ID</label>
            <input id="employee_id" name="employee_id" type="text" value="{{ old('employee_id') }}" autocomplete="username" required
                   class="@error('employee_id') is-invalid @enderror" aria-describedby="@error('employee_id') employee-id-error @enderror">
            @error('employee_id')
                <p class="field-error" id="employee-id-error">{{ $message }}</p>
            @enderror
        </div>

        <div class="field" data-registration-password-step @unless($errors->has('password')) hidden @endunless>
            @if($errors->has('password'))
                <p class="registration-verified-id">ID verified: <strong>{{ old('employee_id') }}</strong></p>
            @else
                <p class="registration-verified-id" data-registration-verified-id hidden></p>
            @endif

            <label for="registration_password">Create Password</label>
            <div class="password-input">
                <input id="registration_password" name="password" type="password" autocomplete="new-password" minlength="8" required
                       @unless($errors->has('password')) disabled @endunless
                       data-password-strength-input="registration-password-strength"
                       aria-describedby="registration-password-help @error('password') registration-password-error @enderror">
                <button class="password-toggle" type="button" data-password-toggle="registration_password" aria-label="Show password" aria-pressed="false">
                    <svg class="eye-icon" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M2.5 12s3.4-6 9.5-6 9.5 6 9.5 6-3.4 6-9.5 6-9.5-6-9.5-6Z" stroke="currentColor" stroke-width="1.7"/>
                        <circle cx="12" cy="12" r="2.7" stroke="currentColor" stroke-width="1.7"/>
                    </svg>
                </button>
            </div>
            <div class="password-strength" id="registration-password-strength" data-password-strength-indicator aria-live="polite">
                <span data-password-strength-label>Password strength: —</span>
                <span class="password-strength-meter" aria-hidden="true"><span data-password-strength-meter></span></span>
            </div>
            <p class="field-hint" id="registration-password-help">Use 8+ characters with uppercase and lowercase letters, a number, and a symbol.</p>
            @error('password')
                <p class="field-error" id="registration-password-error">{{ $message }}</p>
            @enderror
        </div>

        <div class="field" data-registration-password-step @unless($errors->has('password')) hidden @endunless>
            <label for="registration_password_confirmation">Confirm Password</label>
            <div class="password-input">
                <input id="registration_password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="8" required
                       @unless($errors->has('password')) disabled @endunless>
                <button class="password-toggle" type="button" data-password-toggle="registration_password_confirmation" aria-label="Show password" aria-pressed="false">
                    <svg class="eye-icon" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M2.5 12s3.4-6 9.5-6 9.5 6 9.5 6-3.4 6-9.5 6-9.5-6-9.5-6Z" stroke="currentColor" stroke-width="1.7"/>
                        <circle cx="12" cy="12" r="2.7" stroke="currentColor" stroke-width="1.7"/>
                    </svg>
                </button>
            </div>
        </div>

        <div class="field-error" data-registration-error role="alert" hidden></div>
        <button class="submit-button" type="button" data-registration-check @if($errors->has('password')) hidden @endif>Verify ID and Continue</button>
        <button class="submit-button" type="submit" data-registration-submit @unless($errors->has('password')) hidden @endunless>Finish Account Setup</button>
        <button class="auth-switch registration-change-id" type="button" data-registration-change-id @unless($errors->has('password')) hidden @endunless>Use a different ID</button>
    </form>

    <p class="auth-switch">Already registered? <a href="{{ route('login') }}">Sign in</a></p>
@endsection
