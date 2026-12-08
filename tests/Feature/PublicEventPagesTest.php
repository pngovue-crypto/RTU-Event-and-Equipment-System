<?php

namespace Tests\Feature;

use App\Models\Event;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicEventPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_events_page_shows_public_empty_state_without_approved_events(): void
    {
        $this->get('/events')
            ->assertOk()
            ->assertSee('University Events')
            ->assertSee('No Approved Events Found');
    }

    public function test_events_page_filters_and_searches_only_published_approved_events(): void
    {
        $approved = Event::factory()->create([
            'title' => 'College Academic Assembly',
            'description' => 'University-wide academic schedule conference.',
            'category' => 'Academic',
            'organizing_department' => 'College of Engineering',
            'venue' => 'University Auditorium',
        ]);

        Event::factory()->create([
            'title' => 'Unpublished Test Event',
            'miso_approved' => true,
            'is_published' => false,
        ]);

        $this->get('/events?q=Academic&category=Academic&department=College+of+Engineering')
            ->assertOk()
            ->assertSee('College Academic Assembly')
            ->assertDontSee('Unpublished Test Event');

        $this->get(route('events.show', $approved))
            ->assertOk()
            ->assertSee('MISO Approved');
    }

    public function test_unapproved_event_details_return_not_found(): void
    {
        $event = Event::factory()->create([
            'miso_approved' => false,
            'is_published' => false,
        ]);

        $this->get(route('events.show', $event))->assertNotFound();
    }
}
