<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LandingPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_landing_page_shows_sections_event_previews_and_existing_login_link(): void
    {
        $response = $this->get('/');

        $response->assertOk()
            ->assertSee('Plan. Schedule.')
            ->assertSee('Upcoming approved events')
            ->assertSee('Available School')
            ->assertSee('View All Events')
            ->assertSee('View All Equipment')
            ->assertSee('How EVENTORA works')
            ->assertSee(route('events.index'), false)
            ->assertSee(route('equipment.index'), false)
            ->assertDontSee('University Research Expo')
            ->assertDontSee('Campus Culture Day')
            ->assertSee(route('login'), false);
    }
}
