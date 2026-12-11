<?php

namespace Tests\Feature;

use App\Models\Equipment;
use App\Models\Event;
use App\Models\EventRequest;
use App\Models\Role;
use App\Models\User;
use App\Notifications\EventAnnouncementNotification;
use App\Notifications\EventRequestDecisionNotification;
use App\Notifications\EventRequestSubmittedNotification;
use App\Support\SystemSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EventRequestWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_department_user_can_submit_event_request_and_staff_receive_notification(): void
    {
        $this->seed();
        Notification::fake();
        Storage::fake('local');
        $departmentUser = $this->makeUser('department_user', 'Jordan Dean', 'ICS');
        $staff = $this->makeUser('staff', 'Morgan Staff', 'MISO');

        $this->actingAs($departmentUser)
            ->post(route('event.request.store'), $this->requestData())
            ->assertRedirect(route('department.approved-events', ['date' => now()->addDays(3)->toDateString()]))
            ->assertSessionHas('status');

        $this->assertDatabaseHas('event_requests', [
            'user_id' => $departmentUser->id,
            'title' => 'Systems Week',
            'department' => 'ICS',
            'venue' => 'University Auditorium',
            'status' => 'pending',
        ]);
        $this->get(route('department.approved-events', ['date' => now()->addDays(3)->toDateString()]))
            ->assertOk()
            ->assertSee('data-request-success-toast', false)
            ->assertSee('Edit Request');
        Notification::assertSentTo($staff, EventRequestSubmittedNotification::class);
    }

    public function test_admin_event_categories_and_advance_booking_limit_are_applied_to_department_requests(): void
    {
        $this->seed();
        Storage::fake('local');
        $departmentUser = $this->makeUser('department_user', 'Jordan Dean', 'ICS');
        $admin = $this->makeUser('admin', 'Taylor Administrator', 'MISO');
        app(SystemSettings::class)->update([
            'events' => [
                'categories' => ['Workshop'],
                'minimum_advance_booking_days' => 5,
            ],
        ], $admin);

        $this->actingAs($departmentUser)
            ->get(route('department.approved-events'))
            ->assertOk()
            ->assertSee('Workshop')
            ->assertDontSee('value="Academic"', false);

        $this->post(route('event.request.store'), $this->requestData(['category' => 'Academic']))
            ->assertSessionHasErrors(['category']);

        $this->post(route('event.request.store'), $this->requestData(['category' => 'Workshop']))
            ->assertSessionHasErrors(['event_date']);

        $this->assertDatabaseCount('event_requests', 0);
    }

    public function test_department_approved_events_page_has_a_request_modal_and_handles_an_empty_equipment_catalog(): void
    {
        $this->seed();
        $departmentUser = $this->makeUser('department_user', 'Jordan Dean', 'ICS');

        $this->actingAs($departmentUser)
            ->get(route('department.approved-events'))
            ->assertOk()
            ->assertSee('Create Request')
            ->assertSee('Event Information')
            ->assertSee('Schedule and Venue')
            ->assertSee('Equipment Requirements')
            ->assertSee('Supporting Documents *')
            ->assertSee('Upload Supporting Letter *')
            ->assertSee('No equipment is currently available to request.')
            ->assertSee('name="expected_participants"', false)
            ->assertSee('name="supporting_files[]"', false)
            ->assertSee('multiple data-supporting-files required', false)
            ->assertSee('Profile Settings')
            ->assertSee('href="'.route('profile.settings').'"', false)
            ->assertSee('Auditorium')
            ->assertSee('Gymnasium')
            ->assertSee('AVR (Audio-Visual Room)')
            ->assertSee('Laboratory')
            ->assertSee('Outdoor Area')
            ->assertSee('value="__other"', false)
            ->assertDontSee('Supporting Documents Optional');
    }

    public function test_department_schedule_shows_an_edit_action_for_the_users_pending_request(): void
    {
        $this->seed();
        $departmentUser = $this->makeUser('department_user', 'Jordan Dean', 'ICS');
        $eventRequest = $this->createEventRequest($departmentUser);

        $this->actingAs($departmentUser)
            ->get(route('department.approved-events', ['date' => $eventRequest->starts_at->toDateString()]))
            ->assertOk()
            ->assertSee('Edit Request')
            ->assertSee('data-request-id="'.$eventRequest->id.'"', false)
            ->assertSee('data-request-submit-label', false);
    }

    public function test_department_user_can_edit_and_resubmit_a_rejected_request_from_its_schedule_card(): void
    {
        $this->seed();
        Notification::fake();
        $departmentUser = $this->makeUser('department_user', 'Jordan Dean', 'ICS');
        $staff = $this->makeUser('staff', 'Morgan Staff', 'MISO');
        $eventRequest = $this->createEventRequest($departmentUser, [
            'status' => 'rejected',
            'processed_by' => $staff->id,
            'processed_at' => now(),
            'remarks' => 'Choose another venue.',
        ]);
        $selectedDate = $eventRequest->starts_at->toDateString();

        $this->actingAs($departmentUser)
            ->get(route('department.approved-events', ['date' => $selectedDate]))
            ->assertOk()
            ->assertSee('Rejected')
            ->assertSee('status-rejected', false)
            ->assertSee('has-rejected', false)
            ->assertSee('data-request-status="rejected"', false)
            ->assertSee('MISO note:')
            ->assertSee('Choose another venue.')
            ->assertSee('Edit &amp; Resubmit', false)
            ->assertSee('class="badge rejected"', false)
            ->assertDontSee('Remind MISO');

        $newSchedule = now()->addDays(6)->startOfHour();
        $this->put(route('department.event-requests.update', $eventRequest), $this->requestData([
            'title' => 'Revised Forum Request',
            'event_date' => $newSchedule->toDateString(),
            'start_time' => $newSchedule->format('H:i'),
            'end_time' => $newSchedule->copy()->addHour()->format('H:i'),
            'expected_participants' => 120,
            'supporting_files' => [],
        ]))
            ->assertRedirect(route('department.approved-events', ['date' => $newSchedule->toDateString()]))
            ->assertSessionHas('status', 'Your revised event request was resubmitted successfully and is pending MISO approval.');

        $updatedRequest = $eventRequest->fresh();
        $this->assertSame('Revised Forum Request', $updatedRequest->title);
        $this->assertSame('pending', $updatedRequest->status);
        $this->assertNull($updatedRequest->remarks);
        $this->assertNull($updatedRequest->processed_by);
        $this->assertNull($updatedRequest->processed_at);
        Notification::assertSentTo(
            $staff,
            EventRequestSubmittedNotification::class,
            fn (EventRequestSubmittedNotification $notification): bool => $notification->requestId === $eventRequest->id
                && ! $notification->isReminder,
        );
    }

    public function test_resubmitting_a_rejected_request_respects_the_pending_request_limit(): void
    {
        $this->seed();
        $departmentUser = $this->makeUser('department_user', 'Jordan Dean', 'ICS');
        foreach (range(1, 5) as $index) {
            $this->createEventRequest($departmentUser, [
                'title' => "Pending Request {$index}",
                'status' => 'pending',
            ]);
        }
        $rejectedRequest = $this->createEventRequest($departmentUser, ['status' => 'rejected']);
        $newSchedule = now()->addDays(6)->startOfHour();

        $this->actingAs($departmentUser)
            ->put(route('department.event-requests.update', $rejectedRequest), $this->requestData([
                'event_date' => $newSchedule->toDateString(),
                'start_time' => $newSchedule->format('H:i'),
                'end_time' => $newSchedule->copy()->addHour()->format('H:i'),
                'expected_participants' => 120,
                'supporting_files' => [],
            ]))
            ->assertSessionHasErrors([
                'event' => 'You already have five pending event requests. Wait until MISO approves or rejects at least one before submitting another.',
            ]);

        $this->assertSame('rejected', $rejectedRequest->fresh()->status);
    }

    public function test_department_user_can_remind_staff_about_the_same_pending_request_without_creating_a_duplicate(): void
    {
        $this->seed();
        Notification::fake();
        $departmentUser = $this->makeUser('department_user', 'Jordan Dean', 'ICS');
        $staff = $this->makeUser('staff', 'Morgan Staff', 'MISO');
        $eventRequest = $this->createEventRequest($departmentUser);

        $this->actingAs($departmentUser);
        for ($reminder = 1; $reminder <= 5; $reminder++) {
            $response = $this->post(route('department.event-requests.remind', $eventRequest));
            $response->assertRedirect(route('department.approved-events', ['date' => $eventRequest->starts_at->toDateString()]));

            if ($reminder < 5) {
                $response->assertSessionHas('status', fn (string $status): bool => str_contains($status, "Reminder {$reminder} of 5"));
            } else {
                $response->assertSessionHas('reminder-limit.message');
            }
        }

        $this->get(route('department.approved-events', ['date' => $eventRequest->starts_at->toDateString()]))
            ->assertOk()
            ->assertSee('Reminder limit reached')
            ->assertSee('5/5')
            ->assertSee('Contact MISO via Gmail')
            ->assertSee('data-reminder-countdown', false);

        $this->post(route('department.event-requests.remind', $eventRequest))
            ->assertRedirect(route('department.approved-events', ['date' => $eventRequest->starts_at->toDateString()]))
            ->assertSessionHas('reminder-limit.message');

        $this->assertDatabaseCount('event_requests', 1);
        Notification::assertSentTo(
            $staff,
            EventRequestSubmittedNotification::class,
            fn (EventRequestSubmittedNotification $notification): bool => $notification->requestId === $eventRequest->id
                && $notification->isReminder
                && $notification->toArray($staff)['is_reminder'] === true,
        );

        $this->travel(30)->minutes();
        $this->post(route('department.event-requests.remind', $eventRequest))
            ->assertRedirect(route('department.approved-events', ['date' => $eventRequest->starts_at->toDateString()]))
            ->assertSessionHas('status', fn (string $status): bool => str_contains($status, 'Reminder 1 of 5'));

        $this->assertDatabaseCount('event_requests', 1);
    }

    public function test_department_user_cannot_remind_another_users_or_processed_event_request(): void
    {
        $this->seed();
        Notification::fake();
        $departmentUser = $this->makeUser('department_user', 'Jordan Dean', 'ICS');
        $otherDepartmentUser = $this->makeUser('department_user', 'Taylor Faculty', 'Engineering');
        $otherRequest = $this->createEventRequest($otherDepartmentUser);
        $approvedRequest = $this->createEventRequest($departmentUser, ['status' => 'approved']);

        $this->actingAs($departmentUser)
            ->post(route('department.event-requests.remind', $otherRequest))
            ->assertNotFound();

        $this->post(route('department.event-requests.remind', $approvedRequest))
            ->assertUnprocessable();

        Notification::assertNothingSent();
    }

    public function test_department_user_can_edit_own_pending_request_and_keep_existing_supporting_documents(): void
    {
        $this->seed();
        Storage::fake('local');
        $departmentUser = $this->makeUser('department_user', 'Jordan Dean', 'ICS');
        $documentPath = UploadedFile::fake()
            ->create('original-letter.pdf', 32, 'application/pdf')
            ->store('event-request-documents', 'local');
        $eventRequest = $this->createEventRequest($departmentUser, [
            'supporting_files' => [[
                'path' => $documentPath,
                'name' => 'original-letter.pdf',
            ]],
        ]);
        $newSchedule = now()->addDays(4)->startOfHour();

        $this->actingAs($departmentUser)
            ->put(route('department.event-requests.update', $eventRequest), $this->requestData([
                'title' => 'Updated Systems Week',
                'event_date' => $newSchedule->toDateString(),
                'start_time' => $newSchedule->format('H:i'),
                'end_time' => $newSchedule->copy()->addHour()->format('H:i'),
                'expected_participants' => 120,
                'requester_remarks' => 'Please update the event setup.',
                'supporting_files' => [],
            ]))
            ->assertRedirect(route('department.approved-events', ['date' => $newSchedule->toDateString()]))
            ->assertSessionHas('status');

        $updatedRequest = $eventRequest->fresh();
        $this->assertSame('Updated Systems Week', $updatedRequest->title);
        $this->assertSame('pending', $updatedRequest->status);
        $this->assertSame(120, $updatedRequest->expected_participants);
        $this->assertSame('Please update the event setup.', $updatedRequest->requester_remarks);
        $this->assertSame('original-letter.pdf', $updatedRequest->supporting_files[0]['name']);
        Storage::disk('local')->assertExists($documentPath);
    }

    public function test_department_user_cannot_edit_a_request_into_an_already_reserved_time(): void
    {
        $this->seed();
        $departmentUser = $this->makeUser('department_user', 'Jordan Dean', 'ICS');
        $otherDepartmentUser = $this->makeUser('department_user', 'Taylor Dean', 'Engineering');
        $eventRequest = $this->createEventRequest($departmentUser, ['venue' => 'University Auditorium']);
        $reservedStart = now()->addDays(8)->startOfHour();
        $this->createEventRequest($otherDepartmentUser, [
            'venue' => 'University Auditorium',
            'starts_at' => $reservedStart,
            'ends_at' => $reservedStart->copy()->addHour(),
        ]);

        $this->actingAs($departmentUser)
            ->put(route('department.event-requests.update', $eventRequest), $this->requestData([
                'event_date' => $reservedStart->toDateString(),
                'start_time' => $reservedStart->format('H:i'),
                'end_time' => $reservedStart->copy()->addHour()->format('H:i'),
                'supporting_files' => [],
            ]))
            ->assertSessionHasErrors('venue');

        $this->assertSame('pending', $eventRequest->fresh()->status);
        $this->assertNotSame($reservedStart->toDateTimeString(), $eventRequest->fresh()->starts_at->toDateTimeString());
    }

    public function test_department_user_cannot_edit_another_users_or_processed_event_request(): void
    {
        $this->seed();
        $departmentUser = $this->makeUser('department_user', 'Jordan Dean', 'ICS');
        $otherDepartmentUser = $this->makeUser('department_user', 'Taylor Dean', 'Engineering');
        $otherRequest = $this->createEventRequest($otherDepartmentUser);
        $processedRequest = $this->createEventRequest($departmentUser, ['status' => 'approved']);

        $this->actingAs($departmentUser)
            ->put(route('department.event-requests.update', $otherRequest), [])
            ->assertNotFound();

        $this->put(route('department.event-requests.update', $processedRequest), [])
            ->assertUnprocessable();
    }

    public function test_department_event_request_saves_equipment_and_private_supporting_documents(): void
    {
        $this->seed();
        Notification::fake();
        Storage::fake('local');
        $departmentUser = $this->makeUser('department_user', 'Jordan Dean', 'ICS');
        $staff = $this->makeUser('staff', 'Morgan Staff', 'MISO');
        $equipment = Equipment::factory()->create([
            'name' => 'Portable Projector',
            'available_quantity' => 3,
            'availability_status' => 'available',
            'is_public' => true,
        ]);

        $this->actingAs($departmentUser)
            ->post(route('event.request.store'), $this->requestData([
                'expected_participants' => 120,
                'equipment' => [$equipment->id],
                'requester_remarks' => 'Please arrange the projector before 9 AM.',
                'supporting_files' => [
                    UploadedFile::fake()->create('event-proposal.pdf', 64, 'application/pdf'),
                ],
            ]))
            ->assertRedirect(route('department.approved-events', ['date' => now()->addDays(3)->toDateString()]))
            ->assertSessionHas('status');

        $eventRequest = EventRequest::query()->latest('id')->firstOrFail();
        $this->assertSame(120, $eventRequest->expected_participants);
        $this->assertSame(['Portable Projector'], $eventRequest->equipment_requirements);
        $this->assertSame('Please arrange the projector before 9 AM.', $eventRequest->requester_remarks);
        $this->assertSame('event-proposal.pdf', $eventRequest->supporting_files[0]['name']);
        Storage::disk('local')->assertExists($eventRequest->supporting_files[0]['path']);
        $this->actingAs($departmentUser)
            ->get(route('staff.events.documents.download', ['eventRequest' => $eventRequest, 'documentIndex' => 0]))
            ->assertForbidden();
        $this->actingAs($staff)
            ->get(route('staff.events'))
            ->assertOk()
            ->assertSee('data-label="Expected Participants">120</td>', false)
            ->assertSee('Portable Projector')
            ->assertSee('Please arrange the projector before 9 AM.')
            ->assertSee('event-proposal.pdf')
            ->assertSee('View description')
            ->assertSee('View');
        $this->get(route('staff.events.documents.download', ['eventRequest' => $eventRequest, 'documentIndex' => 0]))
            ->assertDownload('event-proposal.pdf');
        $this->get(route('staff.events.documents.preview', ['eventRequest' => $eventRequest, 'documentIndex' => 0]))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        Notification::assertSentTo($staff, EventRequestSubmittedNotification::class);
    }

    public function test_department_event_request_rejects_unsupported_supporting_files(): void
    {
        $this->seed();
        $departmentUser = $this->makeUser('department_user', 'Jordan Dean', 'ICS');

        $this->actingAs($departmentUser)
            ->post(route('event.request.store'), $this->requestData([
                'expected_participants' => 100,
                'supporting_files' => [
                    UploadedFile::fake()->create('malicious.exe', 10, 'application/octet-stream'),
                ],
            ]))
            ->assertSessionHasErrors('supporting_files.0');

        $this->assertDatabaseCount('event_requests', 0);
    }

    public function test_department_event_request_rejects_fewer_than_one_hundred_participants(): void
    {
        $this->seed();
        $departmentUser = $this->makeUser('department_user', 'Jordan Dean', 'ICS');

        $this->actingAs($departmentUser)
            ->post(route('event.request.store'), $this->requestData([
                'expected_participants' => 99,
            ]))
            ->assertSessionHasErrors([
                'expected_participants' => 'The expected participants field must be at least 100.',
            ]);

        $this->assertDatabaseCount('event_requests', 0);
    }

    public function test_department_event_request_requires_an_expected_participant_count(): void
    {
        $this->seed();
        $departmentUser = $this->makeUser('department_user', 'Jordan Dean', 'ICS');

        $this->actingAs($departmentUser)
            ->post(route('event.request.store'), $this->requestData([
                'expected_participants' => null,
            ]))
            ->assertSessionHasErrors('expected_participants');

        $this->assertDatabaseCount('event_requests', 0);
    }

    public function test_department_event_request_requires_at_least_one_supporting_letter(): void
    {
        $this->seed();
        $departmentUser = $this->makeUser('department_user', 'Jordan Dean', 'ICS');

        $this->actingAs($departmentUser)
            ->post(route('event.request.store'), $this->requestData([
                'supporting_files' => [],
            ]))
            ->assertSessionHasErrors('supporting_files');

        $this->assertDatabaseCount('event_requests', 0);
    }

    public function test_department_user_cannot_submit_a_sixth_pending_event_request(): void
    {
        $this->seed();
        $departmentUser = $this->makeUser('department_user', 'Jordan Dean', 'ICS');

        foreach (range(1, 5) as $index) {
            $this->createEventRequest($departmentUser, [
                'title' => "Pending Event {$index}",
                'venue' => "Venue {$index}",
                'starts_at' => now()->addDays($index + 2),
                'ends_at' => now()->addDays($index + 2)->addHour(),
            ]);
        }

        $this->actingAs($departmentUser)
            ->post(route('event.request.store'), $this->requestData())
            ->assertSessionHasErrors('event');

        $this->assertSame(5, $departmentUser->eventRequests()->where('status', 'pending')->count());
    }

    public function test_overlapping_venue_reservations_are_blocked_but_non_overlapping_times_are_allowed(): void
    {
        $this->seed();
        Storage::fake('local');
        $departmentUser = $this->makeUser('department_user', 'Jordan Dean', 'ICS');
        $otherDepartmentUser = $this->makeUser('department_user', 'Taylor Dean', 'Engineering');
        $startsAt = now()->addDays(3)->setTime(10, 0);
        $this->createEventRequest($otherDepartmentUser, [
            'venue' => 'University Auditorium',
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addHours(2),
        ]);

        $this->actingAs($departmentUser)
            ->post(route('event.request.store'), $this->requestData([
                'event_date' => $startsAt->toDateString(),
                'start_time' => $startsAt->copy()->addHour()->format('H:i'),
                'end_time' => $startsAt->copy()->addHours(3)->format('H:i'),
            ]))
            ->assertSessionHasErrors('venue');

        $this->post(route('event.request.store'), $this->requestData([
            'event_date' => $startsAt->toDateString(),
            'start_time' => $startsAt->copy()->addHours(2)->format('H:i'),
            'end_time' => $startsAt->copy()->addHours(3)->format('H:i'),
        ]))->assertRedirect(route('department.approved-events', ['date' => $startsAt->toDateString()]));

        $this->assertSame(1, $departmentUser->eventRequests()->where('status', 'pending')->count());
    }

    public function test_first_staff_approval_wins_and_later_staff_receives_a_conflict_toast(): void
    {
        $this->seed();
        Notification::fake();
        $departmentUser = $this->makeUser('department_user', 'Jordan Dean', 'ICS');
        $firstStaff = $this->makeUser('staff', 'Morgan Staff', 'MISO');
        $secondStaff = $this->makeUser('staff', 'Casey Staff', 'MISO');
        $eventRequest = $this->createEventRequest($departmentUser);

        $this->actingAs($firstStaff)
            ->post(route('staff.events.approve', $eventRequest))
            ->assertRedirect()
            ->assertSessionHas('toast', 'Event request approved. A confirmation email was sent to the requester.');

        $this->actingAs($secondStaff)
            ->post(route('staff.events.approve', $eventRequest))
            ->assertRedirect()
            ->assertSessionHas('toast', 'This event request has already been approved. Refresh the list to see the latest status.');

        $this->assertDatabaseHas('event_requests', [
            'id' => $eventRequest->id,
            'status' => 'approved',
            'processed_by' => $firstStaff->id,
        ]);
        $this->assertSame(1, Event::query()->where('event_request_id', $eventRequest->id)->count());
    }

    public function test_first_staff_rejection_cannot_be_overwritten_by_a_later_approval(): void
    {
        $this->seed();
        Notification::fake();
        $departmentUser = $this->makeUser('department_user', 'Jordan Dean', 'ICS');
        $firstStaff = $this->makeUser('staff', 'Morgan Staff', 'MISO');
        $secondStaff = $this->makeUser('staff', 'Casey Staff', 'MISO');
        $eventRequest = $this->createEventRequest($departmentUser);

        $this->actingAs($firstStaff)
            ->post(route('staff.events.reject', $eventRequest), ['reason' => 'Schedule conflict'])
            ->assertRedirect()
            ->assertSessionHas('toast', 'Event request rejected and the requester was emailed the reason.');

        $this->actingAs($secondStaff)
            ->post(route('staff.events.approve', $eventRequest))
            ->assertRedirect()
            ->assertSessionHas('toast', 'This event request has already been rejected. Refresh the list to see the latest status.');

        $this->assertDatabaseHas('event_requests', [
            'id' => $eventRequest->id,
            'status' => 'rejected',
            'processed_by' => $firstStaff->id,
        ]);
        $this->assertSame(0, Event::query()->where('event_request_id', $eventRequest->id)->count());
    }

    public function test_staff_approval_publishes_event_and_emails_requester(): void
    {
        $this->seed();
        Notification::fake();
        $departmentUser = $this->makeUser('department_user', 'Jordan Dean', 'ICS');
        $staff = $this->makeUser('staff', 'Morgan Staff', 'MISO');
        $eventRequest = $this->createEventRequest($departmentUser);

        $this->actingAs($staff)
            ->post(route('staff.events.approve', $eventRequest), ['remarks' => 'Approved'])
            ->assertRedirect()
            ->assertSessionHas('toast', 'Event request approved. A confirmation email was sent to the requester.');

        $this->assertDatabaseHas('event_requests', [
            'id' => $eventRequest->id,
            'status' => 'approved',
            'processed_by' => $staff->id,
        ]);
        $this->assertDatabaseHas('events', [
            'event_request_id' => $eventRequest->id,
            'title' => $eventRequest->title,
            'miso_approved' => true,
            'is_published' => true,
        ]);
        Notification::assertSentTo(
            $departmentUser,
            EventRequestDecisionNotification::class,
            function (EventRequestDecisionNotification $notification, array $channels) use ($departmentUser, $eventRequest): bool {
                $mail = $notification->toMail($departmentUser);
                $html = $this->renderEmailHtml($mail);
                $text = view($mail->view['text'], $mail->viewData)->render();

                return $channels === ['database', 'mail']
                    && $mail->subject === 'Event request approved: '.$eventRequest->title
                    && str_contains($html, 'APPROVED')
                    && str_contains($html, $eventRequest->title)
                    && str_contains($html, 'approved university schedule')
                    && str_contains($text, 'approved');
            },
        );
    }

    public function test_staff_event_history_only_shows_events_approved_by_the_signed_in_staff_member(): void
    {
        $this->seed();
        $this->travelTo('2026-12-10 12:00:00');
        $staff = $this->makeUser('staff', 'Morgan Staff', 'MISO');
        $newStaff = $this->makeUser('staff', 'New Staff Member', 'MISO');
        $requester = $this->makeUser('department_user', 'Jordan Dean', 'ICS');
        Event::factory()->create([
            'title' => 'Ongoing Staff Event',
            'starts_at' => now()->subMinutes(30),
            'ends_at' => now()->addMinutes(30),
        ]);
        $finishedRequest = $this->createEventRequest($requester, [
            'title' => 'Finished Staff Event',
            'starts_at' => now()->subHours(3),
            'ends_at' => now()->subHours(2),
            'status' => 'approved',
            'processed_by' => $staff->id,
            'processed_at' => now()->subHours(2),
        ]);
        Event::factory()->create([
            'event_request_id' => $finishedRequest->id,
            'title' => $finishedRequest->title,
            'starts_at' => now()->subHours(3),
            'ends_at' => now()->subHours(2),
        ]);

        $this->actingAs($staff)
            ->get(route('staff.events'))
            ->assertOk()
            ->assertSee('Pending Requests')
            ->assertSee('Approved Events')
            ->assertSee('Ongoing Staff Event')
            ->assertSee('Ongoing')
            ->assertDontSee('Finished Staff Event');

        $this->getJson(route('staff.events.history', ['search' => 'Finished Staff']))
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.title', 'Finished Staff Event');

        $this->actingAs($newStaff)
            ->getJson(route('staff.events.history'))
            ->assertOk()
            ->assertJsonPath('total', 0)
            ->assertJsonCount(0, 'data');
    }

    public function test_staff_event_announcement_notifies_only_active_department_users(): void
    {
        $this->seed();
        $staff = $this->makeUser('staff', 'Morgan Staff', 'MISO');
        $activeDepartmentUser = $this->makeUser('department_user', 'Jordan Dean', 'ICS');
        $deactivatedDepartmentUser = $this->makeUser('department_user', 'Inactive Dean', 'CAS');
        $deactivatedDepartmentUser->update(['account_status' => 'deactivated', 'status' => 'inactive']);
        $event = Event::factory()->create([
            'title' => 'University Research Forum',
            'venue' => 'North Hall',
        ]);
        Notification::fake();

        $this->actingAs($staff)
            ->post(route('staff.events.notify-department-users', $event))
            ->assertRedirect()
            ->assertSessionHas('toast', 'System notification sent to 1 active department user; 1 email sent.');

        Notification::assertSentTo(
            $activeDepartmentUser,
            EventAnnouncementNotification::class,
            fn (EventAnnouncementNotification $notification, array $channels): bool => $channels === ['database', 'mail']
                && $notification->toDatabase($activeDepartmentUser)['event_id'] === $event->id
                && $notification->toMail($activeDepartmentUser)->subject === 'Upcoming university event: '.$event->title,
        );
        Notification::assertNotSentTo(
            [$deactivatedDepartmentUser, $staff],
            EventAnnouncementNotification::class,
        );
        Notification::assertCount(1);
    }

    public function test_staff_rejection_requires_reason_and_saves_other_reason(): void
    {
        $this->seed();
        Notification::fake();
        $departmentUser = $this->makeUser('department_user', 'Jordan Dean', 'ICS');
        $staff = $this->makeUser('staff', 'Morgan Staff', 'MISO');
        $eventRequest = $this->createEventRequest($departmentUser);

        $this->actingAs($staff)
            ->post(route('staff.events.reject', $eventRequest), ['reason' => 'Other'])
            ->assertSessionHasErrors('other_reason');

        $this->post(route('staff.events.reject', $eventRequest), [
            'reason' => 'Other',
            'other_reason' => 'Please provide a revised venue plan.',
        ])->assertRedirect();

        $this->assertDatabaseHas('event_requests', [
            'id' => $eventRequest->id,
            'status' => 'rejected',
            'remarks' => 'Other: Please provide a revised venue plan.',
            'processed_by' => $staff->id,
        ]);
        Notification::assertSentTo(
            $departmentUser,
            EventRequestDecisionNotification::class,
            function (EventRequestDecisionNotification $notification, array $channels): bool {
                $mail = $notification->toMail((object) ['name' => 'Jordan Dean']);
                $html = $this->renderEmailHtml($mail);
                $text = view($mail->view['text'], $mail->viewData)->render();

                return $channels === ['database', 'mail']
                    && $mail->subject === 'Event request update: Systems Week'
                    && str_contains($html, 'NOT APPROVED')
                    && str_contains($html, 'MISO remarks:')
                    && str_contains($html, 'Other: Please provide a revised venue plan.')
                    && str_contains($text, 'Other: Please provide a revised venue plan.');
            },
        );
    }

    public function test_staff_report_is_limited_to_the_signed_in_staff_member_and_period(): void
    {
        $this->seed();
        $this->travelTo('2026-12-08 15:00:00');
        $staff = $this->makeUser('staff', 'Morgan Staff', 'MISO');
        $otherStaff = $this->makeUser('staff', 'Alex Staff', 'MISO');
        $departmentUser = $this->makeUser('department_user', 'Jordan Dean', 'ICS');
        $departmentUser->update(['user_type' => 'Dean']);
        $ownDecision = $this->createEventRequest($departmentUser, [
            'category' => 'Cultural',
            'starts_at' => now()->setTime(9, 0),
            'ends_at' => now()->setTime(11, 0),
            'status' => 'approved',
            'processed_by' => $staff->id,
            'processed_at' => now(),
        ]);
        $this->createEventRequest($departmentUser, [
            'title' => 'Rejected Event Request',
            'status' => 'rejected',
            'processed_by' => $staff->id,
            'processed_at' => now()->subMinute(),
        ]);
        $previousDayDecision = $this->createEventRequest($departmentUser, [
            'title' => 'Previous Day Decision',
            'status' => 'rejected',
            'processed_by' => $staff->id,
            'processed_at' => now()->subDay(),
        ]);
        $this->createEventRequest($departmentUser, [
            'title' => 'Other staff event',
            'status' => 'rejected',
            'processed_by' => $otherStaff->id,
            'processed_at' => now(),
        ]);

        $this->actingAs($staff)
            ->getJson(route('staff.event-reports.data', ['period' => 'daily']))
            ->assertOk()
            ->assertJsonPath('counts.approved', 1)
            ->assertJsonPath('counts.rejected', 1)
            ->assertJsonPath('analytics.period.current_count', 4)
            ->assertJsonPath('analytics.period.previous_count', 0)
            ->assertJsonPath('analytics.decisions.approved', 1)
            ->assertJsonPath('analytics.decisions.rejected', 1)
            ->assertJsonPath('analytics.roles.0.label', 'Dean')
            ->assertJsonPath('analytics.roles.0.count', 4)
            ->assertJsonPath('records.0.requester_id', $departmentUser->employee_id)
            ->assertJsonPath('records.0.requester_name', $departmentUser->name)
            ->assertJsonPath('records.0.requester_role', 'Dean')
            ->assertJsonPath('records.0.processor_name', $staff->name)
            ->assertJsonPath('records.0.processor_id', $staff->employee_id)
            ->assertJsonPath('records.0.event_type', 'Cultural')
            ->assertJsonPath('records.0.event_name', $ownDecision->title)
            ->assertJsonPath('records.0.status', 'Approved')
            ->assertJsonPath('records.0.event_date', $ownDecision->starts_at->format('M j, Y'))
            ->assertJsonPath('records.0.time_in', $ownDecision->starts_at->format('g:i A'))
            ->assertJsonPath('records.0.time_out', $ownDecision->ends_at->format('g:i A'))
            ->assertJsonCount(2, 'records')
            ->assertJsonMissing(['event_name' => $previousDayDecision->title])
            ->assertJsonPath('records.1.status', 'Rejected');

        $this->getJson(route('staff.event-reports.data', ['period' => 'weekly']))
            ->assertOk()
            ->assertJsonPath('counts.approved', 1)
            ->assertJsonPath('counts.rejected', 2)
            ->assertJsonCount(3, 'records')
            ->assertJsonPath('records.2.event_name', $previousDayDecision->title);

        $csv = $this->get(route('staff.event-reports.export', ['period' => 'daily']))
            ->assertDownload('miso-event-performance.csv')
            ->streamedContent();
        $csvRows = array_map('str_getcsv', explode("\n", trim($csv)));

        $this->assertSame([
            'Requester ID',
            'Requester Name',
            'Requester Role',
            'MISO Staff Name',
            'MISO Staff ID',
            'Event Type',
            'Event',
            'Status',
            'Event Date',
            'Time In',
            'Time Out',
        ], $csvRows[0]);
        $this->assertSame($departmentUser->employee_id, $csvRows[1][0]);
        $this->assertSame('Dean', $csvRows[1][2]);
        $this->assertSame($staff->name, $csvRows[1][3]);
        $this->assertSame($staff->employee_id, $csvRows[1][4]);
        $this->assertSame('Cultural', $csvRows[1][5]);
        $this->assertSame($ownDecision->title, $csvRows[1][6]);
        $this->assertSame('Approved', $csvRows[1][7]);
        $this->assertSame($ownDecision->starts_at->toDateString(), $csvRows[1][8]);
        $this->assertSame($ownDecision->starts_at->format('H:i'), $csvRows[1][9]);
        $this->assertSame($ownDecision->ends_at->format('H:i'), $csvRows[1][10]);
        $this->assertContains(['Requests received', '4'], $csvRows);
        $this->assertContains(['Dean', '4'], $csvRows);
        $this->assertContains(['Academic', '3'], $csvRows);
        $this->assertContains(['Cultural', '1'], $csvRows);
        $this->assertStringNotContainsString($previousDayDecision->title, $csv);

        $this->travelTo('2026-12-09 12:00:00');
        $this->getJson(route('staff.event-reports.data', ['period' => 'daily']))
            ->assertOk()
            ->assertJsonPath('counts.approved', 0)
            ->assertJsonPath('counts.rejected', 0)
            ->assertJsonPath('analytics.period.current_count', 0)
            ->assertJsonPath('analytics.period.previous_count', 4)
            ->assertJsonCount(0, 'records');

        $this->getJson(route('staff.event-reports.data', ['period' => 'weekly']))
            ->assertOk()
            ->assertJsonPath('counts.approved', 1)
            ->assertJsonPath('counts.rejected', 2)
            ->assertJsonCount(3, 'records');
    }

    public function test_admin_can_view_auditable_event_decisions_and_export_them(): void
    {
        $this->seed();
        $admin = $this->makeUser('admin', 'Casey Admin', 'MISO');
        $staff = $this->makeUser('staff', 'Morgan Staff', 'MISO');
        $departmentUser = $this->makeUser('department_user', 'Jordan Dean', 'ICS');
        $this->createEventRequest($departmentUser, [
            'title' => 'Admin Audit Event',
            'status' => 'approved',
            'processed_by' => $staff->id,
            'processed_at' => now(),
            'remarks' => 'Approved for campus use.',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.event-request-reports'))
            ->assertOk()
            ->assertSee('Admin Audit Event')
            ->assertSee('Morgan Staff')
            ->assertSee('Approved for campus use.');

        $csv = $this->get(route('admin.event-request-reports.export'))
            ->assertDownload('event-request-decisions.csv');
        $this->assertStringContainsString('Admin Audit Event', $csv->streamedContent());
    }

    public function test_staff_report_supports_monthly_and_yearly_decision_periods(): void
    {
        $this->seed();
        $this->travelTo('2026-12-08 15:00:00');
        $staff = $this->makeUser('staff', 'Morgan Staff', 'MISO');
        $departmentUser = $this->makeUser('department_user', 'Jordan Dean', 'ICS');
        $this->createEventRequest($departmentUser, [
            'title' => 'Current Month Event',
            'status' => 'approved',
            'processed_by' => $staff->id,
            'processed_at' => now(),
        ]);
        $previousMonthDecision = $this->createEventRequest($departmentUser, [
            'title' => 'Previous Month Event',
            'status' => 'rejected',
            'processed_by' => $staff->id,
            'processed_at' => now()->subMonth(),
        ]);
        $previousYearDecision = $this->createEventRequest($departmentUser, [
            'title' => 'Previous Year Event',
            'status' => 'rejected',
            'processed_by' => $staff->id,
            'processed_at' => now()->subYear(),
        ]);

        $this->actingAs($staff)
            ->getJson(route('staff.event-reports.data', ['period' => 'monthly']))
            ->assertOk()
            ->assertJsonPath('counts.approved', 1)
            ->assertJsonPath('counts.rejected', 0)
            ->assertJsonCount(1, 'records');

        $this->getJson(route('staff.event-reports.data', ['period' => 'yearly']))
            ->assertOk()
            ->assertJsonPath('counts.approved', 1)
            ->assertJsonPath('counts.rejected', 1)
            ->assertJsonCount(2, 'records')
            ->assertJsonFragment(['event_name' => $previousMonthDecision->title])
            ->assertJsonMissing(['event_name' => $previousYearDecision->title]);
    }

    public function test_department_activity_history_only_returns_the_signed_in_users_requests(): void
    {
        $this->seed();
        $departmentUser = $this->makeUser('department_user', 'Jordan Dean', 'ICS');
        $otherDepartmentUser = $this->makeUser('department_user', 'Taylor Dean', 'Engineering');
        $ownRequest = $this->createEventRequest($departmentUser, ['title' => 'My History Event']);
        $this->createEventRequest($otherDepartmentUser, ['title' => 'Other User Event']);

        $this->actingAs($departmentUser)
            ->get(route('department.dashboard'))
            ->assertOk()
            ->assertSee('Recent Activity History');

        $this->actingAs($departmentUser)
            ->getJson(route('department.activity-history', ['q' => 'History']))
            ->assertOk()
            ->assertJsonCount(1, 'records')
            ->assertJsonPath('records.0.item', $ownRequest->title)
            ->assertJsonPath('records.0.activity', 'Event request submitted');
    }

    public function test_event_request_and_staff_pages_render_the_new_workflow_controls(): void
    {
        $this->seed();
        $departmentUser = $this->makeUser('department_user', 'Jordan Dean', 'ICS');
        $staff = $this->makeUser('staff', 'Morgan Staff', 'MISO');
        $eventRequest = $this->createEventRequest($departmentUser);

        $this->actingAs($departmentUser)
            ->get(route('event.request.create'))
            ->assertOk()
            ->assertSee('Others')
            ->assertSee('data-event-start', false)
            ->assertSee('data-event-end', false)
            ->assertSee('min="100"', false);

        $this->getJson(route('event.request.availability', [
            'date' => $eventRequest->starts_at->toDateString(),
            'venue' => $eventRequest->venue,
        ]))
            ->assertOk()
            ->assertJsonPath('schedule.0.department', 'ICS')
            ->assertJsonPath('schedule.0.title', $eventRequest->title);
        $this->getJson(route('event.request.availability', [
            'date' => $eventRequest->starts_at->toDateString(),
            'venue' => $eventRequest->venue,
            'event_request_id' => $eventRequest->id,
        ]))
            ->assertOk()
            ->assertJsonCount(0, 'schedule');

        $this->actingAs($staff)
            ->get(route('staff.events'))
            ->assertOk()
            ->assertSee('View Reports')
            ->assertSee('Requester ID')
            ->assertSee('Requester Name')
            ->assertSee('Role')
            ->assertSee('Event Type')
            ->assertSee('Time In')
            ->assertSee('Time Out')
            ->assertSee('Event ID')
            ->assertSee('Event Name')
            ->assertSee('Expected Participants')
            ->assertSee('Request Remarks')
            ->assertSee('Supporting Documents')
            ->assertSee('Filter by requester role')
            ->assertSee('Filter by department')
            ->assertSee('MISO Staff Details')
            ->assertSee('<option value="daily" selected>Daily</option>', false)
            ->assertSee('data-report-current-count', false)
            ->assertSee('data-report-charts-toggle', false)
            ->assertSee('data-report-charts', false)
            ->assertSee('Confirm Event Approval')
            ->assertSee('APPROVED')
            ->assertSee('Print Report')
            ->assertDontSee('Optional approval note')
            ->assertDontSee('No event requests yet.')
            ->assertSee('Search events by title, ID, requester, department, or venue')
            ->assertSee('<button class="button-primary" type="button" data-report-open', false)
            ->assertSee('Schedule conflict')
            ->assertSee('Other');
    }

    public function test_staff_event_queue_only_lists_pending_requests_and_shows_the_navigation_count(): void
    {
        $this->seed();
        $departmentUser = $this->makeUser('department_user', 'Jordan Dean', 'ICS');
        $staff = $this->makeUser('staff', 'Morgan Staff', 'MISO');
        $this->createEventRequest($departmentUser, ['title' => 'Pending Review Event']);
        $this->createEventRequest($departmentUser, [
            'title' => 'Already Approved Event',
            'status' => 'approved',
            'processed_by' => $staff->id,
            'processed_at' => now(),
        ]);
        $this->createEventRequest($departmentUser, [
            'title' => 'Already Rejected Event',
            'status' => 'rejected',
            'processed_by' => $staff->id,
            'processed_at' => now(),
        ]);

        $this->actingAs($staff)
            ->get(route('staff.events'))
            ->assertOk()
            ->assertSee('Pending Review Event')
            ->assertDontSee('Already Approved Event')
            ->assertDontSee('Already Rejected Event')
            ->assertSee('1 pending requests')
            ->assertSee('<span class="badge pending">Pending</span>', false)
            ->assertDontSee('alert-success', false);
    }

    public function test_staff_event_requests_can_be_searched_by_title_and_event_id(): void
    {
        $this->seed();
        $departmentUser = $this->makeUser('department_user', 'Jordan Dean', 'ICS');
        $staff = $this->makeUser('staff', 'Morgan Staff', 'MISO');
        $this->createEventRequest($departmentUser, [
            'title' => 'Robotics Showcase',
            'venue' => 'Engineering Hall',
        ]);
        $otherRequest = $this->createEventRequest($departmentUser, [
            'title' => 'Cultural Night',
            'venue' => 'Activity Center',
        ]);

        $this->actingAs($staff)
            ->get(route('staff.events', ['search' => 'Robotics']))
            ->assertOk()
            ->assertSee('Robotics Showcase')
            ->assertDontSee('Cultural Night')
            ->assertSee('Search events by title, ID, requester, department, or venue');

        $this->get(route('staff.events', ['search' => 'EVT-'.str_pad((string) $otherRequest->id, 3, '0', STR_PAD_LEFT)]))
            ->assertOk()
            ->assertSee('Cultural Night')
            ->assertDontSee('Robotics Showcase');
    }

    public function test_staff_event_requests_can_be_filtered_by_requester_role_and_department(): void
    {
        $this->seed();
        $staff = $this->makeUser('staff', 'Morgan Staff', 'MISO');
        $dean = $this->makeUser('department_user', 'Jordan Dean', 'ICS');
        $dean->update(['user_type' => 'Dean']);
        $facultyMember = $this->makeUser('department_user', 'Taylor Faculty', 'ICS');
        $facultyMember->update(['user_type' => 'Faculty']);
        $otherDepartmentDean = $this->makeUser('department_user', 'Casey Dean', 'Engineering');
        $otherDepartmentDean->update(['user_type' => 'Dean']);
        $this->makeUser('department_user', 'Riley Business', 'College of Business');
        $this->createEventRequest($dean, ['title' => 'ICS Dean Request']);
        $this->createEventRequest($facultyMember, ['title' => 'ICS Faculty Request']);
        $this->createEventRequest($otherDepartmentDean, ['title' => 'Engineering Dean Request']);

        $this->actingAs($staff)
            ->get(route('staff.events', ['requester_role' => 'Dean', 'department' => 'ICS']))
            ->assertOk()
            ->assertSee('ICS Dean Request')
            ->assertDontSee('ICS Faculty Request')
            ->assertDontSee('Engineering Dean Request')
            ->assertSee('value="College of Business"', false);

        $this->get(route('staff.events', ['requester_role' => 'Faculty Member', 'department' => 'ICS']))
            ->assertOk()
            ->assertSee('ICS Faculty Request')
            ->assertDontSee('ICS Dean Request');
    }

    public function test_staff_approved_events_can_be_searched_and_filtered_by_department_type_and_venue(): void
    {
        $this->seed();
        $staff = $this->makeUser('staff', 'Morgan Staff', 'MISO');
        Event::factory()->create([
            'title' => 'Searchable Research Forum',
            'organizing_department' => 'College of Engineering',
            'category' => 'Research',
            'venue' => 'North Hall',
        ]);
        Event::factory()->create([
            'title' => 'Searchable Research Forum Other Department',
            'organizing_department' => 'College of Arts',
            'category' => 'Research',
            'venue' => 'North Hall',
        ]);
        Event::factory()->create([
            'title' => 'Searchable Academic Forum',
            'organizing_department' => 'College of Engineering',
            'category' => 'Academic',
            'venue' => 'North Hall',
        ]);
        Event::factory()->create([
            'title' => 'Searchable Research Forum Other Venue',
            'organizing_department' => 'College of Engineering',
            'category' => 'Research',
            'venue' => 'South Hall',
        ]);

        $this->actingAs($staff)
            ->get(route('staff.events', [
                'event_queue' => 'approved',
                'approved_search' => 'Searchable',
                'approved_department' => 'College of Engineering',
                'approved_category' => 'Research',
                'approved_venue' => 'North Hall',
            ]))
            ->assertOk()
            ->assertSee('Searchable Research Forum')
            ->assertDontSee('Searchable Research Forum Other Department')
            ->assertDontSee('Searchable Academic Forum')
            ->assertDontSee('Searchable Research Forum Other Venue')
            ->assertSee('name="approved_department"', false)
            ->assertSee('data-staff-event-queue-panel="approved"', false)
            ->assertViewHas('selectedEventQueue', 'approved')
            ->assertViewHas('approvedEvents', fn ($events): bool => $events->total() === 1);
    }

    public function test_staff_can_preview_docx_supporting_documents_inside_the_system(): void
    {
        $this->seed();
        Storage::fake('local');
        $staff = $this->makeUser('staff', 'Morgan Staff', 'MISO');
        $departmentUser = $this->makeUser('department_user', 'Jordan Dean', 'ICS');
        $temporaryFile = tempnam(sys_get_temp_dir(), 'event-request-docx-');
        $this->assertNotFalse($temporaryFile);

        if (! is_string($temporaryFile)) {
            return;
        }

        try {
            $archive = new \ZipArchive;
            $this->assertTrue($archive->open($temporaryFile, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true);
            $this->assertTrue($archive->addFromString(
                'word/document.xml',
                '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"><w:body><w:p><w:r><w:rPr><w:b/></w:rPr><w:t>Proposal preview content</w:t></w:r><w:r><w:drawing><wp:inline><wp:extent cx="952500" cy="952500"/><wp:docPr id="1" name="Letterhead" descr="Uploaded letterhead"/><a:graphic><a:graphicData><a:blip r:embed="rIdImage"/></a:graphicData></a:graphic></wp:inline></w:drawing></w:r></w:p><w:tbl><w:tr><w:tc><w:p><w:r><w:t>Agenda table content</w:t></w:r></w:p></w:tc></w:tr></w:tbl></w:body></w:document>',
            ));
            $this->assertTrue($archive->addFromString(
                'word/_rels/document.xml.rels',
                '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rIdImage" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/image1.png"/></Relationships>',
            ));
            $this->assertTrue($archive->addFromString(
                'word/media/image1.png',
                base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/l2cAAAAASUVORK5CYII=', true),
            ));
            $this->assertTrue($archive->addFromString(
                'word/header1.xml',
                '<?xml version="1.0"?><w:hdr xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:p><w:r><w:t>Official letterhead</w:t></w:r></w:p></w:hdr>',
            ));
            $this->assertTrue($archive->close());
            $documentContents = file_get_contents($temporaryFile);
            $this->assertIsString($documentContents);

            if (! is_string($documentContents)) {
                return;
            }

            $documentPath = 'event-request-documents/proposal.docx';
            Storage::disk('local')->put($documentPath, $documentContents);
            $eventRequest = $this->createEventRequest($departmentUser, [
                'supporting_files' => [[
                    'path' => $documentPath,
                    'name' => 'proposal.docx',
                ]],
            ]);

            $this->actingAs($staff)
                ->get(route('staff.events.documents.preview', ['eventRequest' => $eventRequest, 'documentIndex' => 0]))
                ->assertOk()
                ->assertSee('proposal.docx')
                ->assertSee('Proposal preview content')
                ->assertSee('Official letterhead')
                ->assertSee('Agenda table content')
                ->assertSee('font-weight:bold', false)
                ->assertSee('<table class="document-table">', false)
                ->assertSee('data:image/png;base64,', false)
                ->assertSee('alt="Uploaded letterhead"', false);
        } finally {
            if (is_file($temporaryFile)) {
                unlink($temporaryFile);
            }
        }
    }

    private function makeUser(string $roleSlug, string $name, string $department): User
    {
        $role = Role::where('slug', $roleSlug)->firstOrFail();

        return User::factory()->create([
            'name' => $name,
            'role' => $roleSlug,
            'role_id' => $role->id,
            'department' => $department,
            'username' => strtolower(str_replace(' ', '-', $name)),
            'account_id' => strtoupper(str_replace(' ', '-', $name)),
            'employee_id' => strtoupper(str_replace(' ', '-', $name)),
            'status' => 'active',
            'account_status' => 'active',
            'must_change_password' => false,
            'password' => Hash::make('StrongPass@123'),
        ]);
    }

    private function renderEmailHtml(MailMessage $mail): string
    {
        $htmlView = is_array($mail->view) ? $mail->view['html'] : $mail->view;
        $message = new class
        {
            public function embed(string $path): string
            {
                return 'cid:rtu-logo';
            }
        };

        return view((string) $htmlView, array_merge($mail->viewData, ['message' => $message]))->render();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function requestData(array $overrides = []): array
    {
        $startsAt = now()->addDays(3)->startOfHour();

        return array_merge([
            'title' => 'Systems Week',
            'description' => 'A department-wide event to present student projects.',
            'category' => 'Academic',
            'venue' => 'University Auditorium',
            'event_date' => $startsAt->toDateString(),
            'start_time' => $startsAt->format('H:i'),
            'end_time' => $startsAt->copy()->addHour()->format('H:i'),
            'expected_participants' => 100,
            'supporting_files' => [
                UploadedFile::fake()->create('supporting-letter.pdf', 32, 'application/pdf'),
            ],
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createEventRequest(User $requester, array $attributes = []): EventRequest
    {
        $startsAt = now()->addDays(5)->startOfHour();

        return $requester->eventRequests()->create(array_merge([
            'title' => 'Systems Week',
            'description' => 'A department-wide event to present student projects.',
            'category' => 'Academic',
            'department' => $requester->department,
            'venue' => 'University Auditorium',
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addHour(),
            'status' => 'pending',
        ], $attributes));
    }
}
