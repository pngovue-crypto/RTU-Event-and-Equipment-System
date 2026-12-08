<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0d3d80">
    <title>@yield('title', 'Sign in') · EVENTORA</title>
    <link rel="stylesheet" href="{{ asset('css/auth.css') }}">
</head>
<body>
    <main class="auth-page">
        <div class="auth-shell">
            <section class="brand-panel" aria-label="EVENTORA information">
                <div class="brand-content">
                    <a class="brand" href="{{ route('login') }}" aria-label="EVENTORA home">
                        <span class="brand-logo">
                            <img src="{{ asset('images/rtu-logo.png') }}" alt="Rizal Technological University seal">
                        </span>
                        <span class="brand-name">EVENT<span>ORA</span></span>
                    </a>

                    <div class="brand-message">
                        <h1>Plan. Schedule.<br>Reserve. Track.</h1>
                        <p>Integrated Event Monitoring Request, Scheduling and Equipment Management System for academic departments.</p>
                    </div>
                </div>
                <p class="brand-footer">RIZAL TECHNOLOGICAL UNIVERSITY <span aria-hidden="true">·</span> MISO</p>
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
</body>
</html>
