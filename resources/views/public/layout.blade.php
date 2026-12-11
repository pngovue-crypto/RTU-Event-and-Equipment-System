<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#103f83">
    <title>@yield('title', $systemSettings['general']['system_name']) · University Events</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/landing.css') }}">
    <link rel="stylesheet" href="{{ asset('css/catalog.css') }}">
    <link rel="stylesheet" href="{{ asset('css/theme.css') }}">
</head>
<body class="catalog-page" data-app-theme="{{ $activeTheme }}" style="--system-primary: {{ $systemSettings['appearance']['primary_color'] }}; --system-secondary: {{ $systemSettings['appearance']['secondary_color'] }}">
    <header class="site-header">
        <nav class="navigation container" aria-label="Main navigation">
            <a class="site-brand" href="{{ route('login') === url()->current() ? route('login') : url('/') }}" aria-label="EVENTORA home">
                <span class="site-brand-mark">@if ($systemSettings['appearance']['logo_path'])<img src="{{ asset('storage/'.$systemSettings['appearance']['logo_path']) }}" alt="">@else<img src="{{ asset('images/rtu-logo.png') }}" alt="">@endif</span>
                <span class="site-brand-name">{{ $systemSettings['general']['system_name'] }}</span>
            </a>
            <button class="menu-toggle" type="button" aria-expanded="false" aria-controls="primary-menu" aria-label="Open navigation menu">
                <span></span><span></span><span></span>
            </button>
            <div class="navigation-menu" id="primary-menu">
                <div class="navigation-links">
                    <a href="{{ url('/#home') }}">Home</a>
                    <a href="{{ url('/#about') }}">About</a>
                    <a href="{{ route('events.index') }}" @if(request()->routeIs('events.*')) aria-current="page" @endif>Events</a>
                    <a href="{{ route('equipment.index') }}" @if(request()->routeIs('equipment.*')) aria-current="page" @endif>Equipment</a>
                </div>
                <div class="navigation-actions">
                    <a class="button button-outline button-small" href="{{ url('/#contact') }}">Contact Us</a>
                    <a class="button button-gold button-small" href="{{ route('login') }}">Sign In</a>
                </div>
            </div>
        </nav>
    </header>

    <main>
        @if (filled($systemSettings['notifications']['announcement']))
            <div class="system-announcement" role="status">{{ $systemSettings['notifications']['announcement'] }}</div>
        @endif
        @yield('content')
    </main>

    <footer class="site-footer catalog-footer">
        <div class="container footer-main">
            <div class="footer-brand-block">
                <a class="site-brand footer-brand" href="{{ url('/') }}">
                    <span class="site-brand-mark">@if ($systemSettings['appearance']['logo_path'])<img src="{{ asset('storage/'.$systemSettings['appearance']['logo_path']) }}" alt="">@else<img src="{{ asset('images/rtu-logo.png') }}" alt="">@endif</span>
                    <span class="site-brand-name">{{ $systemSettings['general']['system_name'] }}</span>
                </a>
                <p>{{ $systemSettings['general']['description'] }}</p>
                @if (filled($systemSettings['general']['contact_information']))<p>{{ $systemSettings['general']['contact_information'] }}</p>@endif
            </div>
            <div class="footer-column">
                <span>EXPLORE</span>
                <a href="{{ route('events.index') }}">University events</a>
                <a href="{{ route('equipment.index') }}">School equipment</a>
                <a href="{{ url('/#services') }}">Services</a>
            </div>
            <div class="footer-column">
                <span>ACCOUNT</span>
                <a href="{{ route('login') }}">Sign in</a>
                <a href="{{ url('/#contact') }}">Contact MISO</a>
            </div>
        </div>
        <div class="container footer-bottom">
            <span>© {{ date('Y') }} EVENTORA · RIZAL TECHNOLOGICAL UNIVERSITY</span>
            <a href="{{ url('/') }}">BACK TO HOME ↑</a>
        </div>
    </footer>
    @stack('scripts')
    <script src="{{ asset('js/theme.js') }}" defer></script>
    <script src="{{ asset('js/landing.js') }}" defer></script>
</body>
</html>
