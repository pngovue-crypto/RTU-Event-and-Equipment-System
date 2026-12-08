@extends('auth.layout')

@section('title', 'Verify email code')

@section('content')
    <header class="form-heading">
        <a class="auth-back-button" href="{{ route('password.request') }}" aria-label="Back to email entry" title="Back to email entry">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>
        </a>
        <h2>Check Your Email</h2>
        <p>Enter the 4-digit code sent to <strong>{{ $email }}</strong>.</p>
    </header>

    @if (session('status'))
        <div class="alert alert-success" role="status">{{ session('status') }}</div>
    @endif

    <form method="POST" action="{{ route('password.code.verify') }}" class="auth-form">
        @csrf
        <div class="field verification-code-field" data-code-form>
            <span class="verification-code-label" id="code-label">Verification code</span>
            <div class="verification-code-boxes @if($errors->has('code')) has-error @endif" role="group" aria-labelledby="code-label" data-code-boxes>
                @for($digit = 1; $digit <= 4; $digit++)
                    <input class="verification-code-digit" id="code-digit-{{ $digit }}" type="text" inputmode="numeric" pattern="[0-9]*" maxlength="4"
                           autocomplete="{{ $digit === 1 ? 'one-time-code' : 'off' }}" aria-label="Digit {{ $digit }} of 4"
                           aria-describedby="code-error" data-code-digit @if($digit === 1) autofocus @endif>
                @endfor
            </div>
            <input id="code" name="code" type="hidden" value="" data-code-value>
            <p class="field-error" id="code-error" data-code-error role="alert" @if(!$errors->has('code')) hidden @endif>
                @error('code'){{ $message }}@enderror
            </p>
        </div>
        <button class="submit-button" type="submit">Verify Code</button>
    </form>

    <form method="POST" action="{{ route('password.email') }}" class="auth-resend-form">
        @csrf
        <input type="hidden" name="email" value="{{ $email }}">
        <button type="submit">Send a new code</button>
    </form>
@endsection
