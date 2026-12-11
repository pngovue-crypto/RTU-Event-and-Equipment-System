<?php

namespace Tests\Feature;

use App\Models\Equipment;
use App\Models\EquipmentCategory;
use App\Models\Role;
use App\Models\User;
use App\Notifications\EquipmentOverdueReminderNotification;
use App\Notifications\EquipmentPickupWindowNotification;
use App\Notifications\EquipmentRequestDecisionNotification;
use App\Notifications\EquipmentWorkflowNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class EquipmentReservationWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_admins_can_create_equipment_and_custom_categories(): void
    {
        $this->seed();
        $admin = $this->makeUser('admin', 'Casey Admin');
        $staff = $this->makeUser('staff', 'Morgan Staff');

        $this->actingAs($staff)
            ->post(route('staff.equipment.store'), [
                'name' => 'Portable Microphone',
                'category' => 'Audio and Sound Equipment',
                'quantity' => 2,
            ])
            ->assertForbidden();

        $this->actingAs($admin)
            ->post(route('admin.equipment.categories.store'), ['name' => 'Laboratory Equipment'])
            ->assertRedirect();

        $this->post(route('admin.equipment.store'), [
            'name' => 'Portable Microphone',
            'category' => 'Laboratory Equipment',
            'quantity' => 2,
        ])->assertRedirect();

        $this->assertDatabaseHas('equipment', [
            'name' => 'Portable Microphone',
            'category' => 'Laboratory Equipment',
            'quantity' => 2,
            'available_quantity' => 2,
            'condition' => 'Good',
            'availability_status' => 'available',
        ]);
        $this->assertDatabaseHas('equipment_categories', [
            'name' => 'Laboratory Equipment',
            'is_system' => false,
        ]);

        $systemCategory = EquipmentCategory::query()->where('name', 'Audio-Visual Equipment')->firstOrFail();
        $this->delete(route('admin.equipment.categories.destroy', $systemCategory))->assertForbidden();

        $usedCategory = EquipmentCategory::query()->where('name', 'Laboratory Equipment')->firstOrFail();
        $this->delete(route('admin.equipment.categories.destroy', $usedCategory))->assertStatus(422);

        $this->post(route('admin.equipment.categories.store'), ['name' => 'Unused Custom Category']);
        $unusedCategory = EquipmentCategory::query()->where('name', 'Unused Custom Category')->firstOrFail();
        $this->delete(route('admin.equipment.categories.destroy', $unusedCategory))->assertRedirect();
        $this->assertDatabaseMissing('equipment_categories', ['name' => 'Unused Custom Category']);
    }

    public function test_admin_created_equipment_appears_on_landing_and_department_catalog_as_a_card(): void
    {
        $this->seed();
        $admin = $this->makeUser('admin', 'Casey Admin');
        $departmentUser = $this->makeUser('department_user', 'Jordan Dean');
        $staff = $this->makeUser('staff', 'Morgan Staff');

        $this->actingAs($admin)
            ->post(route('admin.equipment.store'), [
                'name' => 'Portable Speaker',
                'category' => 'Audio and Sound Equipment',
                'quantity' => 2,
            ])
            ->assertRedirect();

        $this->assertSame('equipment_added', $staff->notifications()->firstOrFail()->data['type']);
        $this->assertSame('equipment_added', $departmentUser->notifications()->firstOrFail()->data['type']);

        $this->get('/')
            ->assertOk()
            ->assertSee('Portable Speaker')
            ->assertSee('landing-equipment-grid', false);

        $this->actingAs($departmentUser)
            ->get(route('department.equipment'))
            ->assertOk()
            ->assertSee('Portable Speaker')
            ->assertSee('department-equipment-inventory-card', false)
            ->assertSee('data-equipment-list-open="reservations"', false)
            ->assertSee('data-equipment-list-open="requests"', false)
            ->assertSee('name="favorites"', false)
            ->assertSee('data-request-type="borrow"', false)
            ->assertSee('data-request-type="reserve"', false)
            ->assertSee('Borrow Equipment')
            ->assertDontSee('Request type')
            ->assertDontSee('Event name')
            ->assertDontSee('Venue / location of use')
            ->assertDontSee('Schedule date')
            ->assertSee('1 new equipment updates');

        $this->actingAs($admin)
            ->get(route('admin.equipment'))
            ->assertOk()
            ->assertDontSee('data-equipment-schedule-open', false);
        $this->getJson(route('staff.equipment-schedule'))->assertForbidden();

        $this->actingAs($staff)
            ->get(route('staff.equipment'))
            ->assertOk()
            ->assertSee('1 new equipment updates')
            ->assertSee('data-equipment-condition-report-open', false)
            ->assertSee('data-equipment-edit-open', false)
            ->assertDontSee('data-equipment-schedule-open', false);
        $this->get(route('staff.equipment-requests'))
            ->assertOk()
            ->assertSee('data-equipment-schedule-open', false);
    }

    public function test_suspended_department_sees_disabled_borrow_button_without_opening_the_request_modal(): void
    {
        $this->seed();
        $requester = $this->makeUser('department_user', 'Jordan Dean');
        $equipment = Equipment::factory()->create([
            'quantity' => 2,
            'available_quantity' => 2,
            'availability_status' => 'available',
        ]);
        $requester->equipmentRequests()->create([
            'equipment_id' => $equipment->id,
            'quantity' => 1,
            'needed_on' => today(),
            'purpose' => 'Return this equipment after use.',
            'request_type' => 'borrow',
            'starts_at' => now()->subDays(2),
            'ends_at' => now()->subDay(),
            'expected_return_at' => now()->subDay(),
            'status' => 'returned',
            'penalty_department' => $requester->department,
            'suspension_ends_at' => now()->addDay(),
        ]);

        $this->actingAs($requester)
            ->get(route('department.equipment'))
            ->assertOk()
            ->assertSeeText('Equipment borrowing is suspended until')
            ->assertSee('data-equipment-request-modal hidden', false)
            ->assertSee('data-request-type="borrow"', false)
            ->assertSee('disabled>Borrow</button>', false)
            ->assertDontSee('data-equipment-request-errors', false);
    }

    public function test_borrow_request_uses_today_and_allows_return_at_the_same_time_tomorrow(): void
    {
        $this->seed();
        $this->travelTo(Carbon::today()->setTime(8, 0));
        $requester = $this->makeUser('department_user', 'Jordan Dean');
        $equipment = Equipment::factory()->create(['quantity' => 2, 'available_quantity' => 2]);
        $tomorrow = today()->addDay()->toDateString();

        $this->actingAs($requester)
            ->from(route('department.equipment'))
            ->post(route('department.equipment.requests.store', $equipment), [
                'request_type' => 'borrow',
                'quantity' => 1,
                'start_time' => '08:00',
                'expected_return_on' => $tomorrow,
                'expected_return_time' => '08:00',
                'purpose' => 'Borrow for a department activity.',
            ])
            ->assertRedirect(route('department.equipment'))
            ->assertSessionHasNoErrors();

        $equipmentRequest = $requester->equipmentRequests()->firstOrFail();
        $this->assertSame(today()->toDateString(), $equipmentRequest->needed_on->toDateString());
        $this->assertSame(now()->toDateTimeString(), $equipmentRequest->starts_at->toDateTimeString());
        $this->assertSame($tomorrow.' 08:00:00', $equipmentRequest->expected_return_at->toDateTimeString());
        $this->assertSame($equipmentRequest->expected_return_at->toDateTimeString(), $equipmentRequest->ends_at->toDateTimeString());
    }

    public function test_department_cannot_request_more_than_five_active_units(): void
    {
        $this->seed();
        $requester = $this->makeUser('department_user', 'Jordan Dean');
        $requester->update(['department' => 'MISO']);
        $otherRequester = $this->makeUser('department_user', 'Taylor Dean');
        $otherRequester->update(['department' => 'MISO']);
        $equipment = Equipment::factory()->create([
            'quantity' => 10,
            'available_quantity' => 10,
        ]);

        $otherRequester->equipmentRequests()->create([
            'equipment_id' => $equipment->id,
            'quantity' => 4,
            'needed_on' => today(),
            'purpose' => 'Active department borrowing.',
            'request_type' => 'borrow',
            'starts_at' => now(),
            'ends_at' => now()->addDay(),
            'expected_return_at' => now()->addDay(),
            'status' => 'borrowed',
        ]);

        $this->actingAs($requester)
            ->from(route('department.equipment'))
            ->post(route('department.equipment.requests.store', $equipment), [
                'request_type' => 'borrow',
                'quantity' => 2,
                'start_time' => '08:00',
                'expected_return_on' => today()->addDay()->toDateString(),
                'expected_return_time' => '08:00',
                'purpose' => 'Request beyond the department limit.',
            ])
            ->assertRedirect(route('department.equipment'))
            ->assertSessionHasErrors('quantity');

        $this->assertSame(0, $requester->equipmentRequests()->count());
    }

    public function test_borrow_request_cannot_return_more_than_three_days_after_pickup(): void
    {
        $this->seed();
        $this->travelTo(Carbon::today()->setTime(8, 0));
        $requester = $this->makeUser('department_user', 'Jordan Dean');
        $equipment = Equipment::factory()->create();

        $this->actingAs($requester)
            ->from(route('department.equipment'))
            ->post(route('department.equipment.requests.store', $equipment), [
                'request_type' => 'borrow',
                'quantity' => 1,
                'start_time' => '08:00',
                'expected_return_on' => today()->addDays(4)->toDateString(),
                'expected_return_time' => '08:00',
                'purpose' => 'Keep this equipment for a longer period.',
            ])
            ->assertRedirect(route('department.equipment'))
            ->assertSessionHasErrors('expected_return_on');

        $this->assertSame(0, $requester->equipmentRequests()->count());
    }

    public function test_department_cannot_request_equipment_while_its_department_has_an_overdue_borrowing(): void
    {
        $this->seed();
        $this->travelTo(Carbon::today()->setTime(8, 0));
        $requester = $this->makeUser('department_user', 'Jordan Dean');
        $otherRequester = $this->makeUser('department_user', 'Taylor Dean');
        $otherRequester->update(['department' => $requester->department]);
        $equipment = Equipment::factory()->create();
        $otherRequester->equipmentRequests()->create([
            'equipment_id' => $equipment->id,
            'quantity' => 1,
            'needed_on' => today()->subDays(2),
            'purpose' => 'Return this overdue equipment.',
            'request_type' => 'borrow',
            'starts_at' => now()->subDays(2),
            'ends_at' => now()->subDay(),
            'expected_return_at' => now()->subHour(),
            'picked_up_at' => now()->subDays(2),
            'status' => 'borrowed',
        ]);

        $this->actingAs($requester)
            ->get(route('department.equipment'))
            ->assertOk()
            ->assertSee('data-overdue-blocked="true"', false)
            ->assertSee('Your department has overdue equipment');

        $this->actingAs($requester)
            ->from(route('department.equipment'))
            ->post(route('department.equipment.requests.store', $equipment), [
                'request_type' => 'reserve',
                'quantity' => 1,
                'needed_on' => today()->addDay()->toDateString(),
                'start_time' => '10:00',
                'end_time' => '11:00',
                'expected_return_on' => today()->addDay()->toDateString(),
                'expected_return_time' => '12:00',
                'purpose' => 'Reserve for a department activity.',
            ])
            ->assertRedirect(route('department.equipment'))
            ->assertSessionHasErrors('request_type');

        $this->from(route('department.equipment'))
            ->post(route('department.equipment.requests.store', $equipment), [
                'request_type' => 'borrow',
                'quantity' => 1,
                'start_time' => '08:00',
                'expected_return_on' => today()->addDay()->toDateString(),
                'expected_return_time' => '08:00',
                'purpose' => 'Borrow for a department activity.',
            ])
            ->assertRedirect(route('department.equipment'))
            ->assertSessionHasErrors('request_type');

        $this->assertSame(0, $requester->equipmentRequests()->count());
    }

    public function test_reservation_must_be_scheduled_for_a_future_date(): void
    {
        $this->seed();
        $this->travelTo(Carbon::today()->setTime(8, 0));
        $requester = $this->makeUser('department_user', 'Jordan Dean');
        $equipment = Equipment::factory()->create();

        $this->actingAs($requester)
            ->from(route('department.equipment'))
            ->post(route('department.equipment.requests.store', $equipment), [
                'request_type' => 'reserve',
                'quantity' => 1,
                'needed_on' => today()->toDateString(),
                'start_time' => '10:00',
                'end_time' => '11:00',
                'expected_return_on' => today()->toDateString(),
                'expected_return_time' => '12:00',
                'purpose' => 'Reserve for a future department activity.',
            ])
            ->assertRedirect(route('department.equipment'))
            ->assertSessionHasErrors('needed_on');

        $this->assertSame(0, $requester->equipmentRequests()->count());
    }

    public function test_first_staff_equipment_approval_wins_and_later_staff_receives_a_conflict_toast(): void
    {
        $this->seed();
        Notification::fake();
        $firstStaff = $this->makeUser('staff', 'Morgan Staff');
        $secondStaff = $this->makeUser('staff', 'Casey Staff');
        $requester = $this->makeUser('department_user', 'Jordan Dean');
        $equipment = Equipment::factory()->create([
            'quantity' => 2,
            'available_quantity' => 2,
            'borrowed_quantity' => 0,
        ]);
        $startsAt = now()->addHours(2);
        $equipmentRequest = $requester->equipmentRequests()->create([
            'equipment_id' => $equipment->id,
            'quantity' => 1,
            'needed_on' => $startsAt->toDateString(),
            'purpose' => 'Borrow this equipment for a department activity.',
            'request_type' => 'borrow',
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addHour(),
            'expected_return_at' => $startsAt->copy()->addDay(),
            'status' => 'pending',
        ]);

        $this->actingAs($firstStaff)
            ->post(route('staff.equipment-requests.approve', $equipmentRequest))
            ->assertRedirect();

        $this->actingAs($secondStaff)
            ->post(route('staff.equipment-requests.approve', $equipmentRequest))
            ->assertRedirect()
            ->assertSessionHas('toast', 'This equipment request has already been approved. Refresh the list to see the latest status.');

        $this->assertDatabaseHas('equipment_requests', [
            'id' => $equipmentRequest->id,
            'status' => 'reserved',
            'processed_by' => $firstStaff->id,
        ]);

        $rejectedRequest = $requester->equipmentRequests()->create([
            'equipment_id' => $equipment->id,
            'quantity' => 1,
            'needed_on' => $startsAt->toDateString(),
            'purpose' => 'Request a separate equipment reservation.',
            'request_type' => 'borrow',
            'starts_at' => $startsAt->copy()->addDays(2),
            'ends_at' => $startsAt->copy()->addDays(2)->addHour(),
            'expected_return_at' => $startsAt->copy()->addDays(3),
            'status' => 'pending',
        ]);

        $this->actingAs($firstStaff)
            ->post(route('staff.equipment-requests.reject', $rejectedRequest), [
                'reason' => 'Equipment unavailable',
            ])
            ->assertRedirect();

        $this->actingAs($secondStaff)
            ->post(route('staff.equipment-requests.approve', $rejectedRequest))
            ->assertRedirect()
            ->assertSessionHas('toast', 'This equipment request has already been rejected. Refresh the list to see the latest status.');

        $this->assertDatabaseHas('equipment_requests', [
            'id' => $rejectedRequest->id,
            'status' => 'rejected',
            'processed_by' => $firstStaff->id,
        ]);
    }

    public function test_inventory_changes_only_when_miso_confirms_physical_pickup(): void
    {
        $this->seed();
        $this->travelTo(Carbon::today()->setTime(8, 0));
        Notification::fake();
        $staff = $this->makeUser('staff', 'Morgan Staff');
        $admin = $this->makeUser('admin', 'Casey Admin');
        $requester = $this->makeUser('department_user', 'Jordan Dean');
        $equipment = Equipment::factory()->create([
            'name' => 'Handover Projector',
            'quantity' => 2,
            'available_quantity' => 2,
            'borrowed_quantity' => 0,
        ]);
        $equipmentRequest = $requester->equipmentRequests()->create([
            'equipment_id' => $equipment->id,
            'quantity' => 1,
            'needed_on' => today(),
            'purpose' => 'Borrow this equipment for a department activity.',
            'request_type' => 'borrow',
            'starts_at' => now()->subMinutes(5),
            'ends_at' => now()->addDay(),
            'expected_return_at' => now()->addDay(),
            'pickup_deadline_at' => now()->addMinutes(55),
            'status' => 'pending',
        ]);

        $this->actingAs($staff)
            ->get(route('staff.equipment-requests'))
            ->assertOk()
            ->assertDontSee('1 pending requests or return approvals')
            ->assertSee('data-equipment-return-requests-open', false)
            ->assertSee('data-equipment-return-requests-modal', false)
            ->assertSee('<th>Qty</th>', false)
            ->assertDontSee('Equipment Condition Reports');

        $this->post(route('staff.equipment-requests.approve', $equipmentRequest))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('equipment_requests', [
            'id' => $equipmentRequest->id,
            'status' => 'reserved',
        ]);
        $this->assertDatabaseHas('equipment', [
            'id' => $equipment->id,
            'quantity' => 2,
            'available_quantity' => 2,
            'borrowed_quantity' => 0,
        ]);
        Notification::assertSentTo($requester, EquipmentRequestDecisionNotification::class, fn (EquipmentRequestDecisionNotification $notification, array $channels): bool => $notification->status === 'approved'
            && in_array('mail', $channels, true));

        $this->artisan('equipment:expire-reservations')->assertSuccessful();
        $this->assertDatabaseHas('equipment_requests', [
            'id' => $equipmentRequest->id,
            'status' => 'reserved',
            'picked_up_at' => null,
        ]);
        $this->assertDatabaseHas('equipment', [
            'id' => $equipment->id,
            'quantity' => 2,
            'available_quantity' => 2,
            'borrowed_quantity' => 0,
        ]);

        $this->actingAs($staff)
            ->get(route('staff.equipment-requests'))
            ->assertOk()
            ->assertSee('Handover Projector')
            ->assertSee('Confirm pickup');

        $this->getJson(route('staff.equipment-schedule', ['month' => today()->format('Y-m')]))
            ->assertOk()
            ->assertJsonPath('0.can_confirm_handover', true)
            ->assertJsonPath('0.handover_url', route('staff.equipment-requests.handover', $equipmentRequest));

        $this->actingAs($requester)
            ->post('/department/equipment-requests/'.$equipmentRequest->id.'/pickup')
            ->assertNotFound();

        $this->actingAs($staff)
            ->post(route('staff.equipment-requests.handover', $equipmentRequest))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('equipment_requests', [
            'id' => $equipmentRequest->id,
            'status' => 'borrowed',
        ]);
        $this->assertDatabaseHas('equipment', [
            'id' => $equipment->id,
            'quantity' => 2,
            'available_quantity' => 1,
            'borrowed_quantity' => 1,
        ]);
        $this->assertNotNull($equipmentRequest->fresh()->picked_up_at);
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $staff->id,
            'action' => 'Equipment Borrowed',
            'related_id' => $equipmentRequest->id,
        ]);

        $this->actingAs($admin)
            ->getJson(route('admin.users.performance', [
                'target' => 'staff',
                'search' => $equipment->name,
            ]))
            ->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonFragment(['status' => 'Approved'])
            ->assertJsonFragment(['status' => 'Borrowed']);
    }

    public function test_staff_can_finish_a_borrowed_return_without_a_department_return_request(): void
    {
        $this->seed();
        $this->travelTo('2026-12-10 12:00:00');
        Notification::fake();
        $staff = $this->makeUser('staff', 'Morgan Staff');
        $requester = $this->makeUser('department_user', 'Jordan Dean');
        $requester->update(['department' => 'MISO']);
        $equipment = Equipment::factory()->create([
            'quantity' => 2,
            'available_quantity' => 1,
            'borrowed_quantity' => 1,
            'is_public' => true,
        ]);
        $equipmentRequest = $requester->equipmentRequests()->create([
            'equipment_id' => $equipment->id,
            'quantity' => 1,
            'needed_on' => today(),
            'purpose' => 'Return this equipment to MISO.',
            'request_type' => 'borrow',
            'starts_at' => now()->subHours(2),
            'ends_at' => now()->addHours(2),
            'expected_return_at' => now()->addHours(2),
            'picked_up_at' => now()->subHours(2),
            'status' => 'borrowed',
        ]);

        $this->actingAs($staff)
            ->post(route('staff.equipment-requests.return', $equipmentRequest), [
                'condition' => 'Good',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('equipment_requests', [
            'id' => $equipmentRequest->id,
            'status' => 'returned',
            'return_requested_at' => null,
        ]);
        $this->assertDatabaseHas('equipment_returns', [
            'equipment_request_id' => $equipmentRequest->id,
            'condition' => 'Good',
        ]);
        $this->assertDatabaseHas('equipment', [
            'id' => $equipment->id,
            'available_quantity' => 2,
            'borrowed_quantity' => 0,
        ]);

        $this->actingAs($requester)
            ->get(route('department.equipment'))
            ->assertOk()
            ->assertSee('1 unit currently available')
            ->assertSee('data-quantity="1"', false)
            ->assertSee('data-inspection-countdown', false);

        $borrowPayload = [
            'request_type' => 'borrow',
            'quantity' => 2,
            'start_time' => now()->format('H:i'),
            'expected_return_on' => today()->addDay()->toDateString(),
            'expected_return_time' => now()->addDay()->format('H:i'),
            'purpose' => 'Borrow both units after the return inspection.',
        ];
        $this->from(route('department.equipment'))
            ->post(route('department.equipment.requests.store', $equipment), $borrowPayload)
            ->assertRedirect(route('department.equipment'))
            ->assertSessionHasErrors('quantity');

        $this->travelTo(now()->addMinutes(30));

        $this->get(route('department.equipment'))
            ->assertOk()
            ->assertDontSee('Under inspection')
            ->assertSee('2 units currently available');

        $borrowPayload['start_time'] = now()->format('H:i');
        $this->from(route('department.equipment'))
            ->post(route('department.equipment.requests.store', $equipment), $borrowPayload)
            ->assertRedirect(route('department.equipment'))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('equipment_requests', [
            'equipment_id' => $equipment->id,
            'user_id' => $requester->id,
            'quantity' => 2,
            'status' => 'pending',
        ]);
    }

    public function test_late_staff_approval_refreshes_pickup_and_return_schedule_and_notifies_requester(): void
    {
        $this->seed();
        $this->travelTo(Carbon::today()->setTime(12, 0));
        Notification::fake();
        $staff = $this->makeUser('staff', 'Morgan Staff');
        $requester = $this->makeUser('department_user', 'Jordan Dean');
        $equipment = Equipment::factory()->create();
        $equipmentRequest = $requester->equipmentRequests()->create([
            'equipment_id' => $equipment->id,
            'quantity' => 1,
            'needed_on' => today()->subDay(),
            'purpose' => 'Borrow for a department activity.',
            'request_type' => 'borrow',
            'starts_at' => now()->subHours(3),
            'ends_at' => now()->subHour(),
            'expected_return_at' => now()->addHours(21),
            'status' => 'pending',
        ]);

        $this->actingAs($staff)
            ->get(route('staff.equipment-requests'))
            ->assertOk()
            ->assertSee('data-late-approval-open', false)
            ->assertSee('Refresh pickup schedule?');

        $this->actingAs($staff)
            ->post(route('staff.equipment-requests.approve', $equipmentRequest))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $equipmentRequest->refresh();
        $this->assertSame(now()->toDateTimeString(), $equipmentRequest->starts_at->toDateTimeString());
        $this->assertSame(now()->addHours(2)->toDateTimeString(), $equipmentRequest->ends_at->toDateTimeString());
        $this->assertSame(now()->addDay()->toDateTimeString(), $equipmentRequest->expected_return_at->toDateTimeString());
        $this->assertSame(now()->addHour()->toDateTimeString(), $equipmentRequest->pickup_deadline_at->toDateTimeString());
        Notification::assertSentTo($requester, EquipmentRequestDecisionNotification::class, fn (EquipmentRequestDecisionNotification $notification, array $channels): bool => $notification->status === 'approved'
            && $notification->lateApproval
            && in_array('mail', $channels, true));
    }

    public function test_pending_approval_uses_pickup_start_time_instead_of_return_time_to_determine_late_status(): void
    {
        $this->seed();
        $staff = $this->makeUser('staff', 'Morgan Staff');
        $requester = $this->makeUser('department_user', 'Jordan Dean');
        $equipment = Equipment::factory()->create();
        $equipmentRequest = $requester->equipmentRequests()->create([
            'equipment_id' => $equipment->id,
            'quantity' => 1,
            'needed_on' => today()->addDay(),
            'purpose' => 'Borrow for a department activity.',
            'request_type' => 'borrow',
            'starts_at' => now()->addHour(),
            'ends_at' => now()->addHours(2),
            'expected_return_at' => now()->subHour(),
            'status' => 'pending',
        ]);

        $response = $this->actingAs($staff)->get(route('staff.equipment-requests'));

        $response->assertOk()
            ->assertDontSee('data-late-approval-open', false)
            ->assertSee('action="'.route('staff.equipment-requests.approve', $equipmentRequest).'"', false);
    }

    public function test_opening_staff_equipment_requests_does_not_mark_request_notifications_as_read(): void
    {
        $this->seed();
        $staff = $this->makeUser('staff', 'Morgan Staff');
        $staff->notify(new EquipmentWorkflowNotification(
            'New equipment request',
            'A department request needs review.',
            route('staff.equipment-requests'),
            ['type' => 'equipment_request'],
        ));

        $this->actingAs($staff)
            ->get(route('staff.equipment-requests'))
            ->assertOk();

        $this->assertSame(1, $staff->unreadNotifications()->count());
    }

    public function test_rejected_request_saves_reason_and_notifies_requester_by_email(): void
    {
        $this->seed();
        Notification::fake();
        $staff = $this->makeUser('staff', 'Morgan Staff');
        $requester = $this->makeUser('department_user', 'Jordan Dean');
        $equipment = Equipment::factory()->create();
        $equipmentRequest = $requester->equipmentRequests()->create([
            'equipment_id' => $equipment->id,
            'quantity' => 1,
            'needed_on' => today(),
            'purpose' => 'Borrow this equipment for a department activity.',
            'request_type' => 'borrow',
            'starts_at' => now(),
            'ends_at' => now()->addHours(2),
            'expected_return_at' => now()->addHours(2),
            'status' => 'pending',
        ]);

        $this->actingAs($staff)
            ->post(route('staff.equipment-requests.reject', $equipmentRequest), [
                'reason' => 'Schedule conflict',
                'note' => 'Please choose another time.',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('equipment_requests', [
            'id' => $equipmentRequest->id,
            'status' => 'rejected',
            'rejection_reason' => 'Schedule conflict',
            'rejection_note' => 'Please choose another time.',
        ]);
        Notification::assertSentTo($requester, EquipmentRequestDecisionNotification::class, fn (EquipmentRequestDecisionNotification $notification, array $channels): bool => $notification->status === 'rejected'
            && $notification->reason === 'Schedule conflict'
            && $notification->note === 'Please choose another time.'
            && in_array('mail', $channels, true));
    }

    public function test_department_request_is_rejected_when_it_overlaps_an_existing_booking_and_inspection_buffer(): void
    {
        $this->seed();
        $this->travelTo(Carbon::today()->setTime(6, 0));
        $requester = $this->makeUser('department_user', 'Jordan Dean');
        $otherRequester = $this->makeUser('department_user', 'Taylor Dean');
        $equipment = Equipment::factory()->create([
            'quantity' => 1,
            'available_quantity' => 1,
            'borrowed_quantity' => 0,
        ]);
        $neededDate = now()->addDays(2)->toDateString();

        $otherRequester->equipmentRequests()->create([
            'equipment_id' => $equipment->id,
            'quantity' => 1,
            'needed_on' => $neededDate,
            'purpose' => 'Use for an existing scheduled activity.',
            'request_type' => 'reserve',
            'venue' => 'Conference Room',
            'starts_at' => "{$neededDate} 08:00:00",
            'ends_at' => "{$neededDate} 09:00:00",
            'expected_return_at' => "{$neededDate} 09:00:00",
            'status' => 'pending',
        ]);

        $this->actingAs($requester)
            ->from(route('department.equipment'))
            ->post(route('department.equipment.requests.store', $equipment), [
                'request_type' => 'reserve',
                'quantity' => 1,
                'needed_on' => $neededDate,
                'start_time' => '09:30',
                'end_time' => '10:30',
                'expected_return_on' => $neededDate,
                'expected_return_time' => '11:00',
                'venue' => 'Conference Room',
                'purpose' => 'Reserve it for another scheduled activity.',
            ])
            ->assertRedirect(route('department.equipment'))
            ->assertSessionHasErrors('quantity');

        $this->assertSame(0, $requester->equipmentRequests()->count());
    }

    public function test_department_can_borrow_an_available_unit_while_another_returned_unit_is_inspected(): void
    {
        $this->seed();
        $this->travelTo(Carbon::today()->setTime(15, 44));
        $requester = $this->makeUser('department_user', 'Jordan Dean');
        $equipment = Equipment::factory()->create([
            'quantity' => 2,
            'available_quantity' => 2,
            'borrowed_quantity' => 0,
            'maintenance_quantity' => 0,
            'availability_status' => 'available',
            'condition' => 'Good',
        ]);
        $previousRequest = $requester->equipmentRequests()->create([
            'equipment_id' => $equipment->id,
            'quantity' => 1,
            'needed_on' => today(),
            'purpose' => 'Return one unit for inspection.',
            'request_type' => 'borrow',
            'starts_at' => now()->subHours(2),
            'expected_return_at' => now()->subHour(),
            'status' => 'returned',
        ]);
        $previousRequest->returns()->create([
            'equipment_id' => $equipment->id,
            'quantity' => 1,
            'condition' => 'Good',
            'returned_at' => now()->subMinutes(20),
        ]);

        $this->actingAs($requester)
            ->from(route('department.equipment'))
            ->post(route('department.equipment.requests.store', $equipment), [
                'request_type' => 'borrow',
                'quantity' => 1,
                'start_time' => now()->format('H:i'),
                'expected_return_on' => today()->toDateString(),
                'expected_return_time' => now()->addHours(2)->format('H:i'),
                'purpose' => 'Borrow the other available unit now.',
            ])
            ->assertRedirect(route('department.equipment'))
            ->assertSessionHasNoErrors();

        $this->assertSame(1, $requester->equipmentRequests()->where('status', 'pending')->count());
    }

    public function test_department_can_reserve_equipment_for_a_future_date_while_all_available_units_are_under_inspection(): void
    {
        $this->seed();
        $this->travelTo(Carbon::today()->setTime(15, 44));
        $requester = $this->makeUser('department_user', 'Jordan Dean');
        $equipment = Equipment::factory()->create([
            'quantity' => 1,
            'available_quantity' => 1,
            'borrowed_quantity' => 0,
            'maintenance_quantity' => 0,
            'availability_status' => 'unavailable',
            'condition' => 'Good',
        ]);
        $previousRequest = $requester->equipmentRequests()->create([
            'equipment_id' => $equipment->id,
            'quantity' => 1,
            'needed_on' => today(),
            'purpose' => 'Return the only unit for inspection.',
            'request_type' => 'borrow',
            'starts_at' => now()->subHours(2),
            'expected_return_at' => now()->subHour(),
            'status' => 'returned',
        ]);
        $previousRequest->returns()->create([
            'equipment_id' => $equipment->id,
            'quantity' => 1,
            'condition' => 'Good',
            'returned_at' => now()->subMinutes(20),
        ]);

        $this->actingAs($requester)
            ->get(route('department.equipment'))
            ->assertOk()
            ->assertSee('data-overdue-blocked="false" >Reserve</button>', false);

        $neededDate = now()->addDay()->toDateString();
        $this->from(route('department.equipment'))
            ->post(route('department.equipment.requests.store', $equipment), [
                'request_type' => 'reserve',
                'quantity' => 1,
                'needed_on' => $neededDate,
                'start_time' => '09:00',
                'end_time' => '10:00',
                'expected_return_on' => $neededDate,
                'expected_return_time' => '11:00',
                'purpose' => 'Reserve it after the inspection has finished.',
            ])
            ->assertRedirect(route('department.equipment'))
            ->assertSessionHasNoErrors();

        $this->assertSame(1, $requester->equipmentRequests()->where('status', 'pending')->count());
    }

    public function test_requested_quantity_cannot_exceed_units_available_for_the_selected_reservation_time(): void
    {
        $this->seed();
        $this->travelTo(Carbon::today()->setTime(6, 0));
        $existingRequester = $this->makeUser('department_user', 'Jordan Dean');
        $newRequester = $this->makeUser('department_user', 'Taylor Dean');
        $equipment = Equipment::factory()->create([
            'quantity' => 4,
            'available_quantity' => 4,
            'borrowed_quantity' => 0,
        ]);
        $neededDate = now()->addDays(2)->toDateString();
        $existingRequester->equipmentRequests()->create([
            'equipment_id' => $equipment->id,
            'quantity' => 2,
            'needed_on' => $neededDate,
            'purpose' => 'Use two units for an existing scheduled activity.',
            'request_type' => 'reserve',
            'starts_at' => "{$neededDate} 08:00:00",
            'ends_at' => "{$neededDate} 09:00:00",
            'expected_return_at' => "{$neededDate} 09:00:00",
            'status' => 'pending',
        ]);

        $this->actingAs($newRequester)
            ->from(route('department.equipment'))
            ->post(route('department.equipment.requests.store', $equipment), [
                'request_type' => 'reserve',
                'quantity' => 3,
                'needed_on' => $neededDate,
                'start_time' => '08:00',
                'end_time' => '09:00',
                'expected_return_on' => $neededDate,
                'expected_return_time' => '10:00',
                'purpose' => 'Reserve three items for a department activity.',
            ])
            ->assertRedirect(route('department.equipment'))
            ->assertSessionHasErrors('quantity');

        $this->assertSame(0, $newRequester->equipmentRequests()->count());
    }

    public function test_borrow_request_uses_success_modal_but_reservation_uses_toast_feedback(): void
    {
        $this->seed();
        $this->travelTo(Carbon::today()->setTime(6, 0));
        $requester = $this->makeUser('department_user', 'Jordan Dean');
        $equipment = Equipment::factory()->create([
            'quantity' => 2,
            'available_quantity' => 2,
            'maintenance_quantity' => 0,
        ]);
        $neededDate = now()->addDays(2)->toDateString();

        $borrowData = [
            'quantity' => 1,
            'start_time' => '08:00',
            'expected_return_on' => today()->toDateString(),
            'expected_return_time' => '10:00',
            'purpose' => 'Use for a scheduled department activity.',
        ];
        $reserveData = [
            'quantity' => 1,
            'needed_on' => $neededDate,
            'start_time' => '11:00',
            'end_time' => '12:00',
            'expected_return_on' => $neededDate,
            'expected_return_time' => '13:00',
            'purpose' => 'Use for a scheduled department activity.',
        ];

        $this->actingAs($requester)
            ->from(route('department.equipment'))
            ->post(route('department.equipment.requests.store', $equipment), [
                ...$borrowData,
                'request_type' => 'borrow',
            ])
            ->assertRedirect(route('department.equipment'))
            ->assertSessionHas('equipment_success_modal', true);

        $this->from(route('department.equipment'))
            ->post(route('department.equipment.requests.store', $equipment), [
                ...$reserveData,
                'request_type' => 'reserve',
            ])
            ->assertRedirect(route('department.equipment'))
            ->assertSessionHas('equipment_success_modal', false);
    }

    public function test_maintenance_units_reduce_capacity_for_overlapping_requests(): void
    {
        $this->seed();
        $this->travelTo(Carbon::today()->setTime(6, 0));
        $existingRequester = $this->makeUser('department_user', 'Jordan Dean');
        $newRequester = $this->makeUser('department_user', 'Taylor Dean');
        $equipment = Equipment::factory()->create([
            'quantity' => 2,
            'available_quantity' => 1,
            'borrowed_quantity' => 0,
            'maintenance_quantity' => 1,
        ]);
        $neededDate = now()->addDays(2)->toDateString();

        $existingRequester->equipmentRequests()->create([
            'equipment_id' => $equipment->id,
            'quantity' => 1,
            'needed_on' => $neededDate,
            'purpose' => 'Use for an existing scheduled activity.',
            'request_type' => 'reserve',
            'venue' => 'Conference Room',
            'starts_at' => "{$neededDate} 08:00:00",
            'ends_at' => "{$neededDate} 09:00:00",
            'expected_return_at' => "{$neededDate} 10:00:00",
            'status' => 'pending',
        ]);

        $this->actingAs($newRequester)
            ->from(route('department.equipment'))
            ->post(route('department.equipment.requests.store', $equipment), [
                'request_type' => 'reserve',
                'quantity' => 1,
                'needed_on' => $neededDate,
                'start_time' => '08:00',
                'end_time' => '09:00',
                'expected_return_on' => $neededDate,
                'expected_return_time' => '10:00',
                'venue' => 'Conference Room',
                'purpose' => 'Reserve it for another scheduled activity.',
            ])
            ->assertRedirect(route('department.equipment'))
            ->assertSessionHasErrors('quantity');
    }

    public function test_expired_uncollected_reservations_are_marked_missed(): void
    {
        $this->seed();
        $requester = $this->makeUser('department_user', 'Jordan Dean');
        $equipment = Equipment::factory()->create([
            'quantity' => 2,
            'available_quantity' => 2,
            'borrowed_quantity' => 0,
        ]);
        $equipmentRequest = $requester->equipmentRequests()->create([
            'equipment_id' => $equipment->id,
            'quantity' => 1,
            'needed_on' => today(),
            'purpose' => 'Collect this equipment for a scheduled activity.',
            'request_type' => 'borrow',
            'starts_at' => now()->subHours(2),
            'ends_at' => now()->subHour(),
            'expected_return_at' => now()->addHours(3),
            'pickup_deadline_at' => now()->subMinute(),
            'status' => 'reserved',
        ]);

        $this->artisan('equipment:expire-reservations')->assertSuccessful();

        $this->assertDatabaseHas('equipment_requests', [
            'id' => $equipmentRequest->id,
            'status' => 'missed',
        ]);
        $this->assertDatabaseHas('equipment', [
            'id' => $equipment->id,
            'quantity' => 2,
            'available_quantity' => 2,
            'borrowed_quantity' => 0,
        ]);
        $this->assertSame(1, $requester->unreadNotifications()->count());
        $this->actingAs($requester)
            ->get(route('department.equipment'))
            ->assertOk()
            ->assertSee('data-missed-pickup-reminder', false)
            ->assertSee('Equipment was not collected')
            ->assertSee('The one-hour pickup window ended before MISO confirmed collection');
        $missedNotification = $requester->unreadNotifications()->firstOrFail();
        $this->post(route('notifications.read', $missedNotification->id))
            ->assertRedirect();
        $this->assertSame(0, $requester->unreadNotifications()->count());
    }

    public function test_department_history_marks_elapsed_uncollected_reservations_as_missed(): void
    {
        $this->seed();
        $requester = $this->makeUser('department_user', 'Jordan Dean');
        $equipment = Equipment::factory()->create();
        $requester->equipmentRequests()->create([
            'equipment_id' => $equipment->id,
            'quantity' => 1,
            'needed_on' => today(),
            'purpose' => 'Collect this equipment for a department activity.',
            'request_type' => 'reserve',
            'starts_at' => now()->subHours(4),
            'ends_at' => now()->subHours(3),
            'expected_return_at' => now()->addDay(),
            'status' => 'reserved',
        ]);

        $this->actingAs($requester)
            ->get(route('department.equipment'))
            ->assertOk()
            ->assertDontSee('data-own-request-status-filter', false)
            ->assertSee('Missed pickup')
            ->assertSee('You missed the pickup window for this reservation. If you still need this equipment, submit a new request.');
    }

    public function test_staff_can_mark_an_expired_pickup_missed_and_resend_the_notification(): void
    {
        $this->seed();
        $this->travelTo(Carbon::today()->setTime(14, 0));
        Notification::fake();
        $staff = $this->makeUser('staff', 'Morgan Staff');
        $requester = $this->makeUser('department_user', 'Jordan Dean');
        $equipment = Equipment::factory()->create();
        $equipmentRequest = $requester->equipmentRequests()->create([
            'equipment_id' => $equipment->id,
            'quantity' => 1,
            'needed_on' => today(),
            'purpose' => 'Collect this equipment for a department activity.',
            'request_type' => 'reserve',
            'starts_at' => now()->subHours(5),
            'ends_at' => now()->subHours(4),
            'expected_return_at' => now()->addDay(),
            'status' => 'reserved',
        ]);

        $this->actingAs($staff)
            ->get(route('staff.equipment-requests', ['queue' => 'active', 'status' => 'reserved']))
            ->assertOk()
            ->assertSee('<th>Description</th>', false)
            ->assertSee('Pickup window expired')
            ->assertSee('data-mark-missed-pickup', false)
            ->assertSee('data-pickup-confirm-modal', false)
            ->assertDontSee('Add schedule note');

        $this->post(route('staff.equipment-requests.no-show', $equipmentRequest))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('equipment_requests', [
            'id' => $equipmentRequest->id,
            'status' => 'missed',
        ]);

        $this->get(route('staff.equipment-requests', ['queue' => 'active', 'status' => 'missed']))
            ->assertOk()
            ->assertSee('data-resend-missed-pickup', false)
            ->assertSee('Missed pickup');

        $this->post(route('staff.equipment-requests.notify-missed', $equipmentRequest))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        Notification::assertSentTo($requester, EquipmentRequestDecisionNotification::class, fn (EquipmentRequestDecisionNotification $notification, array $channels): bool => $notification->status === 'missed'
            && in_array('database', $channels, true)
            && in_array('mail', $channels, true));
    }

    public function test_staff_equipment_requests_page_has_the_return_requests_button_and_modal(): void
    {
        $this->seed();
        $staff = $this->makeUser('staff', 'Morgan Staff');

        $this->actingAs($staff)
            ->get(route('staff.equipment-requests'))
            ->assertOk()
            ->assertSee('data-equipment-return-requests-open', false)
            ->assertSee('Return Records')
            ->assertSee('equipment-return-icon', false)
            ->assertSee('data-equipment-return-requests-modal', false)
            ->assertSee('data-equipment-penalty-modal', false)
            ->assertSee('data-equipment-penalty-form', false);

        $this->get(route('staff.equipment'))
            ->assertOk()
            ->assertDontSee('data-equipment-return-requests-open', false);
    }

    public function test_accepted_equipment_returns_appear_in_staff_return_records(): void
    {
        $this->seed();
        $this->travelTo('2026-12-11 10:00:00');
        Notification::fake();
        $staff = $this->makeUser('staff', 'Morgan Staff');
        $requester = $this->makeUser('department_user', 'Jordan Dean');
        $equipment = Equipment::factory()->create([
            'quantity' => 2,
            'available_quantity' => 1,
            'borrowed_quantity' => 1,
            'maintenance_quantity' => 0,
        ]);
        $equipmentRequest = $requester->equipmentRequests()->create([
            'equipment_id' => $equipment->id,
            'quantity' => 1,
            'needed_on' => today()->subDays(2),
            'purpose' => 'Return record visibility test.',
            'request_type' => 'borrow',
            'starts_at' => now()->subDays(2),
            'ends_at' => now()->subDays(2)->addHours(2),
            'expected_return_at' => now()->subDay(),
            'picked_up_at' => now()->subDays(2)->addMinutes(30),
            'return_requested_at' => now()->subHour(),
            'return_note' => 'Ready for inspection.',
            'status' => 'borrowed',
        ]);

        $this->actingAs($staff)
            ->post(route('staff.equipment-requests.return', $equipmentRequest), [
                'condition' => 'Good',
                'remarks' => 'Inspected and accepted.',
            ])
            ->assertRedirect()
            ->assertSessionHas('status', 'Equipment return accepted and inventory counts updated.');

        $this->getJson(route('staff.equipment-return-requests', [
            'status' => 'returned',
            'from' => '2026-12-11',
            'to' => '2026-12-11',
        ]))
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.status', 'returned')
            ->assertJsonPath('data.0.condition', 'Good')
            ->assertJsonPath('data.0.inspection_note', 'Inspected and accepted.')
            ->assertJsonPath('data.0.fee_paid_url', route('staff.equipment-returns.fee-paid', $equipmentRequest));

        $this->assertDatabaseHas('equipment_returns', [
            'equipment_request_id' => $equipmentRequest->id,
            'condition' => 'Good',
            'remarks' => 'Inspected and accepted.',
        ]);
        Notification::assertSentTo($requester, EquipmentWorkflowNotification::class);
    }

    public function test_department_users_cannot_access_staff_return_records(): void
    {
        $this->seed();
        $departmentUser = $this->makeUser('department_user', 'Jordan Dean');

        $this->actingAs($departmentUser)
            ->getJson(route('staff.equipment-return-requests'))
            ->assertForbidden();
    }

    public function test_pickup_window_start_sends_system_and_email_notifications(): void
    {
        $this->seed();
        Notification::fake();
        $requester = $this->makeUser('department_user', 'Jordan Dean');
        $equipment = Equipment::factory()->create([
            'quantity' => 2,
            'available_quantity' => 2,
            'borrowed_quantity' => 0,
        ]);
        $equipmentRequest = $requester->equipmentRequests()->create([
            'equipment_id' => $equipment->id,
            'quantity' => 1,
            'needed_on' => today(),
            'purpose' => 'Collect this equipment for a scheduled activity.',
            'request_type' => 'reserve',
            'starts_at' => now()->subMinute(),
            'ends_at' => now()->addHour(),
            'expected_return_at' => now()->addHours(3),
            'status' => 'reserved',
        ]);

        $this->artisan('equipment:expire-reservations')->assertSuccessful();

        Notification::assertSentTo($requester, EquipmentPickupWindowNotification::class, fn (EquipmentPickupWindowNotification $notification, array $channels): bool => $notification->equipmentRequest->is($equipmentRequest)
            && in_array('database', $channels, true)
            && in_array('mail', $channels, true));
    }

    public function test_expired_pickup_window_releases_borrowed_inventory_and_emails_requester(): void
    {
        $this->seed();
        Notification::fake();
        $requester = $this->makeUser('department_user', 'Jordan Dean');
        $equipment = Equipment::factory()->create([
            'quantity' => 2,
            'available_quantity' => 1,
            'borrowed_quantity' => 1,
        ]);
        $equipmentRequest = $requester->equipmentRequests()->create([
            'equipment_id' => $equipment->id,
            'quantity' => 1,
            'needed_on' => today(),
            'purpose' => 'Collect this equipment for a scheduled activity.',
            'request_type' => 'reserve',
            'starts_at' => now()->subHours(2),
            'ends_at' => now()->subHour(),
            'expected_return_at' => now()->addHours(3),
            'pickup_deadline_at' => now()->subMinute(),
            'status' => 'borrowed',
        ]);

        $this->artisan('equipment:expire-reservations')->assertSuccessful();

        $this->assertDatabaseHas('equipment_requests', [
            'id' => $equipmentRequest->id,
            'status' => 'missed',
        ]);
        $this->assertDatabaseHas('equipment', [
            'id' => $equipment->id,
            'quantity' => 2,
            'available_quantity' => 2,
            'borrowed_quantity' => 0,
        ]);
        Notification::assertSentTo($requester, EquipmentRequestDecisionNotification::class, fn (EquipmentRequestDecisionNotification $notification, array $channels): bool => $notification->status === 'missed'
            && in_array('mail', $channels, true));
    }

    public function test_miso_can_record_return_report_suspension_and_fee(): void
    {
        $this->seed();
        Notification::fake();
        $staff = $this->makeUser('staff', 'Morgan Staff');
        $requester = $this->makeUser('department_user', 'Jordan Dean');
        $requester->update(['department' => 'MISO']);
        $equipment = Equipment::factory()->create([
            'quantity' => 2,
            'available_quantity' => 1,
            'borrowed_quantity' => 1,
        ]);
        $equipmentRequest = $requester->equipmentRequests()->create([
            'equipment_id' => $equipment->id,
            'quantity' => 1,
            'needed_on' => today(),
            'purpose' => 'Return this overdue equipment.',
            'request_type' => 'borrow',
            'starts_at' => now()->subDays(4),
            'ends_at' => now()->subDay(),
            'expected_return_at' => now()->subDay(),
            'picked_up_at' => now()->subDays(4),
            'status' => 'borrowed',
        ]);

        $this->actingAs($staff)
            ->post(route('staff.equipment-returns.report', $equipmentRequest), [
                'reason' => 'Overdue return',
                'note' => 'Returned late after the deadline.',
                'suspension_until' => now()->addDays(3)->format('Y-m-d\TH:i'),
                'penalty_fee' => '150.00',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('equipment_requests', [
            'id' => $equipmentRequest->id,
            'return_report_reason' => 'Overdue return: Returned late after the deadline.',
            'penalty_department' => 'MISO',
            'penalty_fee_amount' => 150,
        ]);
        Notification::assertSentTo(
            $requester,
            EquipmentWorkflowNotification::class,
            fn (EquipmentWorkflowNotification $notification, array $channels): bool => in_array('database', $channels, true)
                && in_array('mail', $channels, true),
        );

        $this->post(route('staff.equipment-returns.fee-paid', $equipmentRequest))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertNotNull($equipmentRequest->fresh()->penalty_fee_paid_at);
    }

    public function test_department_return_request_requires_miso_acceptance_and_updates_both_performance_records(): void
    {
        $this->seed();
        Notification::fake();
        $staff = $this->makeUser('staff', 'Morgan Staff');
        $admin = $this->makeUser('admin', 'Casey Admin');
        $requester = $this->makeUser('department_user', 'Jordan Dean');
        $requester->update(['department' => 'MISO', 'position' => 'Dean']);
        $equipment = Equipment::factory()->create([
            'name' => 'Returnable Projector',
            'quantity' => 3,
            'available_quantity' => 2,
            'borrowed_quantity' => 1,
        ]);
        $equipmentRequest = $requester->equipmentRequests()->create([
            'equipment_id' => $equipment->id,
            'quantity' => 1,
            'needed_on' => today(),
            'purpose' => 'Use this projector for a department activity.',
            'request_type' => 'borrow',
            'starts_at' => now()->subHours(2),
            'ends_at' => now()->addHours(2),
            'expected_return_at' => now()->addHours(2),
            'picked_up_at' => now()->subHours(2),
            'status' => 'borrowed',
        ]);

        $this->actingAs($requester)
            ->post(route('department.equipment.requests.return', $equipmentRequest), ['note' => 'Ready for inspection.'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($staff)
            ->get(route('staff.equipment-requests', ['queue' => 'active']))
            ->assertOk()
            ->assertSee('data-return-open', false)
            ->assertDontSee('Department return note');

        $this->assertDatabaseHas('equipment_requests', [
            'id' => $equipmentRequest->id,
            'status' => 'borrowed',
            'return_note' => 'Ready for inspection.',
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $requester->id,
            'action' => 'Equipment Return Requested',
            'related_id' => $equipmentRequest->id,
        ]);

        $this->actingAs($staff)
            ->post(route('staff.equipment-requests.return', $equipmentRequest), [
                'condition' => 'Needs Maintenance',
                'remarks' => 'One unit needs inspection.',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('equipment_requests', [
            'id' => $equipmentRequest->id,
            'status' => 'returned',
        ]);
        $this->assertDatabaseHas('equipment_returns', [
            'equipment_request_id' => $equipmentRequest->id,
            'condition' => 'Needs Maintenance',
            'remarks' => 'One unit needs inspection.',
        ]);
        $this->assertDatabaseHas('equipment', [
            'id' => $equipment->id,
            'quantity' => 3,
            'available_quantity' => 2,
            'borrowed_quantity' => 0,
            'maintenance_quantity' => 1,
        ]);

        $this->actingAs($admin)
            ->getJson(route('admin.users.performance', [
                'target' => 'department',
                'search' => $equipment->name,
            ]))
            ->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonFragment(['status' => 'Return requested'])
            ->assertJsonFragment(['status' => 'Returned']);
    }

    public function test_staff_equipment_request_report_filters_by_department_role_and_exports_records(): void
    {
        $this->seed();
        $requester = $this->makeUser('department_user', 'Jordan Dean');
        $requester->update(['department' => 'MISO', 'position' => 'Dean']);
        $equipment = Equipment::factory()->create(['name' => 'Report Camera']);
        $requester->equipmentRequests()->create([
            'equipment_id' => $equipment->id,
            'quantity' => 1,
            'needed_on' => today(),
            'purpose' => 'Use this camera for a department activity.',
            'request_type' => 'borrow',
            'starts_at' => now()->addHour(),
            'ends_at' => now()->addHours(2),
            'expected_return_at' => now()->addHours(3),
            'status' => 'pending',
        ]);
        $staff = $this->makeUser('staff', 'Morgan Staff');
        $range = ['from' => today()->toDateString(), 'to' => today()->toDateString(), 'department' => 'MISO', 'role' => 'Dean'];

        $this->actingAs($staff)
            ->getJson(route('staff.equipment-requests.report-data', $range))
            ->assertOk()
            ->assertJsonPath('metrics.total_requests', 1)
            ->assertJsonPath('metrics.deans', 1)
            ->assertJsonPath('records.data.0.equipment', 'Report Camera')
            ->assertJsonPath('records.data.0.status', 'Pending');

        $csvResponse = $this->get(route('staff.equipment-requests.report-export', $range));
        $csvResponse->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('Report Camera', $csvResponse->streamedContent());
    }

    public function test_overdue_equipment_sends_hourly_reminders_and_delays_conflicting_pickups(): void
    {
        $this->seed();
        $this->travelTo(Carbon::parse('2026-12-10 10:00:00'));
        Notification::fake();
        $staff = $this->makeUser('staff', 'Morgan Staff');
        $borrower = $this->makeUser('department_user', 'Jordan Dean');
        $reservationOwner = $this->makeUser('department_user', 'Taylor Dean');
        $equipment = Equipment::factory()->create([
            'name' => 'Overdue Camera',
            'quantity' => 1,
            'available_quantity' => 0,
            'borrowed_quantity' => 1,
        ]);
        $overdueRequest = $borrower->equipmentRequests()->create([
            'equipment_id' => $equipment->id,
            'quantity' => 1,
            'needed_on' => today(),
            'purpose' => 'Use the camera for a department activity.',
            'request_type' => 'borrow',
            'starts_at' => now()->subDay(),
            'ends_at' => now()->subHours(3),
            'expected_return_at' => now()->subHours(2),
            'picked_up_at' => now()->subDay(),
            'status' => 'borrowed',
        ]);
        $reservation = $reservationOwner->equipmentRequests()->create([
            'equipment_id' => $equipment->id,
            'quantity' => 1,
            'needed_on' => today(),
            'purpose' => 'Use the camera for a scheduled activity.',
            'request_type' => 'reserve',
            'starts_at' => now()->addMinutes(30),
            'ends_at' => now()->addHours(2),
            'expected_return_at' => now()->addHours(3),
            'status' => 'reserved',
        ]);

        $this->artisan('equipment:process-overdue-returns')->assertSuccessful();

        $this->assertDatabaseHas('equipment_requests', [
            'id' => $overdueRequest->id,
            'overdue_reminded_at' => now()->toDateTimeString(),
            'expected_return_at' => now()->subHours(2)->toDateTimeString(),
        ]);
        $this->assertDatabaseHas('equipment_requests', [
            'id' => $reservation->id,
            'starts_at' => now()->addHours(1)->addMinutes(30)->toDateTimeString(),
            'expected_return_at' => now()->addHours(4)->toDateTimeString(),
            'overdue_schedule_adjusted_at' => now()->toDateTimeString(),
        ]);
        $this->assertDatabaseHas('equipment_request_extensions', [
            'equipment_request_id' => $reservation->id,
            'processed_by' => null,
            'expected_return_at' => now()->addHours(4)->toDateTimeString(),
        ]);
        Notification::assertSentTo($borrower, EquipmentOverdueReminderNotification::class, fn (EquipmentOverdueReminderNotification $notification, array $channels): bool => in_array('database', $channels, true)
            && in_array('mail', $channels, true));
        Notification::assertSentTo($staff, EquipmentOverdueReminderNotification::class, fn (EquipmentOverdueReminderNotification $notification, array $channels): bool => in_array('database', $channels, true)
            && in_array('mail', $channels, true));
        Notification::assertSentTo($reservationOwner, EquipmentWorkflowNotification::class);

        $this->artisan('equipment:process-overdue-returns')->assertSuccessful();

        $this->assertDatabaseHas('equipment_requests', [
            'id' => $overdueRequest->id,
            'overdue_reminded_at' => now()->toDateTimeString(),
        ]);
        $this->assertDatabaseHas('equipment_requests', [
            'id' => $reservation->id,
            'starts_at' => now()->addHours(1)->addMinutes(30)->toDateTimeString(),
        ]);

        $this->travel(1)->hour();
        $this->artisan('equipment:process-overdue-returns')->assertSuccessful();
        $this->assertDatabaseHas('equipment_requests', [
            'id' => $overdueRequest->id,
            'overdue_reminded_at' => now()->toDateTimeString(),
        ]);
        $this->assertDatabaseHas('equipment_requests', [
            'id' => $reservation->id,
            'starts_at' => now()->addHours(1)->addMinutes(30)->toDateTimeString(),
        ]);
    }

    public function test_staff_equipment_request_queue_can_filter_to_overdue_borrowings(): void
    {
        $this->seed();
        $staff = $this->makeUser('staff', 'Morgan Staff');
        $requester = $this->makeUser('department_user', 'Jordan Dean');
        $equipment = Equipment::factory()->create();
        $overdueRequest = $requester->equipmentRequests()->create([
            'equipment_id' => $equipment->id,
            'quantity' => 1,
            'needed_on' => today(),
            'purpose' => 'Use this equipment for a department activity.',
            'request_type' => 'borrow',
            'starts_at' => now()->subDays(2),
            'ends_at' => now()->subDay(),
            'expected_return_at' => now()->subHour(),
            'picked_up_at' => now()->subDays(2),
            'status' => 'borrowed',
        ]);
        $requester->equipmentRequests()->create([
            'equipment_id' => $equipment->id,
            'quantity' => 1,
            'needed_on' => today(),
            'purpose' => 'Use this equipment for a later activity.',
            'request_type' => 'borrow',
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addHour(),
            'expected_return_at' => now()->addHours(2),
            'picked_up_at' => now()->subHour(),
            'status' => 'borrowed',
        ]);

        $this->actingAs($staff)
            ->get(route('staff.equipment-requests', ['queue' => 'active', 'status' => 'overdue']))
            ->assertOk()
            ->assertSee('data-equipment-staff-filters', false)
            ->assertDontSee('data-return-open', false)
            ->assertDontSee('data-violation-open', false)
            ->assertSee('data-extension-violation-open', false)
            ->assertSee('data-return-countdown', false)
            ->assertDontSee('Apply filters')
            ->assertSee('data-equipment-queue-panel="active"', false)
            ->assertSee('BR-'.str_pad((string) $overdueRequest->id, 4, '0', STR_PAD_LEFT))
            ->assertDontSee('Use this equipment for a later activity.');

        $this->getJson(route('staff.equipment-schedule', ['month' => today()->format('Y-m')]))
            ->assertOk()
            ->assertJsonFragment([
                'date' => today()->toDateString(),
                'status' => 'overdue',
            ]);
    }

    public function test_department_users_cannot_confirm_equipment_handover_themselves(): void
    {
        $this->seed();
        $requester = $this->makeUser('department_user', 'Jordan Dean');
        $equipment = Equipment::factory()->create([
            'condition' => 'Damaged',
            'availability_status' => 'maintenance',
            'available_quantity' => 1,
        ]);
        $equipmentRequest = $requester->equipmentRequests()->create([
            'equipment_id' => $equipment->id,
            'quantity' => 1,
            'needed_on' => today(),
            'purpose' => 'Collect this equipment for a scheduled activity.',
            'request_type' => 'borrow',
            'starts_at' => now()->subMinutes(10),
            'ends_at' => now()->addMinutes(50),
            'expected_return_at' => now()->addHour(),
            'pickup_deadline_at' => now()->addMinutes(50),
            'status' => 'reserved',
        ]);

        $this->actingAs($requester)
            ->post('/department/equipment-requests/'.$equipmentRequest->id.'/pickup')
            ->assertNotFound();

        $this->assertDatabaseHas('equipment_requests', [
            'id' => $equipmentRequest->id,
            'status' => 'reserved',
        ]);
    }

    public function test_admin_equipment_report_compares_borrowing_and_exports_csv(): void
    {
        $this->seed();
        $this->travelTo(Carbon::today()->setTime(12, 0));
        $admin = $this->makeUser('admin', 'Casey Admin');
        $requester = $this->makeUser('department_user', 'Jordan Dean');
        $equipment = Equipment::factory()->create(['quantity' => 4]);
        $requester->equipmentRequests()->create([
            'equipment_id' => $equipment->id,
            'quantity' => 2,
            'needed_on' => today(),
            'purpose' => 'Use for an approved scheduled activity.',
            'request_type' => 'borrow',
            'status' => 'returned',
            'picked_up_at' => now()->subHour(),
        ]);

        $this->actingAs($admin)
            ->getJson(route('admin.equipment-reports.data', ['period' => 'daily']))
            ->assertOk()
            ->assertJsonPath('comparison.current_borrowed', 1)
            ->assertJsonPath('metrics.borrowed_units', 2)
            ->assertJsonPath('metrics.borrowers', 1)
            ->assertJsonPath('top_equipment.0.name', $equipment->name);

        $csvResponse = $this->get(route('admin.equipment-reports.export', ['period' => 'daily']))
            ->assertDownload('equipment-performance-'.today()->toDateString().'-to-'.today()->toDateString().'.csv');
        $this->assertStringContainsString($equipment->name, $csvResponse->streamedContent());
    }

    public function test_staff_with_equipment_management_permission_can_view_equipment_reports(): void
    {
        $this->seed();
        $staff = $this->makeUser('staff', 'Morgan Staff');

        $this->actingAs($staff)
            ->get(route('staff.equipment'))
            ->assertOk()
            ->assertSee('data-equipment-report-open', false)
            ->assertSee('/staff/equipment-reports/data', false);

        $this->actingAs($staff)
            ->getJson(route('staff.equipment-reports.data', ['period' => 'daily']))
            ->assertOk()
            ->assertJsonPath('metrics.equipment_records', 0);

        $this->get(route('staff.equipment-reports.export', ['period' => 'daily']))
            ->assertDownload('equipment-performance-'.today()->toDateString().'-to-'.today()->toDateString().'.csv');
    }

    public function test_staff_equipment_edits_are_included_in_admin_performance_reports(): void
    {
        $this->seed();
        $staff = $this->makeUser('staff', 'Morgan Staff');
        $admin = $this->makeUser('admin', 'Casey Admin');
        $equipment = Equipment::factory()->create([
            'category' => 'Audio-Visual Equipment',
        ]);

        $this->actingAs($staff)
            ->put(route('staff.equipment.update', $equipment), [
                'name' => 'Updated Projector',
                'description' => 'Updated by MISO staff.',
                'category' => $equipment->category,
                'quantity' => 2,
                'maintenance_quantity' => 0,
                'condition' => 'Good',
                'availability_status' => 'available',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('equipment', [
            'id' => $equipment->id,
            'name' => 'Updated Projector',
        ]);

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $staff->id,
            'role' => 'staff',
            'action' => 'Equipment Updated',
            'related_type' => Equipment::class,
            'related_id' => $equipment->id,
        ]);

        $this->actingAs($admin)
            ->getJson(route('admin.users.performance', [
                'target' => 'staff',
                'search' => 'Updated Projector',
            ]))
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('records.0.user_name', 'Morgan Staff')
            ->assertJsonPath('records.0.type', 'Equipment')
            ->assertJsonPath('records.0.status', 'Updated')
            ->assertJsonPath('records.0.record_name', 'Updated Projector');
    }

    public function test_staff_equipment_schedule_calendar_lists_monthly_department_bookings(): void
    {
        $this->seed();
        $staff = $this->makeUser('staff', 'Morgan Staff');
        $requester = $this->makeUser('department_user', 'Jordan Dean');
        $equipment = Equipment::factory()->create(['name' => 'Calendar Projector']);
        $bookingDate = now()->addDays(3);

        $requester->equipmentRequests()->create([
            'equipment_id' => $equipment->id,
            'quantity' => 2,
            'needed_on' => $bookingDate->toDateString(),
            'purpose' => 'Use this projector for a scheduled department activity.',
            'request_type' => 'reserve',
            'starts_at' => $bookingDate->copy()->setTime(8, 0),
            'ends_at' => $bookingDate->copy()->setTime(10, 0),
            'expected_return_at' => $bookingDate->copy()->setTime(11, 0),
            'status' => 'reserved',
        ]);

        $this->actingAs($staff)
            ->getJson(route('staff.equipment-schedule', ['month' => $bookingDate->format('Y-m')]))
            ->assertOk()
            ->assertJsonPath('0.date', $bookingDate->toDateString())
            ->assertJsonPath('0.equipment', 'Calendar Projector')
            ->assertJsonPath('0.department', 'Information Technology')
            ->assertJsonPath('0.request_type', 'reserve')
            ->assertJsonPath('0.status', 'reserved')
            ->assertJsonPath('0.start_time', '8:00 AM');
    }

    public function test_department_users_can_toggle_persistent_equipment_favorites(): void
    {
        $this->seed();
        $departmentUser = $this->makeUser('department_user', 'Jordan Dean');
        $staff = $this->makeUser('staff', 'Morgan Staff');
        $equipment = Equipment::factory()->create([
            'name' => 'Favorite Projector',
            'is_public' => true,
            'voided_at' => null,
        ]);
        $otherEquipment = Equipment::factory()->create([
            'name' => 'Not a favorite projector',
            'is_public' => true,
            'voided_at' => null,
        ]);

        $this->actingAs($departmentUser)
            ->get(route('department.equipment'))
            ->assertOk()
            ->assertSee('Favorite Projector')
            ->assertSee('Add Favorite Projector to favorites');

        $this->post(route('department.equipment.favorites.toggle', $equipment))
            ->assertRedirect();
        $this->assertDatabaseHas('equipment_favorites', [
            'user_id' => $departmentUser->id,
            'equipment_id' => $equipment->id,
        ]);

        $this->actingAs($departmentUser)
            ->get(route('department.equipment', ['favorites' => '1']))
            ->assertOk()
            ->assertSee('Favorite Projector')
            ->assertDontSee('Not a favorite projector');

        $this->post(route('department.equipment.favorites.toggle', $equipment))
            ->assertRedirect();
        $this->assertDatabaseMissing('equipment_favorites', [
            'user_id' => $departmentUser->id,
            'equipment_id' => $equipment->id,
        ]);

        $this->actingAs($staff)
            ->post(route('department.equipment.favorites.toggle', $equipment))
            ->assertForbidden();
    }

    private function makeUser(string $roleSlug, string $name): User
    {
        $role = Role::query()->where('slug', $roleSlug)->firstOrFail();

        return User::factory()->create([
            'name' => $name,
            'role' => $roleSlug,
            'role_id' => $role->id,
            'department' => $roleSlug === 'department_user' ? 'Information Technology' : 'MISO',
            'username' => strtolower(str_replace(' ', '-', $name)),
            'account_id' => strtoupper(str_replace(' ', '-', $name)),
            'employee_id' => strtoupper(str_replace(' ', '-', $name)),
            'status' => 'active',
            'account_status' => 'active',
            'must_change_password' => false,
        ]);
    }
}
