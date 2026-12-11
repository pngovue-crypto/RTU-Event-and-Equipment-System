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
            ->assertSee('Event Name')
            ->assertSee('Event Type')
            ->assertSee('Event Date')
            ->assertSee('Time In')
            ->assertSee('Time Out')
            ->assertSee('Status')
            ->assertSee('Venue')
            ->assertSee('name="department"', false)
            ->assertSee('All departments')
            ->assertSee('Visible Approved Event')
            ->assertDontSee('Hidden Pending Event');
    }

    public function test_admin_event_filters_keep_active_events_out_of_history_and_mark_ongoing_events(): void
    {
        $this->seed();
        $this->travelTo('2026-12-10 12:00:00');
        $admin = User::where('is_initial_admin', true)->firstOrFail();
        Event::factory()->create([
            'title' => 'Current Hall Event',
            'organizing_department' => 'College of Research',
            'category' => 'Research',
            'venue' => 'North Hall',
            'starts_at' => now()->subMinutes(30),
            'ends_at' => now()->addMinutes(30),
        ]);
        Event::factory()->create([
            'title' => 'Completed Hall Event',
            'organizing_department' => 'College of Research',
            'category' => 'Research',
            'venue' => 'North Hall',
            'starts_at' => now()->subHours(3),
            'ends_at' => now()->subHours(2),
        ]);
        Event::factory()->create([
            'title' => 'Different Venue Event',
            'organizing_department' => 'College of Arts',
            'category' => 'Academic',
            'venue' => 'East Hall',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.approved-events', [
                'department' => 'College of Research',
                'category' => 'Research',
                'venue' => 'North Hall',
            ]))
            ->assertOk()
            ->assertSee('Current Hall Event')
            ->assertSee('Ongoing')
            ->assertDontSee('Completed Hall Event')
            ->assertDontSee('Different Venue Event');

        $this->getJson(route('admin.approved-events.history', [
            'department' => 'College of Research',
            'category' => 'Research',
            'venue' => 'North Hall',
        ]))
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.title', 'Completed Hall Event');
    }

    public function test_admin_can_load_approved_and_rejected_event_reports_inside_the_approved_events_page(): void
    {
        $this->seed();
        $this->travelTo('2026-12-08 15:00:00');
        $admin = User::where('is_initial_admin', true)->firstOrFail();
        $departmentUser = $this->makeUser('department_user', 'report-requester');
        $staff = $this->makeUser('staff', 'report-staff');
        $approvedRequest = $departmentUser->eventRequests()->create([
            'title' => 'Approved Report Event',
            'description' => 'Approved report request.',
            'category' => 'Academic',
            'department' => 'Engineering',
            'venue' => 'North Hall',
            'starts_at' => now()->addDays(3),
            'ends_at' => now()->addDays(3)->addHour(),
            'status' => 'approved',
            'processed_by' => $staff->id,
            'processed_at' => now(),
        ]);
        $departmentUser->eventRequests()->create([
            'title' => 'Rejected Report Event',
            'description' => 'Rejected report request.',
            'category' => 'Academic',
            'department' => 'Engineering',
            'venue' => 'South Hall',
            'starts_at' => now()->addDays(4),
            'ends_at' => now()->addDays(4)->addHour(),
            'status' => 'rejected',
            'processed_by' => $staff->id,
            'processed_at' => now(),
        ]);
        $previousPeriodRequest = $departmentUser->eventRequests()->create([
            'title' => 'Previous Period Approved Event',
            'description' => 'Approved during the previous period.',
            'category' => 'Academic',
            'department' => 'Engineering',
            'venue' => 'West Hall',
            'starts_at' => now()->addDays(2),
            'ends_at' => now()->addDays(2)->addHour(),
            'status' => 'approved',
            'processed_by' => $staff->id,
            'processed_at' => now()->subDay(),
        ]);
        $previousPeriodRequest->forceFill([
            'created_at' => now()->subDay(),
            'updated_at' => now()->subDay(),
        ])->save();
        $departmentUser->eventRequests()->create([
            'title' => 'Pending Report Event',
            'description' => 'Still awaiting decision.',
            'category' => 'Academic',
            'department' => 'Engineering',
            'venue' => 'East Hall',
            'starts_at' => now()->addDays(5),
            'ends_at' => now()->addDays(5)->addHour(),
            'status' => 'pending',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.approved-events'))
            ->assertOk()
            ->assertSee('data-admin-report-modal', false)
            ->assertSee('data-report-current-count', false)
            ->assertSee('data-report-charts-toggle', false)
            ->assertSee('data-report-charts', false)
            ->assertSee('name="period"', false)
            ->assertSee('Print Report')
            ->assertSee('Save CSV');

        $this->getJson(route('admin.event-request-reports.data', ['period' => 'daily']))
            ->assertOk()
            ->assertJsonPath('counts.approved', 1)
            ->assertJsonPath('counts.rejected', 1)
            ->assertJsonPath('analytics.period.current_count', 3)
            ->assertJsonPath('analytics.period.previous_count', 1)
            ->assertJsonPath('analytics.period.change_percent', 200)
            ->assertJsonPath('analytics.decisions.approved', 1)
            ->assertJsonPath('analytics.decisions.rejected', 1)
            ->assertJsonCount(2, 'records')
            ->assertJsonFragment([
                'event' => 'Approved Report Event',
                'status' => 'Approved',
            ])
            ->assertJsonMissing(['event' => 'Pending Report Event']);

        $this->getJson(route('admin.event-request-reports.data', ['status' => 'approved', 'period' => 'daily']))
            ->assertOk()
            ->assertJsonPath('counts.approved', 1)
            ->assertJsonPath('counts.rejected', 0)
            ->assertJsonPath('records.0.event', $approvedRequest->title);

        $this->getJson(route('admin.event-request-reports.data', ['period' => 'weekly']))
            ->assertOk()
            ->assertJsonPath('counts.approved', 2)
            ->assertJsonPath('counts.rejected', 1)
            ->assertJsonCount(3, 'records')
            ->assertJsonFragment([
                'event' => $previousPeriodRequest->title,
                'status' => 'Approved',
            ]);

        $csv = $this->get(route('admin.event-request-reports.export', ['status' => 'approved', 'period' => 'daily']))
            ->assertDownload('event-request-decisions.csv')
            ->streamedContent();
        $this->assertStringContainsString('Approved Report Event', $csv);
        $csvRows = array_map('str_getcsv', explode("\n", trim($csv)));
        $this->assertContains(['Requests received', '3'], $csvRows);
        $this->assertContains(['Department User', '3'], $csvRows);
        $this->assertContains(['Academic', '3'], $csvRows);
        $this->assertStringNotContainsString('Rejected Report Event', $csv);

        $this->actingAs($departmentUser)
            ->getJson(route('admin.event-request-reports.data'))
            ->assertForbidden();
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
