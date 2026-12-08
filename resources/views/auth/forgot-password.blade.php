@extends('auth.layout')

@section('title', 'Forgot password')

@section('content')
    <header class="form-heading">
        <a class="auth-back-button" href="{{ route('login') }}" aria-label="Back to sign in" title="Back to sign in">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>
        </a>
        <h2>Forgot Password?</h2>
        <p>Enter your registered Gmail address and we’ll send you a 4-digit verification code.</p>
    </header>

    @if (session('status'))
        <div class="alert alert-success" role="status">{{ session('status') }}</div>
    @endif

    <form method="POST" action="{{ route('password.email') }}" class="auth-form">
        @csrf

        <div class="field">
            <label for="email">Email address</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" required autofocus
                   class="@error('email') is-invalid @enderror" aria-describedby="@error('email') email-error @enderror">
            @error('email')
                <p class="field-error" id="email-error">{{ $message }}</p>
            @enderror
        </div>

        <button class="submit-button" type="submit">Send Verification Code</button>
    </form>

    <p class="recovery-note">The code expires after 10 minutes and can only be used once.</p>
@endsection
