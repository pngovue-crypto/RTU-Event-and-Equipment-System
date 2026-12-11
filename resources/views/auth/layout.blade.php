<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0d3d80">
    <title>@yield('title', 'Sign in') · {{ $systemSettings['general']['system_name'] }}</title>
    <link rel="stylesheet" href="{{ asset('css/auth.css') }}">
    <link rel="stylesheet" href="{{ asset('css/theme.css') }}">
</head>
<body data-app-theme="{{ $activeTheme }}" style="--system-primary: {{ $systemSettings['appearance']['primary_color'] }}; --system-secondary: {{ $systemSettings['appearance']['secondary_color'] }}">
    <main class="auth-page">
        <div class="auth-shell">
            <section class="brand-panel" aria-label="EVENTORA information">
                <div class="brand-content">
                    <a class="brand" href="{{ route('login') }}" aria-label="EVENTORA home">
                        <span class="brand-logo">
                            @if ($systemSettings['appearance']['logo_path'])
                                <img src="{{ asset('storage/'.$systemSettings['appearance']['logo_path']) }}" alt="{{ $systemSettings['general']['institution_name'] }} logo">
                            @else
                                <img src="{{ asset('images/rtu-logo.png') }}" alt="Rizal Technological University seal">
                            @endif
                        </span>
                        <span class="brand-name">
                            @if (strtoupper($systemSettings['general']['system_name']) === 'EVENTORA')
                                EVENT<span>ORA</span>
                            @else
                                {{ $systemSettings['general']['system_name'] }}
                            @endif
                        </span>
                    </a>

                    <div class="brand-message">
                        <h1>Plan. Schedule.<br>Reserve. Track.</h1>
                        <p>{{ $systemSettings['appearance']['login_branding'] }}</p>
                    </div>
                    <div class="login-illustration" data-login-illustration aria-hidden="true">
                        <svg viewBox="0 0 520 240" role="presentation">
                            <g class="login-mascot login-mascot-purple">
                                <rect x="116" y="-40" width="142" height="272" rx="7" />
                                <circle class="login-eye-white" cx="158" cy="2" r="10" /><circle class="login-eye-pupil" cx="158" cy="2" r="4" data-login-pupil />
                                <circle class="login-eye-white" cx="210" cy="2" r="10" /><circle class="login-eye-pupil" cx="210" cy="2" r="4" data-login-pupil />
                                <path class="login-eye-closed" d="M149 5q9 6 18 0m34 0q9 6 18 0" />
                                <path class="login-mascot-mouth" d="M168 99h32" />
                            </g>
                            <g class="login-mascot login-mascot-charcoal">
                                <rect x="246" y="94" width="134" height="138" rx="5" />
                                <circle class="login-eye-white" cx="281" cy="126" r="12" /><circle class="login-eye-pupil" cx="281" cy="126" r="4.5" data-login-pupil />
                                <circle class="login-eye-white" cx="328" cy="126" r="12" /><circle class="login-eye-pupil" cx="328" cy="126" r="4.5" data-login-pupil />
                                <path class="login-eye-closed" d="M271 129q10 7 20 0m27 0q10 7 20 0" />
                                <path class="login-mascot-mouth" d="M290 158h28" />
                            </g>
                            <g class="login-mascot login-mascot-orange">
                                <path d="M28 232v-66a132 132 0 0 1 264 0v66Z" />
                                <circle class="login-eye-white" cx="103" cy="173" r="12" /><circle class="login-eye-pupil" cx="103" cy="173" r="4.5" data-login-pupil />
                                <circle class="login-eye-white" cx="181" cy="173" r="12" /><circle class="login-eye-pupil" cx="181" cy="173" r="4.5" data-login-pupil />
                                <path class="login-eye-closed" d="M93 176q10 7 20 0m58 0q10 7 20 0" />
                                <path class="login-mascot-mouth" d="M123 203q19 16 38 0" />
                            </g>
                            <g class="login-mascot login-mascot-yellow">
                                <path d="M365 232V140a69 69 0 0 1 138 0v92Z" />
                                <circle class="login-eye-white" cx="406" cy="155" r="11" /><circle class="login-eye-pupil" cx="406" cy="155" r="4" data-login-pupil />
                                <circle class="login-eye-white" cx="451" cy="155" r="11" /><circle class="login-eye-pupil" cx="451" cy="155" r="4" data-login-pupil />
                                <path class="login-eye-closed" d="M397 158q9 6 18 0m27 0q9 6 18 0" />
                                <path class="login-mascot-mouth" d="M412 183h34" />
                            </g>
                            <path class="login-illustration-spark" d="m300 36 4 11 11 4-11 4-4 11-4-11-11-4 11-4 4-11Z" />
                            <circle class="login-illustration-dot" cx="348" cy="78" r="4" />
                            <circle class="login-illustration-dot" cx="224" cy="220" r="3" />
                        </svg>
                    </div>
                </div>
                <p class="brand-footer">{{ strtoupper($systemSettings['general']['institution_name']) }} <span aria-hidden="true">·</span> MISO</p>
                <span class="shape shape-blue" aria-hidden="true"></span>
                <span class="shape shape-yellow" aria-hidden="true"></span>
            </section>

            <section class="form-panel">
                <div class="form-content">
                    @yield('content')
                </div>
            </section>
        </div>
    </main>
    <script src="{{ asset('js/auth.js') }}" defer></script>
    <script src="{{ asset('js/registration.js') }}" defer></script>
    <script src="{{ asset('js/theme.js') }}" defer></script>
</body>
</html>
