<?php

namespace Tests\Feature;

use App\Models\Equipment;
use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_shows_database_statistics_upcoming_approved_events_and_newest_equipment(): void
    {
        $this->seed();
        $this->travelTo(now()->setTime(18, 30));
        $admin = User::where('is_initial_admin', true)->firstOrFail();
        $this->makeUser('department_user', 'department-count-one');
        $this->makeUser('department_user', 'department-count-two');
        $staff = $this->makeUser('staff', 'staff-count-one');

        for ($index = 0; $index < 6; $index++) {
            Equipment::factory()->create([
                'name' => "Equipment {$index}",
                'slug' => "equipment-{$index}",
                'quantity' => 5,
                'available_quantity' => 3,
                'availability_status' => $index === 0 ? 'unavailable' : 'available',
                'created_at' => now()->startOfMinute()->addMinutes($index),
                'updated_at' => now()->startOfMinute()->addMinutes($index),
            ]);
        }

        Event::factory()->create([
            'title' => 'Approved Upcoming Event',
            'starts_at' => now()->addDays(3),
            'ends_at' => now()->addDays(3)->addHours(2),
        ]);
        Event::factory()->create([
            'title' => 'Unpublished Approved Event',
            'miso_approved' => true,
            'is_published' => false,
        ]);
        Event::factory()->create([
            'title' => 'Pending Event',
            'miso_approved' => false,
            'is_published' => false,
        ]);
        $staff->eventRequests()->create([
            'title' => 'Pending Event Request',
            'description' => 'Awaiting calendar review.',
            'category' => 'Academic',
            'department' => 'Engineering',
            'venue' => 'Lecture Hall',
            'starts_at' => now()->addDays(3),
            'ends_at' => now()->addDays(3)->addHour(),
            'status' => 'pending',
        ]);

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertViewHas('stats', function (array $stats): bool {
                return $stats['department_users'] === 2
                    && $stats['staff'] === 1
                    && $stats['available_equipment'] === 15
                    && $stats['approved_events'] === 1;
            })
            ->assertViewHas('upcomingEvents', fn ($events): bool => $events->count() === 1 && $events->first()->title === 'Approved Upcoming Event')
            ->assertViewHas('calendarEvents', fn ($events): bool => $events->contains(fn (array $event): bool => $event['title'] === 'Pending Event Request' && $event['status'] === 'pending'))
            ->assertSee('Good evening, Admin')
            ->assertDontSee('Welcome back')
            ->assertDontSee('Event Outlook')
            ->assertSee('Approved Upcoming Event')
            ->assertDontSee('Unpublished Approved Event')
            ->assertSee('Equipment 5')
            ->assertSee('Equipment 1')
            ->assertDontSee('Equipment 0')
            ->assertDontSee('Admin Accounts')
            ->assertDontSee('Quick Actions')
            ->assertSee('MISO Staff')
            ->assertSee('Department Users')
            ->assertSee('Approved Events')
            ->assertSee('Reports')
            ->assertSee('Settings')
            ->assertDontSee('Account Imports')
            ->assertDontSee('Roles &amp; Permissions')
            ->assertDontSee('Event Requests')
            ->assertDontSee('Reservations')
            ->assertDontSee('Activity Logs')
            ->assertDontSee('Event Report');
    }

    public function test_dashboard_calendar_endpoint_returns_approved_and_pending_events_for_the_selected_month(): void
    {
        $this->seed();
        $admin = User::where('is_initial_admin', true)->firstOrFail();
        $month = now()->format('Y-m');
        $monthStart = now()->startOfMonth();

        Event::factory()->create([
            'title' => 'Calendar Approved Event',
            'starts_at' => $monthStart->copy()->addDays(3)->setTime(10, 0),
            'ends_at' => $monthStart->copy()->addDays(3)->setTime(11, 0),
        ]);
        $staff = $this->makeUser('staff', 'calendar-staff');
        $staff->eventRequests()->create([
            'title' => 'Calendar Pending Request',
            'description' => 'Pending request for a calendar entry.',
            'category' => 'Academic',
            'department' => 'Engineering',
            'venue' => 'Lecture Hall',
            'starts_at' => $monthStart->copy()->addDays(3)->setTime(12, 0),
            'ends_at' => $monthStart->copy()->addDays(3)->setTime(13, 0),
            'status' => 'pending',
        ]);
        Event::factory()->create([
            'title' => 'Calendar Outside Month',
            'starts_at' => $monthStart->copy()->addMonth()->addDays(3)->setTime(10, 0),
            'ends_at' => $monthStart->copy()->addMonth()->addDays(3)->setTime(11, 0),
        ]);

        $this->actingAs($admin)
            ->get(route('admin.dashboard.calendar-events', ['month' => $month]))
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonFragment(['title' => 'Calendar Approved Event', 'status' => 'approved'])
            ->assertJsonFragment(['title' => 'Calendar Pending Request', 'status' => 'pending'])
            ->assertJsonMissing(['title' => 'Calendar Outside Month']);
    }

    public function test_admin_approved_events_page_only_lists_approved_published_events(): void
    {
        $this->seed();
        $admin = User::where('is_initial_admin', true)->firstOrFail();
        Event::factory()->create(['title' => 'Visible Approved Event']);
        Event::factory()->create([
            'title' => 'Hidden Pending Event',
            'miso_approved' => false,
            'is_published' => false,
        ]);

        $this->actingAs($admin)->get(route('admin.approved-events'))
            ->assertOk()
            ->assertSee('Event Report')
            ->assertSee('Event ID')
            ->assertSee('Event Type')
            ->assertSee('Event Date')
            ->assertSee('Time In')
            ->assertSee('Time Out')
            ->assertSee('Status')
            ->assertSee('Venue')
            ->assertSee('Visible Approved Event')
            ->assertDontSee('Hidden Pending Event');
    }

    public function test_admin_approved_events_page_searches_events_and_shows_event_status_counts(): void
    {
        $this->seed();
        $admin = User::where('is_initial_admin', true)->firstOrFail();
        Event::factory()->create([
            'title' => 'Engineering Open House',
            'organizing_department' => 'College of Engineering',
            'venue' => 'North Hall',
            'starts_at' => now()->addDays(2),
            'ends_at' => now()->addDays(2)->addHour(),
        ]);
        Event::factory()->create([
            'title' => 'Arts Showcase',
            'organizing_department' => 'College of Arts',
            'venue' => 'South Hall',
            'starts_at' => now()->addDays(12),
            'ends_at' => now()->addDays(12)->addHour(),
        ]);
        $staff = $this->makeUser('staff', 'event-search-staff');
        $staff->eventRequests()->create([
            'title' => 'Awaiting Review',
            'description' => 'Pending request for an event.',
            'category' => 'Academic',
            'department' => 'Engineering',
            'venue' => 'North Hall',
            'starts_at' => now()->addDays(5),
            'ends_at' => now()->addDays(5)->addHour(),
            'status' => 'pending',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.approved-events', ['search' => 'North Hall']))
            ->assertOk()
            ->assertSee('Engineering Open House')
            ->assertDontSee('Arts Showcase')
            ->assertDontSee('Awaiting Review')
            ->assertSee('Pending Requests')
            ->assertViewHas('eventStats', fn (array $stats): bool => $stats['approved'] === 2
                && $stats['pending'] === 1
                && $stats['upcoming'] === 1)
            ->assertViewHas('events', fn ($events): bool => $events->total() === 1
                && $events->first()->title === 'Engineering Open House');
    }

    public function test_admin_approved_events_search_rejects_non_string_queries(): void
    {
        $this->seed();
        $admin = User::where('is_initial_admin', true)->firstOrFail();

        $this->actingAs($admin)
            ->get(route('admin.approved-events', ['search' => ['invalid']]))
            ->assertSessionHasErrors('search');
    }

    private function makeUser(string $roleSlug, string $username): User
    {
        $role = Role::where('slug', $roleSlug)->firstOrFail();

        return User::factory()->create([
            'name' => $username,
            'account_id' => 'ID-'.$username,
            'employee_id' => 'ID-'.$username,
            'username' => $username,
            'role' => $roleSlug,
            'role_id' => $role->id,
            'status' => 'active',
            'account_status' => 'active',
        ]);
    }
}
