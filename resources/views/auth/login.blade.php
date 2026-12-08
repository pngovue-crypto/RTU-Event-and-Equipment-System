@extends('auth.layout')

@section('title', 'Sign in')

@section('content')
    <header class="form-heading">
        <h2>Welcome Back!</h2>
        <p>Sign in to your EVENTORA account to continue.</p>
    </header>

    @if (session('status'))
        <div class="alert alert-success" role="status">{{ session('status') }}</div>
    @endif

    <form method="POST" action="{{ route('login.store') }}" class="auth-form">
        @csrf

        <div class="field">
            <label for="username">Account ID</label>
            <input id="username" name="username" type="text" value="{{ old('username') }}" autocomplete="username" required autofocus
                   class="@error('username') is-invalid @enderror" aria-describedby="@error('username') username-error @enderror">
            @error('username')
                <p class="field-error" id="username-error">{{ $message }}</p>
            @enderror
        </div>

        <div class="field">
            <label for="password">Password</label>
            <div class="password-input">
                <input id="password" name="password" type="password" autocomplete="current-password" required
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

        <div class="form-options">
            <a href="{{ route('password.request') }}">Forgot Password?</a>
        </div>

        <button class="submit-button" type="submit">Sign In</button>
    </form>

    <p class="auth-switch">Don't have an account? <a href="{{ route('registration.create') }}">Sign up</a></p>
@endsection
