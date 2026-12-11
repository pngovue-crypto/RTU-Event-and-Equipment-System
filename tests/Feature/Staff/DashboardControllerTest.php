<?php

namespace Tests\Feature\Staff;

use App\Models\Equipment;
use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_event_requests_page_loads_with_database_notifications_enabled(): void
    {
        $this->seed();
        $staff = $this->makeUser('staff', 'event-requests-staff');

        $this->actingAs($staff)
            ->get(route('staff.events'))
            ->assertOk()
            ->assertSee('data-sidebar-toggle', false)
            ->assertSee('Event Requests')
            ->assertDontSee('Back to Dashboard');
    }

    public function test_staff_can_open_the_reports_hub_and_profile_settings_from_navigation(): void
    {
        $this->seed();
        $staff = $this->makeUser('staff', 'reports-hub-staff');

        $this->actingAs($staff)
            ->get(route('staff.reports'))
            ->assertOk()
            ->assertSee('Event Reports')
            ->assertSee('Equipment Request Reports')
            ->assertSee('Equipment Inventory Reports');

        $this->get(route('staff.events'))
            ->assertOk()
            ->assertSee('href="'.route('staff.reports').'"', false)
            ->assertSee('href="'.route('profile.settings').'"', false)
            ->assertSee('Profile Settings');
    }

    public function test_staff_dashboard_shows_pending_requests_approvals_calendar_and_mobile_navigation(): void
    {
        $this->seed();
        $staff = $this->makeUser('staff', 'dashboard-staff');
        $departmentUser = $this->makeUser('department_user', 'dashboard-department');
        $equipment = Equipment::factory()->create(['name' => 'Projector']);

        $departmentUser->eventRequests()->create([
            'title' => 'Pending Campus Forum',
            'description' => 'A campus forum request.',
            'category' => 'Academic',
            'department' => 'Engineering',
            'venue' => 'Lecture Hall',
            'starts_at' => now()->addDays(3),
            'ends_at' => now()->addDays(3)->addHour(),
            'status' => 'pending',
        ]);
        $departmentUser->eventRequests()->create([
            'title' => 'Approved Leadership Forum',
            'description' => 'An approved leadership forum.',
            'category' => 'Academic',
            'department' => 'Engineering',
            'venue' => 'Lecture Hall',
            'starts_at' => now()->addDays(4),
            'ends_at' => now()->addDays(4)->addHour(),
            'status' => 'approved',
            'processed_by' => $staff->id,
            'processed_at' => now(),
        ]);
        $departmentUser->equipmentRequests()->create([
            'equipment_id' => $equipment->id,
            'quantity' => 2,
            'needed_on' => now()->addDays(2)->toDateString(),
            'purpose' => 'Pending equipment request.',
            'status' => 'pending',
        ]);
        $departmentUser->equipmentRequests()->create([
            'equipment_id' => $equipment->id,
            'quantity' => 1,
            'needed_on' => now()->addDays(2)->toDateString(),
            'purpose' => 'Approved equipment request.',
            'status' => 'borrowed',
            'processed_by' => $staff->id,
            'processed_at' => now(),
        ]);

        $this->actingAs($staff)->get(route('staff.dashboard'))
            ->assertOk()
            ->assertViewHas('stats', fn (array $stats): bool => $stats['pending_events'] === 1
                && $stats['pending_equipment'] === 1
                && $stats['approved_events'] === 1
                && $stats['approved_equipment'] === 1)
            ->assertSee('Pending Campus Forum')
            ->assertSee('Projector')
            ->assertSee('Approved Leadership Forum')
            ->assertSee('Pending Event Requests')
            ->assertSee('Pending Equipment Requests')
            ->assertSee('Recently Approved')
            ->assertSee('data-calendar-widget', false)
            ->assertSee('data-sidebar-toggle', false)
            ->assertSee('staff-dashboard');
    }

    public function test_staff_dashboard_greeting_uses_first_name_only(): void
    {
        $this->seed();
        $staff = $this->makeUser('staff', 'dashboard-greeting-staff');
        $staff->update([
            'name' => 'Warren M. Soniega',
            'first_name' => 'Warren',
        ]);

        $this->travelTo(now()->setTime(19, 0));

        $this->actingAs($staff)->get(route('staff.dashboard'))
            ->assertOk()
            ->assertSee('<h2>Good evening, Warren</h2>', false);
    }

    public function test_staff_dashboard_calendar_returns_public_events_and_pending_requests_for_selected_month(): void
    {
        $this->seed();
        $staff = $this->makeUser('staff', 'calendar-staff');
        $departmentUser = $this->makeUser('department_user', 'calendar-department');
        $monthStart = now()->startOfMonth();
        $selectedMonth = now()->format('Y-m');

        Event::factory()->create([
            'title' => 'Published Campus Event',
            'starts_at' => $monthStart->copy()->addDays(3)->setTime(10, 0),
            'ends_at' => $monthStart->copy()->addDays(3)->setTime(11, 0),
        ]);
        Event::factory()->create([
            'title' => 'Unpublished Campus Event',
            'is_published' => false,
        ]);
        $departmentUser->eventRequests()->create([
            'title' => 'Pending Calendar Request',
            'description' => 'A pending calendar request.',
            'category' => 'Academic',
            'department' => 'Engineering',
            'venue' => 'Lecture Hall',
            'starts_at' => $monthStart->copy()->addDays(3)->setTime(12, 0),
            'ends_at' => $monthStart->copy()->addDays(3)->setTime(13, 0),
            'status' => 'pending',
        ]);
        $departmentUser->eventRequests()->create([
            'title' => 'Approved Request Is Not Pending',
            'description' => 'Already approved.',
            'category' => 'Academic',
            'department' => 'Engineering',
            'venue' => 'Lecture Hall',
            'starts_at' => $monthStart->copy()->addDays(3)->setTime(14, 0),
            'ends_at' => $monthStart->copy()->addDays(3)->setTime(15, 0),
            'status' => 'approved',
            'processed_by' => $staff->id,
            'processed_at' => now(),
        ]);

        $this->actingAs($staff)
            ->get(route('staff.dashboard.calendar-events', ['month' => $selectedMonth]))
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonFragment(['title' => 'Published Campus Event', 'status' => 'approved'])
            ->assertJsonFragment(['title' => 'Pending Calendar Request', 'status' => 'pending'])
            ->assertJsonMissing(['title' => 'Unpublished Campus Event'])
            ->assertJsonMissing(['title' => 'Approved Request Is Not Pending']);
    }

    public function test_staff_dashboard_calendar_rejects_invalid_month_and_department_users_cannot_access_it(): void
    {
        $this->seed();
        $staff = $this->makeUser('staff', 'invalid-calendar-staff');
        $departmentUser = $this->makeUser('department_user', 'invalid-calendar-department');

        $this->actingAs($staff)
            ->getJson(route('staff.dashboard.calendar-events', ['month' => 'not-a-month']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('month');

        $this->actingAs($departmentUser)
            ->get(route('staff.dashboard.calendar-events', ['month' => now()->format('Y-m')]))
            ->assertForbidden();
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
