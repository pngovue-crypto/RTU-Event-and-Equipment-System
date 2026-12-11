<?php

namespace Tests\Feature\Department;

use App\Models\Equipment;
use App\Models\EquipmentRequest;
use App\Models\Event;
use App\Models\EventRequest;
use App\Models\Role;
use App\Models\User;
use App\Notifications\EventRequestSubmittedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class DashboardControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_department_dashboard_shows_personal_request_and_inventory_statistics(): void
    {
        $this->seed();
        $departmentUser = $this->makeDepartmentUser('department-dashboard-owner');
        $otherDepartmentUser = $this->makeDepartmentUser('department-dashboard-other');
        $equipment = Equipment::factory()->create([
            'quantity' => 6,
            'available_quantity' => 4,
            'availability_status' => 'available',
            'is_public' => true,
        ]);
        $this->createEventRequest($departmentUser, ['status' => 'pending']);
        $this->createEventRequest($departmentUser, [
            'title' => 'Approved Department Event',
            'status' => 'approved',
        ]);
        $this->createEventRequest($otherDepartmentUser, [
            'title' => 'Other Department Event',
            'status' => 'pending',
        ]);
        $this->createEquipmentRequest($departmentUser, $equipment, [
            'quantity' => 2,
            'status' => 'borrowed',
        ]);
        $this->createEquipmentRequest($departmentUser, $equipment, [
            'quantity' => 1,
            'status' => 'pending',
        ]);
        $this->createEquipmentRequest($otherDepartmentUser, $equipment, [
            'quantity' => 3,
            'status' => 'pending',
        ]);

        $this->actingAs($departmentUser)->get(route('department.dashboard'))
            ->assertOk()
            ->assertViewHas('stats', fn (array $stats): bool => $stats['borrowed_units'] === 2
                && $stats['event_requests'] === 2
                && $stats['pending_requests'] === 2
                && $stats['available_equipment'] === 4)
            ->assertSee('Equipment Units Borrowed')
            ->assertSee('Event Requests')
            ->assertSee('Pending Requests')
            ->assertSee('Available Equipment')
            ->assertSee('Recent Activity History')
            ->assertSee('Search event ID, event name, or venue')
            ->assertSee('<option value="event" selected>Event requests</option>', false)
            ->assertDontSee('All request types')
            ->assertSee('department-dashboard')
            ->assertDontSee('My Event Requests')
            ->assertDontSee('My Borrowing');
    }

    public function test_department_dashboard_greeting_changes_with_time_and_uses_first_name(): void
    {
        $this->seed();
        $departmentUser = $this->makeDepartmentUser('department-greeting-user');
        $departmentUser->update([
            'name' => 'Avery M. Rivera',
            'first_name' => 'Avery',
        ]);

        $this->travelTo(now()->setTime(8, 0));
        $this->actingAs($departmentUser)->get(route('department.dashboard'))
            ->assertOk()
            ->assertSee('<h2>Good morning, Avery</h2>', false);

        $this->travelTo(now()->setTime(14, 0));
        $this->actingAs($departmentUser)->get(route('department.dashboard'))
            ->assertOk()
            ->assertSee('<h2>Good afternoon, Avery</h2>', false);

        $this->travelTo(now()->setTime(19, 0));
        $this->actingAs($departmentUser)->get(route('department.dashboard'))
            ->assertOk()
            ->assertSee('<h2>Good evening, Avery</h2>', false);
    }

    public function test_department_navigation_shows_unread_decision_updates(): void
    {
        $this->seed();
        $departmentUser = $this->makeDepartmentUser('department-notification-badge');
        $departmentUser->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => 'App\\Notifications\\EventRequestDecisionNotification',
            'data' => [
                'title' => 'Event request approved',
                'message' => 'Your event request was approved.',
            ],
        ]);
        $departmentUser->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => 'App\\Notifications\\EquipmentWorkflowNotification',
            'data' => [
                'type' => 'equipment_return_accepted',
                'equipment_request_id' => 42,
                'title' => 'Equipment return accepted',
                'message' => 'Your equipment return was accepted.',
            ],
        ]);

        $this->actingAs($departmentUser)
            ->get(route('department.approved-events'))
            ->assertOk()
            ->assertSee('1 unread event updates')
            ->assertSee('<span class="admin-nav-badge admin-nav-badge-notification" aria-label="1 unread event updates">1</span>', false)
            ->assertSee('1 new equipment updates')
            ->assertSee('2 unread notifications');
    }

    public function test_department_approved_events_page_shows_the_selected_day_schedule(): void
    {
        $this->seed();
        $departmentUser = $this->makeDepartmentUser('department-events-user');
        $selectedDate = now()->addDays(3);

        Event::factory()->create([
            'title' => 'Upcoming Approved Forum',
            'starts_at' => $selectedDate->copy()->setTime(10, 0),
            'ends_at' => $selectedDate->copy()->setTime(12, 0),
        ]);
        Event::factory()->create([
            'title' => 'Past Approved Forum',
            'starts_at' => now()->subDays(3)->setTime(10, 0),
            'ends_at' => now()->subDays(3)->setTime(12, 0),
        ]);
        Event::factory()->create([
            'title' => 'Unpublished Upcoming Forum',
            'starts_at' => $selectedDate->copy()->setTime(14, 0),
            'ends_at' => $selectedDate->copy()->setTime(15, 0),
            'is_published' => false,
        ]);

        $this->actingAs($departmentUser)->get(route('department.approved-events', [
            'date' => $selectedDate->toDateString(),
        ]))
            ->assertOk()
            ->assertSee('Upcoming Event Schedule')
            ->assertSee('Search events by name, venue, or department')
            ->assertSee('Pending approval')
            ->assertSee('Your request')
            ->assertSee('Upcoming Approved Forum')
            ->assertSee('data-event-card', false)
            ->assertSee('min="100"', false)
            ->assertSee('aria-label="Create event request"', false)
            ->assertDontSee('Search Events')
            ->assertDontSee('Past Approved Forum')
            ->assertDontSee('Unpublished Upcoming Forum')
            ->assertDontSee('Welcome,');
    }

    public function test_department_schedule_shows_all_published_events_and_highlights_own_pending_and_approved_requests(): void
    {
        $this->seed();
        $departmentUser = $this->makeDepartmentUser('department-calendar-owner');
        $otherDepartmentUser = $this->makeDepartmentUser('department-calendar-other');
        $selectedDate = now()->addDays(4);
        $ownPendingRequest = $this->createEventRequest($departmentUser, [
            'title' => 'My Pending Forum',
            'status' => 'pending',
            'starts_at' => $selectedDate->copy()->setTime(9, 0),
            'ends_at' => $selectedDate->copy()->setTime(10, 0),
        ]);
        $ownApprovedRequest = $this->createEventRequest($departmentUser, [
            'title' => 'My Approved Forum',
            'status' => 'approved',
            'starts_at' => $selectedDate->copy()->setTime(11, 0),
            'ends_at' => $selectedDate->copy()->setTime(12, 0),
        ]);
        $secondOwnRequest = $this->createEventRequest($departmentUser, [
            'title' => 'My Second Upcoming Forum',
            'status' => 'pending',
            'starts_at' => $selectedDate->copy()->addDays(2)->setTime(9, 0),
            'ends_at' => $selectedDate->copy()->addDays(2)->setTime(10, 0),
        ]);
        $this->createEventRequest($otherDepartmentUser, [
            'title' => 'Other User Pending Forum',
            'status' => 'pending',
            'starts_at' => $selectedDate->copy()->setTime(13, 0),
            'ends_at' => $selectedDate->copy()->setTime(14, 0),
        ]);
        Event::factory()->create([
            'title' => 'My Approved Forum',
            'organizing_department' => $departmentUser->department,
            'venue' => $ownApprovedRequest->venue,
            'starts_at' => $ownApprovedRequest->starts_at,
            'ends_at' => $ownApprovedRequest->ends_at,
            'event_request_id' => $ownApprovedRequest->id,
        ]);
        Event::factory()->create([
            'title' => 'Another Department Forum',
            'organizing_department' => 'College of Engineering',
            'starts_at' => $selectedDate->copy()->setTime(15, 0),
            'ends_at' => $selectedDate->copy()->setTime(16, 0),
        ]);

        $this->actingAs($departmentUser)
            ->get(route('department.approved-events', ['date' => $selectedDate->toDateString()]))
            ->assertOk()
            ->assertSee('My Pending Forum')
            ->assertSee('My Approved Forum')
            ->assertSee('Another Department Forum')
            ->assertDontSee('Other User Pending Forum')
            ->assertSee('data-own-request-date-open', false)
            ->assertSee('data-own-request-date-modal', false)
            ->assertSee('Go to your event request')
            ->assertSee('href="'.e(route('department.approved-events', [
                'date' => $selectedDate->toDateString(),
            ])).'#event-request-'.$ownPendingRequest->id.'"', false)
            ->assertSee('href="'.e(route('department.approved-events', [
                'date' => $secondOwnRequest->starts_at->toDateString(),
            ])).'#event-request-'.$secondOwnRequest->id.'"', false)
            ->assertViewHas('ownEventRequests', fn ($requests): bool => $requests->contains('id', $ownPendingRequest->id)
                && $requests->contains('id', $ownApprovedRequest->id)
                && $requests->contains('id', $secondOwnRequest->id))
            ->assertSee('data-schedule-date-picker', false)
            ->assertSee('data-open-schedule-date-picker', false)
            ->assertSee('aria-label="Choose schedule date"', false)
            ->assertSee('data-event-status="pending" data-own-request="true"', false)
            ->assertSee('data-event-status="approved" data-own-request="true"', false)
            ->assertSee('data-event-status="approved" data-own-request="false"', false);
    }

    public function test_department_approved_events_can_be_searched_by_title_and_venue(): void
    {
        $this->seed();
        $departmentUser = $this->makeDepartmentUser('department-events-search');
        $selectedDate = now()->addDays(3);
        Event::factory()->create([
            'title' => 'Architecture Colloquium',
            'venue' => 'Auditorium',
            'starts_at' => $selectedDate->copy()->setTime(10, 0),
            'ends_at' => $selectedDate->copy()->setTime(12, 0),
            'miso_approved' => true,
            'is_published' => true,
        ]);
        Event::factory()->create([
            'title' => 'Sports Day',
            'venue' => 'Gymnasium',
            'starts_at' => $selectedDate->copy()->setTime(13, 0),
            'ends_at' => $selectedDate->copy()->setTime(15, 0),
            'miso_approved' => true,
            'is_published' => true,
        ]);

        $this->actingAs($departmentUser)
            ->get(route('department.approved-events', [
                'date' => $selectedDate->toDateString(),
                'search' => 'Auditorium',
            ]))
            ->assertOk()
            ->assertSee('Architecture Colloquium')
            ->assertDontSee('Sports Day')
            ->assertSee('value="Auditorium"', false);
    }

    public function test_department_schedule_search_finds_events_and_own_pending_requests_on_other_dates(): void
    {
        $this->seed();
        $departmentUser = $this->makeDepartmentUser('department-events-global-search');
        $selectedDate = now()->addDays(3);
        $otherDate = now()->addDays(5);
        Event::factory()->create([
            'title' => 'Global Search Campus Forum',
            'starts_at' => $otherDate->copy()->setTime(10, 0),
            'ends_at' => $otherDate->copy()->setTime(12, 0),
        ]);
        $pendingRequest = $this->createEventRequest($departmentUser, [
            'title' => 'Global Search Department Request',
            'starts_at' => $otherDate->copy()->setTime(13, 0),
            'ends_at' => $otherDate->copy()->setTime(14, 0),
        ]);

        $this->actingAs($departmentUser)
            ->get(route('department.approved-events', [
                'date' => $selectedDate->toDateString(),
                'search' => 'Global Search Campus Forum',
            ]))
            ->assertOk()
            ->assertSee('Global Search Campus Forum')
            ->assertSee('data-live-search', false)
            ->assertSee('data-live-search-input', false)
            ->assertSee($otherDate->format('M j, Y'));

        $this->get(route('department.approved-events', [
            'date' => $selectedDate->toDateString(),
            'search' => 'Global Search Department Request',
        ]))
            ->assertOk()
            ->assertSee('Global Search Department Request')
            ->assertSee('data-request-id="'.$pendingRequest->id.'"', false);
    }

    public function test_department_schedule_can_show_past_events_in_gray(): void
    {
        $this->seed();
        $departmentUser = $this->makeDepartmentUser('department-events-past-schedule');
        $pastDate = now()->subDays(3);
        Event::factory()->create([
            'title' => 'Past Campus Forum',
            'starts_at' => $pastDate->copy()->setTime(10, 0),
            'ends_at' => $pastDate->copy()->setTime(12, 0),
        ]);

        $this->actingAs($departmentUser)
            ->get(route('department.approved-events', ['date' => $pastDate->toDateString()]))
            ->assertOk()
            ->assertSee('Past Campus Forum')
            ->assertSee('class="department-schedule-entry status-approved  is-past"', false)
            ->assertSee('class="department-calendar-day active has-approved is-past"', false);
    }

    public function test_department_notification_bell_shows_recent_messages_and_only_marks_owners_notifications_read(): void
    {
        $this->seed();
        $departmentUser = $this->makeDepartmentUser('department-notification-owner');
        $otherDepartmentUser = $this->makeDepartmentUser('department-notification-other');
        $notification = $departmentUser->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => EventRequestSubmittedNotification::class,
            'data' => [
                'title' => 'Notification test event',
                'message' => 'Your event request received an update.',
            ],
        ]);
        $otherNotification = $otherDepartmentUser->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => EventRequestSubmittedNotification::class,
            'data' => ['message' => 'A private notification.'],
        ]);

        $this->actingAs($departmentUser)
            ->get(route('department.approved-events'))
            ->assertOk()
            ->assertSee('Open notifications')
            ->assertSee('Notifications')
            ->assertSee('Your event request received an update.')
            ->assertSee('Mark read')
            ->assertSee('Mark all read')
            ->assertDontSee('A private notification.');

        $this->post(route('notifications.read', $otherNotification->id))
            ->assertNotFound();

        $this->from(route('department.dashboard'))
            ->post(route('notifications.read', $notification->id))
            ->assertRedirect(route('department.dashboard'))
            ->assertSessionHas('toast', 'Notification marked as read.')
            ->assertSessionMissing('status');

        $this->assertNotNull($notification->fresh()->read_at);
        $this->assertNull($otherNotification->fresh()->read_at);

        $this->get(route('department.dashboard'))
            ->assertOk()
            ->assertSee('class="admin-feedback-toast"', false)
            ->assertSee('Notification marked as read.')
            ->assertDontSee('class="alert-success" role="status">Notification marked as read.', false);
    }

    public function test_mark_all_notifications_read_updates_only_the_authenticated_users_unread_notifications(): void
    {
        $this->seed();
        $departmentUser = $this->makeDepartmentUser('department-notification-bulk-owner');
        $otherDepartmentUser = $this->makeDepartmentUser('department-notification-bulk-other');
        $firstNotification = $departmentUser->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => EventRequestSubmittedNotification::class,
            'data' => ['message' => 'First unread notification.'],
        ]);
        $secondNotification = $departmentUser->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => EventRequestSubmittedNotification::class,
            'data' => ['message' => 'Second unread notification.'],
        ]);
        $otherNotification = $otherDepartmentUser->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => EventRequestSubmittedNotification::class,
            'data' => ['message' => 'Another user notification.'],
        ]);

        $this->actingAs($departmentUser)
            ->from(route('department.dashboard'))
            ->post(route('notifications.read-all'))
            ->assertRedirect(route('department.dashboard'))
            ->assertSessionHas('toast', 'All notifications marked as read.');

        $this->assertNotNull($firstNotification->fresh()->read_at);
        $this->assertNotNull($secondNotification->fresh()->read_at);
        $this->assertNull($otherNotification->fresh()->read_at);

        $this->get(route('department.dashboard'))
            ->assertOk()
            ->assertDontSee('Mark all read');
    }

    public function test_guests_cannot_mark_notifications_read(): void
    {
        $this->post(route('notifications.read-all'))
            ->assertRedirect(route('login'));
    }

    public function test_department_profile_settings_keeps_the_department_navigation_visible(): void
    {
        $this->seed();
        $departmentUser = $this->makeDepartmentUser('department-profile-settings');
        $departmentUser->update(['must_change_password' => true]);

        $this->actingAs($departmentUser)
            ->get(route('password.change'))
            ->assertOk()
            ->assertSee('Profile Settings')
            ->assertSee('Department navigation')
            ->assertSee('href="'.route('department.approved-events').'"', false)
            ->assertSee('Update Password');
    }

    public function test_department_activity_history_can_filter_event_and_equipment_requests_separately(): void
    {
        $this->seed();
        $departmentUser = $this->makeDepartmentUser('department-history-owner');
        $otherDepartmentUser = $this->makeDepartmentUser('department-history-other');
        $equipment = Equipment::factory()->create(['name' => 'History Projector']);
        $eventRequest = $this->createEventRequest($departmentUser, ['title' => 'History Event']);
        $this->createEventRequest($otherDepartmentUser, ['title' => 'Other User Event']);
        $equipmentRequest = $this->createEquipmentRequest($departmentUser, $equipment);
        $this->createEquipmentRequest($otherDepartmentUser, $equipment);

        $this->actingAs($departmentUser)
            ->getJson(route('department.activity-history', ['type' => 'event']))
            ->assertOk()
            ->assertJsonCount(1, 'records')
            ->assertJsonPath('records.0.item', $eventRequest->title)
            ->assertJsonPath('records.0.event_id', 'EVT-'.str_pad((string) $eventRequest->id, 3, '0', STR_PAD_LEFT))
            ->assertJsonPath('records.0.event_type', 'Academic')
            ->assertJsonPath('records.0.venue', 'Lecture Hall')
            ->assertJsonPath('records.0.expected_participants', 45);

        $this->getJson(route('department.activity-history', ['type' => 'equipment']))
            ->assertOk()
            ->assertJsonCount(1, 'records')
            ->assertJsonPath('records.0.item', 'History Projector')
            ->assertJsonPath('records.0.activity', 'Equipment request submitted')
            ->assertJsonMissing(['item' => $eventRequest->title]);

        $this->getJson(route('department.activity-history'))
            ->assertOk()
            ->assertJsonPath('type', 'event')
            ->assertJsonCount(1, 'records')
            ->assertJsonPath('records.0.event_id', 'EVT-'.str_pad((string) $eventRequest->id, 3, '0', STR_PAD_LEFT));

        $this->getJson(route('department.activity-history', [
            'type' => 'event',
            'q' => 'EVT-'.str_pad((string) $eventRequest->id, 3, '0', STR_PAD_LEFT),
        ]))
            ->assertOk()
            ->assertJsonCount(1, 'records')
            ->assertJsonPath('records.0.event_id', 'EVT-'.str_pad((string) $eventRequest->id, 3, '0', STR_PAD_LEFT));
    }

    public function test_department_activity_history_rejects_an_unknown_request_type(): void
    {
        $this->seed();
        $departmentUser = $this->makeDepartmentUser('department-history-invalid');

        $this->actingAs($departmentUser)
            ->getJson(route('department.activity-history', ['type' => 'calendar']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('type');
    }

    private function makeDepartmentUser(string $username): User
    {
        $role = Role::where('slug', 'department_user')->firstOrFail();

        return User::factory()->create([
            'name' => $username,
            'account_id' => 'DEP-'.$username,
            'employee_id' => 'DEP-'.$username,
            'username' => $username,
            'role' => 'department_user',
            'role_id' => $role->id,
            'department' => 'Institute of Computer Studies',
            'user_type' => 'Faculty Member',
            'status' => 'active',
            'account_status' => 'active',
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createEventRequest(User $requester, array $attributes = []): EventRequest
    {
        $startsAt = now()->addDays(4)->startOfHour();

        return $requester->eventRequests()->create(array_merge([
            'title' => 'Department Activity',
            'description' => 'A department event request.',
            'category' => 'Academic',
            'department' => $requester->department,
            'venue' => 'Lecture Hall',
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addHour(),
            'expected_participants' => 45,
            'status' => 'pending',
        ], $attributes));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createEquipmentRequest(User $requester, Equipment $equipment, array $attributes = []): EquipmentRequest
    {
        return $requester->equipmentRequests()->create(array_merge([
            'equipment_id' => $equipment->id,
            'quantity' => 1,
            'needed_on' => now()->addDays(3)->toDateString(),
            'purpose' => 'Department activities.',
            'status' => 'pending',
        ], $attributes));
    }
}
