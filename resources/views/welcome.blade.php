<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#103f83">
    <meta name="description" content="EVENTORA is a university event scheduling, event request, and equipment reservation platform for Rizal Technological University.">
    <title>EVENTORA · University Events and Equipment</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/landing.css') }}">
    <link rel="stylesheet" href="{{ asset('css/catalog.css') }}">
</head>
<body>
    <a class="skip-link" href="#main-content">Skip to content</a>
    <header class="site-header">
        <nav class="navigation container" aria-label="Main navigation">
            <a class="site-brand" href="#home" aria-label="EVENTORA home">
                <span class="site-brand-mark"><img src="{{ asset('images/rtu-logo.png') }}" alt=""></span>
                <span class="site-brand-name">EVENT<span>ORA</span></span>
            </a>
            <button class="menu-toggle" type="button" aria-expanded="false" aria-controls="primary-menu" aria-label="Open navigation menu">
                <span></span><span></span><span></span>
            </button>
            <div class="navigation-menu" id="primary-menu">
                <div class="navigation-links">
                    <a href="#home">Home</a>
                    <a href="#about">About</a>
                    <a href="#services">Services</a>
                    <a href="#how-it-works">How It Works</a>
                </div>
                <div class="navigation-actions">
                    <a class="button button-outline button-small" href="#contact">Contact Us</a>
                    <a class="button button-blue button-small" href="{{ route('events.index') }}">View Events</a>
                    <form method="POST" action="{{ route('login.start') }}">
                        @csrf
                        <button class="button button-gold button-small" type="submit">Log In</button>
                    </form>
                </div>
            </div>
        </nav>
    </header>

    <main id="main-content">
        <section class="hero" id="home">
            <div class="hero-orb hero-orb-one" aria-hidden="true"></div>
            <div class="hero-orb hero-orb-two" aria-hidden="true"></div>
            <div class="hero-grid" aria-hidden="true"></div>
            <div class="hero-content container">
                <div class="hero-copy reveal">
                    <span class="eyebrow eyebrow-light"><span class="eyebrow-dot"></span> University event coordination</span>
                    <h1>Plan. Schedule.<br>Reserve. <span>Track.</span></h1>
                    <p>Discover university events, explore available equipment, and manage event requests through one centralized platform.</p>
                    <div class="hero-actions">
                        <a class="button button-gold button-large" href="#contact">Contact Us <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg></a>
                        <a class="button button-glass button-large" href="{{ route('events.index') }}">View Events</a>
                    </div>
                    <div class="hero-trust">
                        <span class="trust-seal"><img src="{{ asset('images/rtu-logo.png') }}" alt=""></span>
                        <span><strong>Rizal Technological University</strong><small>Event and equipment coordination by MISO</small></span>
                    </div>
                </div>
                <div class="hero-showcase reveal reveal-delay" aria-label="EVENTORA event scheduling preview">
                    <div class="showcase-glow" aria-hidden="true"></div>
                    <div class="showcase-card showcase-main">
                        <div class="showcase-topline">
                            <div><span class="showcase-kicker">EVENTORA OVERVIEW</span><h2>Plan your next<br>campus event.</h2></div>
                            <span class="showcase-calendar-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><rect x="3.5" y="5" width="17" height="16" rx="3" stroke="currentColor" stroke-width="1.6"/><path d="M7.5 3v4m9-4v4M4 10h16" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg></span>
                        </div>
                        <div class="showcase-event-art">
                            <div class="event-art-orbit orbit-a"></div><div class="event-art-orbit orbit-b"></div><div class="event-art-sun"></div>
                            <div class="event-art-building"><span></span><span></span><span></span><span></span><span></span></div>
                            <div class="event-art-caption"><span>UNIVERSITY CALENDAR</span><strong>Schedule. Reserve.<br>Coordinate.</strong></div>
                        </div>
                        <div class="showcase-bottom">
                            <span class="showcase-avatar"><img src="{{ asset('images/rtu-logo.png') }}" alt=""></span>
                            <span><strong>EVENTORA</strong><small>Event and equipment management</small></span>
                            <span class="showcase-status"><i></i> MISO</span>
                        </div>
                    </div>
                    <div class="floating-note floating-note-top"><span class="floating-note-icon note-icon-gold" aria-hidden="true">✓</span><span><strong>MISO-approved events</strong><small>Published for public viewing</small></span></div>
                    <div class="floating-note floating-note-bottom"><span class="floating-note-icon note-icon-blue" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="M4 19V9m5 10V5m5 14v-7m5 7V8" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg></span><span><strong>Equipment availability</strong><small>Browse and submit requests</small></span></div>
                </div>
            </div>
            <div class="hero-bottom container"><span>UNIVERSITY EVENT SERVICES</span><span class="hero-bottom-line"></span><span>RIZAL TECHNOLOGICAL UNIVERSITY <b>·</b> MISO</span></div>
        </section>

        <section class="intro-strip" aria-label="EVENTORA overview">
            <div class="container intro-strip-inner">
                <p>From event request to approved campus activity.</p>
                <div class="intro-points"><span><i>01</i> Submit an event request</span><span><i>02</i> Reserve equipment</span><span><i>03</i> Track MISO review</span></div>
            </div>
        </section>

        <section class="section about-section" id="about">
            <div class="container about-layout">
                <div class="about-art reveal" aria-hidden="true">
                    <div class="about-art-backdrop"></div>
                    <div class="about-logo-card"><img src="{{ asset('images/rtu-logo.png') }}" alt=""></div>
                    <div class="about-sticker sticker-top"><span>SCHEDULE</span><i>✦</i><span>RESERVE</span></div>
                    <div class="about-sticker sticker-bottom"><span>MISO</span><strong>University<br>coordination</strong></div>
                </div>
                <div class="about-copy reveal reveal-delay">
                    <span class="eyebrow"><span class="eyebrow-dot"></span> About EVENTORA</span>
                    <h2>One platform for <span>well-organized university events.</span></h2>
                    <p>EVENTORA connects event requests, academic schedules, venue coordination, and equipment reservations. Public visitors can discover MISO-approved events and view available school equipment.</p>
                    <a class="text-link" href="{{ route('events.index') }}">Browse approved events <span aria-hidden="true">↗</span></a>
                    <div class="about-stat-row">
                        <div><strong>Event</strong><span>request management</span></div>
                        <div><strong>Equipment</strong><span>reservation support</span></div>
                        <div><strong>MISO</strong><span>approval visibility</span></div>
                    </div>
                </div>
            </div>
        </section>

        <section class="events-section section" id="events">
            <div class="events-decoration" aria-hidden="true"></div>
            <div class="container">
                <div class="section-heading events-heading reveal">
                    <div>
                        <span class="eyebrow eyebrow-light"><span class="eyebrow-dot"></span> Upcoming approved events</span>
                        <h2>University activities.<br><span>Approved and published.</span></h2>
                    </div>
                    <div class="events-controls">
                        <p>Only MISO-approved university events published for public viewing appear here.</p>
                        <div class="carousel-buttons">
                            <button type="button" class="carousel-button" data-carousel-prev aria-label="Previous events"><svg viewBox="0 0 24 24" fill="none"><path d="M19 12H5m6 6-6-6 6-6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
                            <button type="button" class="carousel-button" data-carousel-next aria-label="Next events"><svg viewBox="0 0 24 24" fill="none"><path d="M5 12h14m-6-6 6 6-6 6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
                        </div>
                    </div>
                </div>

                @if($upcomingEvents->count())
                    <div class="event-carousel" data-event-carousel>
                        <div class="event-track" data-event-track tabindex="0" aria-label="Upcoming approved university events">
                            @foreach($upcomingEvents as $event)
                                <article class="event-card reveal">
                                    <div class="event-visual event-visual-research">
                                        @if($event->image_path)
                                            <img class="event-card-image" src="{{ asset('storage/'.$event->image_path) }}" alt="{{ $event->title }}">
                                        @else
                                            <div class="event-image-placeholder" aria-hidden="true"><span>{{ strtoupper(substr($event->title, 0, 1)) }}</span></div>
                                        @endif
                                        <span class="event-label">{{ ! $event->starts_at->isFuture() && ! $event->ends_at->isPast() ? 'ONGOING NOW' : 'MISO APPROVED' }}</span>
                                        <span class="event-date-tile"><strong>{{ $event->starts_at->format('d') }}</strong><small>{{ $event->starts_at->format('M') }}</small></span>
                                    </div>
                                    <div class="event-card-content">
                                        <span class="event-category">{{ $event->category }}</span>
                                        <h3><a href="{{ route('events.show', $event) }}">{{ $event->title }}</a></h3>
                                        <p>{{ \Illuminate\Support\Str::limit($event->description, 105) }}</p>
                                        <span class="event-meta"><i aria-hidden="true"></i>{{ $event->venue }} · {{ $event->organizing_department }}</span>
                                    </div>
                                </article>
                            @endforeach
                        </div>
                    </div>
                    <div class="carousel-progress" aria-hidden="true"><span data-carousel-progress></span></div>
                    <div class="carousel-pagination" data-carousel-pagination aria-label="Event carousel pagination"></div>
                @else
                    <div class="landing-empty-state">
                        <span aria-hidden="true">◷</span>
                        <h3>No Approved Events Found</h3>
                        <p>There are currently no approved university events available. New events will appear here once they have been reviewed and published by MISO.</p>
                    </div>
                @endif

                <div class="events-footer">
                    <span>DISCOVER THE UNIVERSITY CALENDAR.</span>
                    <a href="{{ route('events.index') }}">View All Events <span aria-hidden="true">↗</span></a>
                </div>
            </div>
        </section>

        <section class="section equipment-preview-section" id="equipment">
            <div class="container">
                <div class="section-heading reveal">
                    <div><span class="eyebrow"><span class="eyebrow-dot"></span> School resources</span><h2>Available School<br><span>Equipment</span></h2></div>
                    <p>Explore the equipment and resources available for university events, academic activities, and institutional programs.</p>
                </div>
                @if($availableEquipment->count())
                    <div class="equipment-grid landing-equipment-grid">
                        @foreach($availableEquipment as $item)
                            <article class="equipment-card">
                                <div class="equipment-card-image">
                                    @if($item->image_path)<img src="{{ asset('storage/'.$item->image_path) }}" alt="{{ $item->name }}">@else
                                        <div class="equipment-image-placeholder" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="M4 7.5 12 3l8 4.5v9L12 21l-8-4.5v-9Z" stroke="currentColor" stroke-width="1.5"/></svg></div>
                                    @endif
                                    <span class="availability-badge status-{{ $item->availability_status }}">{{ ucfirst($item->availability_status) }}</span>
                                </div>
                                <div class="equipment-card-content">
                                    <span class="catalog-category">{{ $item->category }}</span>
                                    <h2><a href="{{ route('equipment.show', $item) }}">{{ $item->name }}</a></h2>
                                    <p>{{ \Illuminate\Support\Str::limit($item->description, 95) }}</p>
                                    <span class="quantity-label">Available quantity: <strong>{{ $item->quantity }}</strong></span>
                                    <div class="equipment-card-actions"><a class="card-action" href="{{ route('equipment.show', $item) }}">View Details</a></div>
                                </div>
                            </article>
                        @endforeach
                    </div>
                @else
                    <div class="catalog-empty landing-equipment-empty">
                        <span class="catalog-empty-icon" aria-hidden="true">▣</span>
                        <h2>No Equipment Available Yet</h2>
                        <p>Currently, there are no equipment items available for public viewing. Please check back later for updates.</p>
                    </div>
                @endif
                <div class="equipment-preview-footer"><a class="button button-blue" href="{{ route('equipment.index') }}">View All Equipment <span aria-hidden="true">↗</span></a></div>
            </div>
        </section>

        <section class="section services-section" id="services">
            <div class="container">
                <div class="section-heading reveal">
                    <div><span class="eyebrow"><span class="eyebrow-dot"></span> Event and equipment services</span><h2>Plan, reserve,<br><span>and coordinate.</span></h2></div>
                    <p>EVENTORA supports the scheduling and resource needs of university events and academic activities.</p>
                </div>
                <div class="service-grid">
                    <article class="service-card service-card-featured"><span class="service-number">01 / REQUEST</span><span class="service-icon icon-gold" aria-hidden="true">⌑</span><h3>Submit event requests</h3><p>Prepare event details, preferred venues, schedules, departments, and resource needs.</p></article>
                    <article class="service-card"><span class="service-number">02 / APPROVE</span><span class="service-icon icon-blue" aria-hidden="true">✓</span><h3>MISO review</h3><p>Only approved and published university events become available on the public calendar.</p></article>
                    <article class="service-card"><span class="service-number">03 / RESERVE</span><span class="service-icon icon-sky" aria-hidden="true">▣</span><h3>Reserve equipment</h3><p>Browse public equipment and submit a quantity, date, and purpose for review.</p></article>
                    <article class="service-card"><span class="service-number">04 / TRACK</span><span class="service-icon icon-navy" aria-hidden="true">◷</span><h3>Follow coordination</h3><p>Keep event schedules and equipment reservations organized through one university workflow.</p></article>
                </div>
            </div>
        </section>

        <section class="section how-section" id="how-it-works">
            <div class="container">
                <div class="section-heading reveal">
                    <div><span class="eyebrow"><span class="eyebrow-dot"></span> How EVENTORA works</span><h2>A clear path from request<br><span>to university event.</span></h2></div>
                    <p>Use one coordinated process for event scheduling and equipment availability.</p>
                </div>
                <div class="how-grid">
                    <article><span>01</span><h3>Choose an event or resource</h3><p>Browse approved public events or the school equipment catalog.</p></article>
                    <article><span>02</span><h3>Sign in to submit</h3><p>Authenticated users can submit event and equipment requests for review.</p></article>
                    <article><span>03</span><h3>Wait for MISO review</h3><p>University coordinators verify schedules, requests, and resource availability.</p></article>
                    <article><span>04</span><h3>View approved updates</h3><p>Published events and eligible public equipment remain visible on EVENTORA.</p></article>
                </div>
            </div>
        </section>

        <section class="contact-section" id="contact">
            <div class="contact-pattern" aria-hidden="true"></div>
            <div class="container contact-inner reveal">
                <div><span class="eyebrow eyebrow-light"><span class="eyebrow-dot"></span> University event coordination</span><h2>Plan your next campus event<br>with <span>MISO.</span></h2><p>Contact the university team for assistance with event scheduling, approval information, and equipment coordination.</p></div>
                <div class="contact-actions"><a class="button button-gold button-large" href="{{ route('login') }}">Sign In <span aria-hidden="true">↗</span></a><a class="contact-secondary" href="#home">Back to top <span aria-hidden="true">↑</span></a></div>
            </div>
        </section>
    </main>

    <footer class="site-footer">
        <div class="container footer-main">
            <div class="footer-brand-block"><a class="site-brand footer-brand" href="#home"><span class="site-brand-mark"><img src="{{ asset('images/rtu-logo.png') }}" alt=""></span><span class="site-brand-name">EVENT<span>ORA</span></span></a><p>University event scheduling and equipment management for Rizal Technological University.</p></div>
            <div class="footer-column"><span>EXPLORE</span><a href="#about">About EVENTORA</a><a href="{{ route('events.index') }}">Approved events</a><a href="{{ route('equipment.index') }}">School equipment</a></div>
            <div class="footer-column"><span>SERVICES</span><a href="#services">Event scheduling</a><a href="#services">Equipment reservation</a><a href="#how-it-works">How it works</a></div>
            <div class="footer-university"><span>PROUDLY PRESENTED BY</span><strong>Rizal Technological University</strong><small>Management Information Systems Office</small></div>
        </div>
        <div class="container footer-bottom"><span>© {{ date('Y') }} EVENTORA · RIZAL TECHNOLOGICAL UNIVERSITY</span><a href="#home">BACK TO TOP ↑</a></div>
    </footer>
    <script src="{{ asset('js/landing.js') }}" defer></script>
</body>
</html>
