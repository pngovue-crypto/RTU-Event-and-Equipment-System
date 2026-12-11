<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\EquipmentCategory;
use App\Models\EquipmentIssueReport;
use App\Models\EquipmentRequest;
use App\Models\EquipmentRequestExtension;
use App\Models\EquipmentReturn;
use App\Models\Event;
use App\Models\EventRequest;
use App\Models\User;
use App\Notifications\EquipmentRequestDecisionNotification;
use App\Notifications\EquipmentWorkflowNotification;
use App\Notifications\EventAnnouncementNotification;
use App\Notifications\EventRequestDecisionNotification;
use App\Support\EquipmentBookingService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class RequestProcessingController extends Controller
{
    public function events(Request $request): View
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'requester_role' => ['nullable', Rule::in(['Dean', 'Faculty Member'])],
            'department' => ['nullable', 'string', 'max:150'],
            'event_queue' => ['nullable', Rule::in(['pending', 'approved'])],
            'approved_search' => ['nullable', 'string', 'max:100'],
            'approved_department' => ['nullable', 'string', 'max:150'],
            'approved_category' => ['nullable', 'string', 'max:150'],
            'approved_venue' => ['nullable', 'string', 'max:150'],
        ]);
        $search = trim($validated['search'] ?? '');
        $requesterRole = $validated['requester_role'] ?? '';
        $department = trim($validated['department'] ?? '');
        $selectedEventQueue = $validated['event_queue'] ?? 'pending';
        $approvedSearch = trim($validated['approved_search'] ?? '');
        $approvedDepartment = trim($validated['approved_department'] ?? '');
        $approvedCategory = trim($validated['approved_category'] ?? '');
        $approvedVenue = trim($validated['approved_venue'] ?? '');
        $eventIdSearch = str_starts_with(strtoupper($search), 'EVT-')
            ? substr($search, 4)
            : $search;

        $requests = EventRequest::with('user')
            ->where('status', 'pending')
            ->when($search !== '', function (Builder $query) use ($search, $eventIdSearch): void {
                $query->where(function (Builder $query) use ($search, $eventIdSearch): void {
                    $query->where('title', 'like', '%'.$search.'%')
                        ->orWhere('description', 'like', '%'.$search.'%')
                        ->orWhere('department', 'like', '%'.$search.'%')
                        ->orWhere('category', 'like', '%'.$search.'%')
                        ->orWhere('venue', 'like', '%'.$search.'%')
                        ->orWhereHas('user', function (Builder $requesterQuery) use ($search): void {
                            $requesterQuery->where('name', 'like', '%'.$search.'%')
                                ->orWhere('email', 'like', '%'.$search.'%')
                                ->orWhere('user_type', 'like', '%'.$search.'%')
                                ->orWhere('position', 'like', '%'.$search.'%');
                        });

                    if (ctype_digit($eventIdSearch)) {
                        $query->orWhere('id', (int) $eventIdSearch);
                    }
                });
            })
            ->when($requesterRole !== '', function (Builder $query) use ($requesterRole): void {
                $roleValues = $requesterRole === 'Faculty Member'
                    ? ['Faculty Member', 'Faculty']
                    : [$requesterRole];
                $query->whereHas('user', fn (Builder $userQuery) => $userQuery
                    ->where(fn (Builder $userRoleQuery) => $userRoleQuery
                        ->whereIn('user_type', $roleValues)
                        ->orWhereIn('position', $roleValues)));
            })
            ->when($department !== '', fn (Builder $query) => $query->where('department', $department))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        $approvedEventQuery = Event::publicApproved()
            ->where('ends_at', '>=', now())
            ->when($approvedDepartment !== '', fn (Builder $query) => $query->where('organizing_department', $approvedDepartment))
            ->when($approvedCategory !== '', fn (Builder $query) => $query->where('category', $approvedCategory))
            ->when($approvedVenue !== '', fn (Builder $query) => $query->where('venue', $approvedVenue))
            ->when($approvedSearch !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($approvedSearch): void {
                $query->where('title', 'like', '%'.$approvedSearch.'%')
                    ->orWhere('organizing_department', 'like', '%'.$approvedSearch.'%')
                    ->orWhere('category', 'like', '%'.$approvedSearch.'%')
                    ->orWhere('venue', 'like', '%'.$approvedSearch.'%');
            }));

        $approvedEvents = $approvedEventQuery
            ->orderBy('starts_at')
            ->paginate(15, ['*'], 'approved_page')
            ->withQueryString();
        $approvedEventOptions = Event::publicApproved()->where('ends_at', '>=', now());

        return view('staff.events', [
            'requests' => $requests,
            'approvedEvents' => $approvedEvents,
            'search' => $search,
            'requesterRole' => $requesterRole,
            'department' => $department,
            'selectedEventQueue' => $selectedEventQueue,
            'approvedSearch' => $approvedSearch,
            'approvedDepartment' => $approvedDepartment,
            'approvedCategory' => $approvedCategory,
            'approvedVenue' => $approvedVenue,
            'approvedDepartments' => (clone $approvedEventOptions)->whereNotNull('organizing_department')->where('organizing_department', '!=', '')->distinct()->orderBy('organizing_department')->pluck('organizing_department'),
            'approvedCategories' => (clone $approvedEventOptions)->whereNotNull('category')->where('category', '!=', '')->distinct()->orderBy('category')->pluck('category'),
            'approvedVenues' => (clone $approvedEventOptions)->whereNotNull('venue')->where('venue', '!=', '')->distinct()->orderBy('venue')->pluck('venue'),
            'requesterRoles' => ['Dean', 'Faculty Member'],
            'departments' => User::query()
                ->where(function (Builder $query): void {
                    $query->whereHas('assignedRole', fn (Builder $roleQuery) => $roleQuery->where('slug', 'department_user'))
                        ->orWhere('role', 'department_user');
                })
                ->whereNotNull('department')
                ->where('department', '!=', '')
                ->distinct()
                ->orderBy('department')
                ->pluck('department')
                ->merge(EventRequest::query()
                    ->whereNotNull('department')
                    ->where('department', '!=', '')
                    ->distinct()
                    ->pluck('department'))
                ->filter()
                ->unique()
                ->sort()
                ->values(),
        ]);
    }

    public function eventHistory(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $search = trim($validated['search'] ?? '');
        $events = Event::publicApproved()
            ->whereHas('eventRequest', fn (Builder $query) => $query->where('processed_by', $request->user()->id))
            ->where('ends_at', '<', now())
            ->when($search !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($search): void {
                $query->where('title', 'like', '%'.$search.'%')
                    ->orWhere('organizing_department', 'like', '%'.$search.'%')
                    ->orWhere('venue', 'like', '%'.$search.'%');
            }))
            ->orderByDesc('ends_at')
            ->paginate(15);

        return response()->json([
            'data' => $events->getCollection()->map(fn (Event $event): array => [
                'reference' => 'EVT-'.str_pad((string) $event->id, 4, '0', STR_PAD_LEFT),
                'title' => $event->title,
                'department' => $event->organizing_department,
                'category' => $event->category,
                'starts_at' => $event->starts_at->format('M j, Y g:i A'),
                'ends_at' => $event->ends_at->format('M j, Y g:i A'),
                'venue' => $event->venue,
            ])->all(),
            'current_page' => $events->currentPage(),
            'last_page' => $events->lastPage(),
            'total' => $events->total(),
        ]);
    }

    public function notifyDepartmentUsers(Event $event): RedirectResponse
    {
        $event = Event::publicApproved()->whereKey($event->id)->firstOrFail();
        $departmentUsers = User::query()
            ->where('account_status', 'active')
            ->where(function (Builder $query): void {
                $query->whereHas('assignedRole', fn (Builder $roleQuery) => $roleQuery->where('slug', 'department_user'))
                    ->orWhere('role', 'department_user');
            })
            ->get();

        if ($departmentUsers->isEmpty()) {
            return back()->with('toast', 'There are no active department users to notify.');
        }

        $notification = new EventAnnouncementNotification(
            $event->id,
            $event->title,
            $event->organizing_department,
            $event->venue,
            $event->starts_at->format('M j, Y g:i A'),
            $event->ends_at->format('M j, Y g:i A'),
            route('events.show', $event),
        );
        $emailsSent = 0;
        $emailFailures = 0;
        $emailsUnavailable = 0;

        foreach ($departmentUsers as $departmentUser) {
            if (blank($departmentUser->email)) {
                $emailsUnavailable++;
            }

            try {
                $departmentUser->notify($notification);
                if (filled($departmentUser->email)) {
                    $emailsSent++;
                }
            } catch (TransportExceptionInterface $exception) {
                $emailFailures++;
                Log::error('Event announcement email delivery failed.', [
                    'event_id' => $event->id,
                    'user_id' => $departmentUser->id,
                    'exception' => $exception->getMessage(),
                ]);
            }
        }

        $recipientCount = $departmentUsers->count();
        $toast = 'System notification sent to '.$recipientCount.' active department '.Str::plural('user', $recipientCount).'; '.$emailsSent.' '.Str::plural('email', $emailsSent).' sent.';
        if ($emailFailures > 0 || $emailsUnavailable > 0) {
            $toast .= " {$emailFailures} email deliveries failed and {$emailsUnavailable} accounts have no email address.";
        }

        return back()->with('toast', $toast);
    }

    public function approveEvent(Request $request, EventRequest $eventRequest): RedirectResponse
    {
        /** @var array{request: EventRequest, processed: bool} $decision */
        $decision = DB::transaction(function () use ($eventRequest, $request): array {
            $eventRequest = EventRequest::whereKey($eventRequest->id)->lockForUpdate()->firstOrFail();
            if ($eventRequest->status !== 'pending') {
                return ['request' => $eventRequest, 'processed' => false];
            }

            $conflict = EventRequest::query()
                ->where('id', '!=', $eventRequest->id)
                ->whereIn('status', ['pending', 'approved'])
                ->where('venue', $eventRequest->venue)
                ->where('starts_at', '<', $eventRequest->ends_at)
                ->where('ends_at', '>', $eventRequest->starts_at)
                ->first();

            if (! $conflict) {
                $conflict = Event::query()
                    ->where('venue', $eventRequest->venue)
                    ->where('miso_approved', true)
                    ->where('starts_at', '<', $eventRequest->ends_at)
                    ->where('ends_at', '>', $eventRequest->starts_at)
                    ->first();
            }

            if ($conflict) {
                abort(422, "Schedule conflict: {$eventRequest->venue} is already reserved by {$conflict->title}.");
            }

            $eventRequest->update([
                'status' => 'approved',
                'remarks' => null,
                'processed_by' => $request->user()->id,
                'processed_at' => now(),
            ]);

            Event::create([
                'event_request_id' => $eventRequest->id,
                'title' => $eventRequest->title,
                'slug' => Str::slug($eventRequest->title).'-'.$eventRequest->id,
                'description' => $eventRequest->description,
                'category' => $eventRequest->category,
                'organizing_department' => $eventRequest->department,
                'venue' => $eventRequest->venue,
                'starts_at' => $eventRequest->starts_at,
                'ends_at' => $eventRequest->ends_at,
                'miso_approved' => true,
                'is_published' => true,
                'approved_at' => now(),
            ]);

            $this->log($request, 'Event Approved', 'Approved EVT-'.str_pad((string) $eventRequest->id, 3, '0', STR_PAD_LEFT), $eventRequest);

            return ['request' => $eventRequest->load('user'), 'processed' => true];
        });
        $eventRequest = $decision['request'];

        if (! $decision['processed']) {
            return back()->with('toast', $this->alreadyProcessedRequestMessage('event', $eventRequest->status));
        }

        $emailSent = $this->sendDecisionEmail($eventRequest, 'approved');

        return back()->with('toast', $emailSent
            ? 'Event request approved. A confirmation email was sent to the requester.'
            : 'Event request approved, but the confirmation email could not be delivered. Check the mail settings and try again.');
    }

    public function rejectEvent(Request $request, EventRequest $eventRequest): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', Rule::in([
                'Schedule conflict',
                'Venue unavailable',
                'Incomplete event details',
                'Event requirements need revision',
                'Other',
            ])],
            'other_reason' => ['nullable', 'required_if:reason,Other', 'string', 'min:3', 'max:1000'],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ]);

        $remarks = $validated['reason'] === 'Other'
            ? 'Other: '.trim($validated['other_reason'])
            : $validated['reason'];
        if (filled($validated['remarks'] ?? null)) {
            $remarks .= ' — '.$validated['remarks'];
        }

        /** @var array{request: EventRequest, processed: bool} $decision */
        $decision = DB::transaction(function () use ($eventRequest, $request, $remarks): array {
            $eventRequest = EventRequest::whereKey($eventRequest->id)->lockForUpdate()->firstOrFail();
            if ($eventRequest->status !== 'pending') {
                return ['request' => $eventRequest, 'processed' => false];
            }

            $eventRequest->update([
                'status' => 'rejected',
                'remarks' => $remarks,
                'processed_by' => $request->user()->id,
                'processed_at' => now(),
            ]);
            $this->log($request, 'Event Rejected', 'Rejected EVT-'.str_pad((string) $eventRequest->id, 3, '0', STR_PAD_LEFT), $eventRequest);

            return ['request' => $eventRequest->load('user'), 'processed' => true];
        });
        $eventRequest = $decision['request'];

        if (! $decision['processed']) {
            return back()->with('toast', $this->alreadyProcessedRequestMessage('event', $eventRequest->status));
        }

        $emailSent = $this->sendDecisionEmail($eventRequest, 'rejected');

        return back()->with('toast', $emailSent
            ? 'Event request rejected and the requester was emailed the reason.'
            : 'Event request rejected, but the requester email could not be delivered. Check the mail settings and try again.');
    }

    private function alreadyProcessedRequestMessage(string $requestType, string $status): string
    {
        $decision = match ($status) {
            'approved', 'reserved' => 'approved',
            'rejected' => 'rejected',
            default => 'processed',
        };

        return "This {$requestType} request has already been {$decision}. Refresh the list to see the latest status.";
    }

    private function sendDecisionEmail(EventRequest $eventRequest, string $status): bool
    {
        if (blank($eventRequest->user?->email)) {
            return false;
        }

        try {
            $eventRequest->user->notify(new EventRequestDecisionNotification(
                $eventRequest->id,
                $eventRequest->title,
                $eventRequest->department,
                $eventRequest->venue,
                $eventRequest->starts_at->format('M j, Y g:i A'),
                $eventRequest->ends_at->format('M j, Y g:i A'),
                $status,
                $eventRequest->remarks,
            ));

            return true;
        } catch (TransportExceptionInterface $exception) {
            Log::error('Event request decision email delivery failed.', [
                'event_request_id' => $eventRequest->id,
                'status' => $status,
                'exception' => $exception::class,
            ]);

            return false;
        }
    }

    public function equipment(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:100'],
            'department' => ['nullable', 'string', 'max:150'],
            'role' => ['nullable', Rule::in(['Dean', 'Faculty Member'])],
            'queue' => ['nullable', Rule::in(['pending', 'active'])],
            'status' => ['nullable', Rule::in(['pending', 'reserved', 'borrowed', 'overdue', 'missed'])],
        ]);
        $selectedQueue = $filters['queue'] ?? 'pending';
        $selectedStatus = $filters['status'] ?? '';

        $applyFilters = function (Builder $query) use ($filters): Builder {
            $search = trim($filters['search'] ?? '');

            return $query
                ->when($search !== '', function (Builder $query) use ($search): void {
                    $query->where(function (Builder $query) use ($search): void {
                        $query->where('purpose', 'like', '%'.$search.'%')
                            ->orWhere('id', ctype_digit($search) ? (int) $search : -1)
                            ->orWhereHas('user', fn (Builder $userQuery) => $userQuery
                                ->where('name', 'like', '%'.$search.'%')
                                ->orWhere('account_id', 'like', '%'.$search.'%')
                                ->orWhere('department', 'like', '%'.$search.'%')
                                ->orWhere('position', 'like', '%'.$search.'%')
                                ->orWhere('user_type', 'like', '%'.$search.'%'))
                            ->orWhereHas('equipment', fn (Builder $equipmentQuery) => $equipmentQuery
                                ->where('name', 'like', '%'.$search.'%')
                                ->orWhere('category', 'like', '%'.$search.'%'));
                    });
                })
                ->when(filled($filters['category'] ?? null), fn (Builder $query) => $query->whereHas(
                    'equipment',
                    fn (Builder $equipmentQuery) => $equipmentQuery->where('category', $filters['category']),
                ))
                ->when(filled($filters['department'] ?? null), fn (Builder $query) => $query->whereHas(
                    'user',
                    fn (Builder $userQuery) => $userQuery->where('department', $filters['department']),
                ))
                ->when(filled($filters['role'] ?? null), function (Builder $query) use ($filters): void {
                    $roleValues = $filters['role'] === 'Faculty Member'
                        ? ['Faculty Member', 'Faculty']
                        : ['Dean'];
                    $query->whereHas('user', fn (Builder $userQuery) => $userQuery
                        ->where(fn (Builder $roleQuery) => $roleQuery
                            ->whereIn('user_type', $roleValues)
                            ->orWhereIn('position', $roleValues)));
                });
        };

        return view('staff.equipment-requests', [
            'requests' => $applyFilters(EquipmentRequest::query()
                ->with(['user', 'equipment', 'latestExtension', 'latestReturn'])
                ->where('status', 'pending')
                ->when($selectedStatus !== '', fn (Builder $query) => $query->where('status', $selectedStatus)))
                ->latest()
                ->paginate(15, ['*'], 'pending_page')
                ->withQueryString(),
            'activeRequests' => $applyFilters(EquipmentRequest::query()
                ->with(['user', 'equipment', 'latestExtension', 'latestReturn'])
                ->whereIn('status', $selectedStatus === 'missed' ? ['missed'] : ['reserved', 'borrowed'])
                ->when($selectedStatus === 'reserved', fn (Builder $query) => $query->where('status', 'reserved'))
                ->when($selectedStatus === 'borrowed', fn (Builder $query) => $query->where('status', 'borrowed'))
                ->when($selectedStatus === 'missed', fn (Builder $query) => $query->where('status', 'missed'))
                ->when($selectedStatus === 'overdue', fn (Builder $query) => $query
                    ->where('status', 'borrowed')
                    ->whereNotNull('picked_up_at')
                    ->whereNotNull('expected_return_at')
                    ->where('expected_return_at', '<', now()))
                ->when($selectedStatus === 'pending', fn (Builder $query) => $query->whereKey(-1))
                ->latest())
                ->paginate(15, ['*'], 'active_page')
                ->withQueryString(),
            'categories' => EquipmentCategory::query()->orderBy('name')->pluck('name'),
            'departments' => User::query()
                ->whereNotNull('department')
                ->where('department', '!=', '')
                ->distinct()
                ->orderBy('department')
                ->pluck('department'),
            'roles' => ['Dean', 'Faculty Member'],
            'filters' => $filters,
            'selectedQueue' => $selectedQueue,
            'selectedStatus' => $selectedStatus,
        ]);
    }

    public function approveEquipment(Request $request, EquipmentRequest $equipmentRequest, EquipmentBookingService $bookingService): RedirectResponse
    {
        /** @var array{request: EquipmentRequest, processed: bool} $decision */
        $decision = DB::transaction(function () use ($equipmentRequest, $request, $bookingService): array {
            $equipmentRequest = EquipmentRequest::query()->whereKey($equipmentRequest->id)->lockForUpdate()->firstOrFail();
            $equipment = $equipmentRequest->equipment()->lockForUpdate()->firstOrFail();
            if ($equipmentRequest->status !== 'pending') {
                return ['request' => $equipmentRequest, 'processed' => false];
            }

            abort_if($equipment->voided_at !== null || ! $equipment->is_public, 422, 'This equipment is not available for approval.');
            abort_if(
                in_array($equipment->availability_status, ['maintenance', 'unavailable'], true) || $equipment->condition !== 'Good',
                422,
                'This equipment is marked for inspection and cannot be approved.',
            );

            $startsAt = $equipmentRequest->starts_at
                ? CarbonImmutable::instance($equipmentRequest->starts_at)
                : CarbonImmutable::parse($equipmentRequest->needed_on->toDateString().' 09:00');
            $endsAt = $equipmentRequest->ends_at
                ? CarbonImmutable::instance($equipmentRequest->ends_at)
                : $startsAt->addHour();
            $expectedReturnAt = $equipmentRequest->expected_return_at
                ? CarbonImmutable::instance($equipmentRequest->expected_return_at)
                : CarbonImmutable::parse($startsAt->toDateString().' 17:00');
            $lateApproval = $startsAt->lessThan(CarbonImmutable::now());
            $pickupDeadlineAt = null;

            if ($lateApproval) {
                $originalStart = $startsAt;
                $endDuration = max(60, (int) $originalStart->diffInSeconds($endsAt));
                $returnDuration = max($endDuration, (int) $originalStart->diffInSeconds($expectedReturnAt));
                $startsAt = CarbonImmutable::now();
                $endsAt = $startsAt->addSeconds($endDuration);
                $expectedReturnAt = $startsAt->addSeconds($returnDuration);
                $pickupDeadlineAt = $startsAt->addHour();
            }

            abort_if(
                ! $bookingService->hasCapacity($equipment, $startsAt, $expectedReturnAt, $equipmentRequest->quantity, $equipmentRequest->id),
                422,
                'This reservation conflicts with another booking or its one-hour inspection period.',
            );

            $equipmentRequest->update([
                'status' => 'reserved',
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'expected_return_at' => $expectedReturnAt,
                'pickup_deadline_at' => $pickupDeadlineAt,
                'processed_by' => $request->user()->id,
                'processed_at' => now(),
            ]);
            $this->log($request, 'Equipment Request Approved', 'Approved equipment request BR-'.str_pad((string) $equipmentRequest->id, 4, '0', STR_PAD_LEFT), $equipmentRequest);

            return ['request' => $equipmentRequest->load(['user', 'equipment']), 'processed' => true];
        });
        $equipmentRequest = $decision['request'];

        if (! $decision['processed']) {
            return back()->with('toast', $this->alreadyProcessedRequestMessage('equipment', $equipmentRequest->status));
        }

        $lateApproval = $equipmentRequest->pickup_deadline_at !== null;
        $emailSent = $this->sendEquipmentDecisionNotification($equipmentRequest, 'approved', $lateApproval);

        return back()->with('status', $lateApproval
            ? ($emailSent
                ? 'Late approval refreshed the one-hour pickup window and return deadline. The requester was notified by email and in the system.'
                : 'Late approval refreshed the one-hour pickup window and return deadline, but the requester email could not be delivered.')
            : ($emailSent
                ? 'Equipment request approved. Its pickup window will open at the scheduled time; inventory will update when MISO confirms handover. The requester was emailed.'
                : 'Equipment request approved, but the requester email could not be delivered. Check the email address and mail settings.'));
    }

    public function rejectEquipment(Request $request, EquipmentRequest $equipmentRequest): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', Rule::in(EquipmentRequest::REJECTION_REASONS)],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        /** @var array{request: EquipmentRequest, processed: bool} $decision */
        $decision = DB::transaction(function () use ($equipmentRequest, $request, $validated): array {
            $equipmentRequest = EquipmentRequest::query()->whereKey($equipmentRequest->id)->lockForUpdate()->firstOrFail();
            if ($equipmentRequest->status !== 'pending') {
                return ['request' => $equipmentRequest, 'processed' => false];
            }

            $equipmentRequest->update([
                'status' => 'rejected',
                'processed_by' => $request->user()->id,
                'processed_at' => now(),
                'rejection_reason' => $validated['reason'],
                'rejection_note' => filled($validated['note'] ?? null) ? trim($validated['note']) : null,
            ]);
            $this->log($request, 'Equipment Request Rejected', 'Rejected borrowing request BR-'.str_pad((string) $equipmentRequest->id, 4, '0', STR_PAD_LEFT), $equipmentRequest);

            return ['request' => $equipmentRequest->load(['user', 'equipment']), 'processed' => true];
        });
        $equipmentRequest = $decision['request'];

        if (! $decision['processed']) {
            return back()->with('toast', $this->alreadyProcessedRequestMessage('equipment', $equipmentRequest->status));
        }

        $emailSent = $this->sendEquipmentDecisionNotification($equipmentRequest, 'rejected');

        return back()->with('status', $emailSent
            ? 'Equipment request rejected and the requester was emailed the reason.'
            : 'Equipment request rejected, but the requester email could not be delivered. Check the email address and mail settings.');
    }

    public function confirmEquipmentHandover(
        Request $request,
        EquipmentRequest $equipmentRequest,
        EquipmentBookingService $bookingService,
    ): RedirectResponse {
        abort_unless($request->user()->hasRole('staff'), 403);

        $equipmentRequest = DB::transaction(function () use ($equipmentRequest, $request, $bookingService): EquipmentRequest {
            $lockedRequest = EquipmentRequest::query()->whereKey($equipmentRequest->id)->lockForUpdate()->firstOrFail();
            abort_if(! in_array($lockedRequest->status, ['reserved', 'borrowed'], true) || $lockedRequest->picked_up_at !== null, 422, 'This pickup window is no longer awaiting collection.');
            abort_if($lockedRequest->starts_at === null || $lockedRequest->starts_at->isFuture(), 422, 'The scheduled pickup time has not started yet.');
            $pickupDeadline = $lockedRequest->pickup_deadline_at ?? $lockedRequest->starts_at->copy()->addHour();
            abort_if($pickupDeadline->isPast(), 422, 'The one-hour pickup window has expired. Contact MISO staff.');

            $equipment = $lockedRequest->equipment()->lockForUpdate()->firstOrFail();
            if ($lockedRequest->status === 'reserved') {
                abort_if(
                    $equipment->voided_at !== null
                        || ! $equipment->is_public
                        || in_array($equipment->availability_status, ['maintenance', 'unavailable'], true)
                        || $equipment->condition === 'Damaged'
                        || $equipment->available_quantity < $lockedRequest->quantity,
                    422,
                    'The equipment is no longer available in the requested quantity. Adjust the reservation before handover.',
                );
                abort_if(
                    ! $bookingService->hasCapacity(
                        $equipment,
                        CarbonImmutable::instance($lockedRequest->starts_at),
                        CarbonImmutable::instance(
                            $lockedRequest->expected_return_at
                                ?? $lockedRequest->ends_at
                                ?? $lockedRequest->starts_at->copy()->addHour(),
                        ),
                        $lockedRequest->quantity,
                        $lockedRequest->id,
                    ),
                    422,
                    'This pickup now conflicts with another equipment booking. Adjust its schedule before handover.',
                );

                $availableQuantity = $equipment->available_quantity - $lockedRequest->quantity;
                $equipment->update([
                    'available_quantity' => $availableQuantity,
                    'borrowed_quantity' => $equipment->borrowed_quantity + $lockedRequest->quantity,
                    'availability_status' => $availableQuantity === 0 ? 'borrowed' : 'available',
                ]);
            }

            $lockedRequest->update([
                'status' => 'borrowed',
                'picked_up_at' => now(),
                'processed_by' => $request->user()->id,
                'processed_at' => now(),
            ]);
            $this->log($request, 'Equipment Borrowed', 'Confirmed physical pickup for BR-'.str_pad((string) $lockedRequest->id, 4, '0', STR_PAD_LEFT), $lockedRequest);

            return $lockedRequest->load(['user', 'equipment']);
        });

        $equipmentRequest->user?->notify(new EquipmentWorkflowNotification(
            'Equipment handover confirmed',
            'MISO confirmed the handover of '.$equipmentRequest->quantity.' '.$equipmentRequest->equipment->name.'. Return it by '.$equipmentRequest->expected_return_at?->format('M j, Y g:i A').'.',
            route('department.equipment'),
            ['type' => 'equipment_request_handover', 'equipment_request_id' => $equipmentRequest->id],
        ));

        return back()->with('status', 'Physical pickup confirmed and the equipment quantity was updated.');
    }

    public function markEquipmentNoShow(Request $request, EquipmentRequest $equipmentRequest): RedirectResponse
    {
        abort_unless($request->user()->hasRole('staff'), 403);

        $equipmentRequest = DB::transaction(function () use ($equipmentRequest, $request): EquipmentRequest {
            $lockedRequest = EquipmentRequest::query()->whereKey($equipmentRequest->id)->lockForUpdate()->firstOrFail();
            $equipment = $lockedRequest->equipment()->lockForUpdate()->firstOrFail();
            abort_if(! in_array($lockedRequest->status, ['reserved', 'borrowed'], true) || $lockedRequest->picked_up_at !== null, 422, 'This request is not awaiting pickup.');
            $pickupDeadline = $lockedRequest->pickup_deadline_at
                ?? $lockedRequest->starts_at?->copy()->addHour();
            abort_if($pickupDeadline === null || $pickupDeadline->isFuture(), 422, 'The pickup window has not expired yet.');

            if ($lockedRequest->status === 'borrowed') {
                $availableQuantity = $equipment->available_quantity + $lockedRequest->quantity;
                $borrowedQuantity = max(0, $equipment->borrowed_quantity - $lockedRequest->quantity);
                $equipment->update([
                    'available_quantity' => $availableQuantity,
                    'borrowed_quantity' => $borrowedQuantity,
                    'availability_status' => $equipment->condition === 'Damaged'
                        || ($equipment->condition === 'Needs Maintenance' && $equipment->maintenance_quantity > 0)
                        ? 'maintenance'
                        : ($availableQuantity > 0 ? 'available' : ($borrowedQuantity > 0 ? 'borrowed' : 'available')),
                ]);
            }
            $lockedRequest->update([
                'status' => 'missed',
                'processed_by' => $request->user()->id,
                'processed_at' => now(),
            ]);
            $this->log($request, 'Equipment Pickup Missed', 'Released uncollected equipment for BR-'.str_pad((string) $lockedRequest->id, 4, '0', STR_PAD_LEFT), $lockedRequest);

            return $lockedRequest->fresh()->load(['user', 'equipment']);
        });

        $emailSent = $this->sendEquipmentDecisionNotification($equipmentRequest, 'missed');

        return back()->with('status', $emailSent
            ? 'The pickup was marked as missed, its quantity was released, and the department was notified by email and in the system.'
            : 'The pickup was marked as missed and its quantity was released. The department received a system notice, but its email could not be delivered.');
    }

    public function notifyMissedEquipmentPickup(Request $request, EquipmentRequest $equipmentRequest): RedirectResponse
    {
        abort_unless($request->user()->hasRole('staff'), 403);
        abort_if(
            $equipmentRequest->status !== 'missed' || $equipmentRequest->picked_up_at !== null,
            422,
            'Only an uncollected missed pickup can be notified again.',
        );

        $emailSent = $this->sendEquipmentDecisionNotification($equipmentRequest, 'missed');

        return back()->with('status', $emailSent
            ? 'A missed-pickup reminder was sent again by email and in the system.'
            : 'A missed-pickup reminder was sent in the system, but its email could not be delivered.');
    }

    public function noteEquipmentScheduleAdjustment(Request $request, EquipmentRequest $equipmentRequest): RedirectResponse
    {
        $validated = $request->validate([
            'note' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        $equipmentRequest = DB::transaction(function () use ($equipmentRequest, $request, $validated): EquipmentRequest {
            $lockedRequest = EquipmentRequest::query()->whereKey($equipmentRequest->id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($lockedRequest->status, ['reserved', 'borrowed'], true), 422, 'Only active equipment requests can have a schedule note.');
            $lockedRequest->update(['schedule_adjustment_note' => trim($validated['note'])]);
            $this->log($request, 'Equipment Schedule Adjusted', 'Added a pickup schedule note to BR-'.str_pad((string) $lockedRequest->id, 4, '0', STR_PAD_LEFT), $lockedRequest);

            return $lockedRequest->fresh()->load(['user', 'equipment']);
        });

        $equipmentRequest->user?->notify(new EquipmentWorkflowNotification(
            'Equipment schedule update',
            'MISO added a note to your '.$equipmentRequest->equipment->name.' pickup schedule: '.$equipmentRequest->schedule_adjustment_note,
            route('department.equipment'),
            ['type' => 'equipment_schedule_adjusted', 'equipment_request_id' => $equipmentRequest->id],
        ));

        return back()->with('status', 'The schedule note was saved and sent to the department user.');
    }

    public function returnEquipment(Request $request, EquipmentRequest $equipmentRequest): RedirectResponse
    {
        $validated = $request->validate([
            'condition' => ['required', Rule::in(['Good', 'Needs Maintenance', 'Damaged'])],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ]);

        $equipmentRequest = DB::transaction(function () use ($equipmentRequest, $request, $validated): EquipmentRequest {
            $equipmentRequest = EquipmentRequest::whereKey($equipmentRequest->id)->lockForUpdate()->firstOrFail();
            $equipment = $equipmentRequest->equipment()->lockForUpdate()->firstOrFail();
            abort_if(
                $equipmentRequest->status !== 'borrowed'
                    || $equipmentRequest->picked_up_at === null,
                422,
                'Only equipment currently borrowed by a department can be marked returned.',
            );
            $condition = $validated['condition'];
            $borrowedQuantity = max(0, $equipment->borrowed_quantity - $equipmentRequest->quantity);
            $maintenanceQuantity = $condition === 'Good'
                ? $equipment->maintenance_quantity
                : min($equipment->quantity - $borrowedQuantity, $equipment->maintenance_quantity + $equipmentRequest->quantity);
            $availableQuantity = max(0, $equipment->available_quantity + $equipmentRequest->quantity - ($maintenanceQuantity - $equipment->maintenance_quantity));

            EquipmentReturn::create([
                'equipment_request_id' => $equipmentRequest->id,
                'equipment_id' => $equipment->id,
                'processed_by' => $request->user()->id,
                'quantity' => $equipmentRequest->quantity,
                'condition' => $condition,
                'remarks' => $validated['remarks'] ?? null,
                'returned_at' => now(),
            ]);

            $equipmentRequest->update(['status' => 'returned', 'processed_by' => $request->user()->id, 'processed_at' => now()]);
            $equipment->update([
                'available_quantity' => $availableQuantity,
                'borrowed_quantity' => $borrowedQuantity,
                'maintenance_quantity' => $maintenanceQuantity,
                'availability_status' => $availableQuantity > 0
                    ? 'available'
                    : ($borrowedQuantity > 0 ? 'borrowed' : 'maintenance'),
                'condition' => $condition,
            ]);
            $this->log($request, 'Equipment Returned', 'Recorded return for BR-'.str_pad((string) $equipmentRequest->id, 3, '0', STR_PAD_LEFT), $equipmentRequest);

            return $equipmentRequest->load(['user', 'equipment']);
        });

        $equipmentRequest->user?->notify(new EquipmentWorkflowNotification(
            'Equipment return accepted',
            'MISO accepted the return of '.$equipmentRequest->equipment->name.'. Condition recorded: '.$validated['condition'].'.',
            route('department.equipment'),
            ['type' => 'equipment_return_accepted', 'equipment_request_id' => $equipmentRequest->id],
        ));
        $this->logDepartmentAction($request, $equipmentRequest, 'Equipment Returned', 'MISO accepted the equipment return for BR-'.str_pad((string) $equipmentRequest->id, 4, '0', STR_PAD_LEFT));

        return back()->with('status', 'Equipment return accepted and inventory counts updated.');
    }

    public function extendEquipment(Request $request, EquipmentRequest $equipmentRequest, EquipmentBookingService $bookingService): RedirectResponse
    {
        $validated = $request->validate([
            'expected_return_on' => ['required', 'date_format:Y-m-d'],
            'expected_return_time' => ['required', 'date_format:H:i'],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
            'schedule_note' => ['nullable', 'string', 'min:5', 'max:1000'],
        ]);
        $newExpectedReturnAt = CarbonImmutable::parse($validated['expected_return_on'].' '.$validated['expected_return_time']);

        $equipmentRequest = DB::transaction(function () use ($equipmentRequest, $request, $validated, $newExpectedReturnAt, $bookingService): EquipmentRequest {
            $lockedRequest = EquipmentRequest::query()->whereKey($equipmentRequest->id)->lockForUpdate()->firstOrFail();
            $equipment = $lockedRequest->equipment()->lockForUpdate()->firstOrFail();
            abort_if($lockedRequest->status !== 'borrowed', 422, 'Only active borrowings can be extended.');
            abort_if($lockedRequest->return_requested_at !== null, 422, 'The department has already requested to return this equipment.');
            abort_if($lockedRequest->starts_at === null || $lockedRequest->expected_return_at === null, 422, 'This older borrowing cannot be extended without a scheduled return time.');
            abort_if($newExpectedReturnAt->lessThanOrEqualTo($lockedRequest->expected_return_at), 422, 'The extended return time must be later than the current return time.');
            $pickupStart = CarbonImmutable::instance($lockedRequest->starts_at);
            abort_if(
                $newExpectedReturnAt->greaterThan($pickupStart->addDays(3)),
                422,
                'Equipment can only be kept for a maximum of three days from pickup.',
            );
            abort_if(
                ! $bookingService->hasCapacity(
                    $equipment,
                    CarbonImmutable::instance($lockedRequest->starts_at),
                    $newExpectedReturnAt,
                    $lockedRequest->quantity,
                    $lockedRequest->id,
                ),
                422,
                'This extension conflicts with another reservation or its one-hour inspection period.',
            );

            EquipmentRequestExtension::query()->create([
                'equipment_request_id' => $lockedRequest->id,
                'processed_by' => $request->user()->id,
                'previous_expected_return_at' => $lockedRequest->expected_return_at,
                'expected_return_at' => $newExpectedReturnAt,
                'reason' => trim($validated['reason']),
            ]);
            $lockedRequest->update([
                'expected_return_at' => $newExpectedReturnAt,
                'schedule_adjustment_note' => filled($validated['schedule_note'] ?? null)
                    ? trim($validated['schedule_note'])
                    : $lockedRequest->schedule_adjustment_note,
            ]);
            $this->log($request, 'Equipment Return Extended', 'Extended BR-'.str_pad((string) $lockedRequest->id, 3, '0', STR_PAD_LEFT), $lockedRequest);

            return $lockedRequest->load(['user', 'equipment']);
        });

        $equipmentRequest->user?->notify(new EquipmentWorkflowNotification(
            'Equipment return time extended',
            'MISO extended the return deadline for '.$equipmentRequest->equipment->name.'. Reason: '.$validated['reason'],
            route('department.equipment'),
            ['equipment_request_id' => $equipmentRequest->id],
        ));

        return back()->with('status', 'Equipment return time extended.');
    }

    public function reportEquipmentReturn(Request $request, EquipmentRequest $equipmentRequest): RedirectResponse
    {
        abort_unless($request->user()->hasRole('staff'), 403);

        $validated = $request->validate([
            'reason' => ['required', Rule::in([
                'Overdue return',
                'Damaged or missing equipment',
                'Late pickup',
                'Other',
            ])],
            'note' => ['nullable', 'string', 'max:1000'],
            'suspension_until' => ['nullable', 'date_format:Y-m-d\TH:i', 'after:now'],
            'penalty_fee' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
        ]);

        $equipmentRequest = DB::transaction(function () use ($equipmentRequest, $request, $validated): EquipmentRequest {
            $lockedRequest = EquipmentRequest::query()->whereKey($equipmentRequest->id)->lockForUpdate()->firstOrFail();
            abort_unless(
                in_array($lockedRequest->status, ['borrowed', 'returned'], true),
                422,
                'Only borrowed or returned equipment can receive a penalty report.',
            );

            $reason = $validated['reason'];
            if (filled($validated['note'] ?? null)) {
                $reason .= ': '.trim($validated['note']);
            }

            $department = trim((string) $lockedRequest->user?->department);
            $lockedRequest->update([
                'return_reported_at' => now(),
                'return_report_reason' => $reason,
                'penalty_department' => $department !== '' ? $department : null,
                'suspension_ends_at' => filled($validated['suspension_until'] ?? null)
                    ? CarbonImmutable::parse($validated['suspension_until'])
                    : null,
                'penalty_fee_amount' => filled($validated['penalty_fee'] ?? null)
                    ? (float) $validated['penalty_fee']
                    : null,
                'penalty_fee_paid_at' => null,
                'violation_at' => $lockedRequest->violation_at ?? now(),
                'violation_reason' => $reason,
            ]);
            $this->log(
                $request,
                'Equipment Return Reported',
                'Recorded a return report for BR-'.str_pad((string) $lockedRequest->id, 4, '0', STR_PAD_LEFT),
                $lockedRequest,
            );

            return $lockedRequest->fresh()->load(['user', 'equipment']);
        });

        $equipmentRequest->user?->notify(new EquipmentWorkflowNotification(
            'Equipment return penalty recorded',
            'MISO recorded a return report for '.$equipmentRequest->equipment->name.'. Reason: '.$equipmentRequest->return_report_reason,
            route('department.equipment'),
            ['type' => 'equipment_return_report', 'equipment_request_id' => $equipmentRequest->id],
        ));

        return back()->with('status', 'The equipment return report and penalty were recorded.');
    }

    public function markEquipmentReturnFeePaid(Request $request, EquipmentRequest $equipmentRequest): RedirectResponse
    {
        abort_unless($request->user()->hasRole('staff'), 403);

        abort_unless(
            $equipmentRequest->penalty_fee_amount !== null
                && $equipmentRequest->penalty_fee_paid_at === null,
            422,
            'This return does not have an unpaid fee.',
        );

        $equipmentRequest->update(['penalty_fee_paid_at' => now()]);

        return back()->with('status', 'The equipment penalty fee was marked as paid.');
    }

    public function markEquipmentViolation(Request $request, EquipmentRequest $equipmentRequest): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        DB::transaction(function () use ($equipmentRequest, $request, $validated): void {
            $lockedRequest = EquipmentRequest::query()->whereKey($equipmentRequest->id)->lockForUpdate()->firstOrFail();
            abort_unless($lockedRequest->isOverdue(), 422, 'A violation can only be recorded after the return deadline.');
            abort_if($lockedRequest->violation_at !== null, 422, 'A violation has already been recorded for this request.');
            $lockedRequest->update([
                'violation_at' => now(),
                'violation_reason' => trim($validated['reason']),
            ]);
            $this->log($request, 'Equipment Return Violation', 'Recorded overdue violation for BR-'.str_pad((string) $lockedRequest->id, 3, '0', STR_PAD_LEFT), $lockedRequest);
            $lockedRequest->load('user')->user?->notify(new EquipmentWorkflowNotification(
                'Equipment return violation recorded',
                'MISO recorded a return violation for your overdue equipment request. Reason: '.$validated['reason'],
                route('department.equipment'),
                ['equipment_request_id' => $lockedRequest->id],
            ));
        });

        return back()->with('status', 'Overdue return violation recorded.');
    }

    public function reviewEquipmentIssue(Request $request, EquipmentIssueReport $issueReport): RedirectResponse
    {
        $validated = $request->validate([
            'review_note' => ['nullable', 'string', 'max:1000'],
            'condition' => ['required', Rule::in(['Good', 'Needs Maintenance', 'Damaged'])],
        ]);

        DB::transaction(function () use ($issueReport, $request, $validated): void {
            $lockedReport = EquipmentIssueReport::query()->whereKey($issueReport->id)->lockForUpdate()->firstOrFail();
            abort_if($lockedReport->status !== 'pending', 422, 'This condition report has already been reviewed.');
            $equipment = $lockedReport->equipment()->lockForUpdate()->firstOrFail();
            $equipment->update([
                'condition' => $validated['condition'],
                'availability_status' => $validated['condition'] !== 'Good'
                    ? 'maintenance'
                    : ($equipment->available_quantity > 0 ? 'available' : ($equipment->borrowed_quantity > 0 ? 'borrowed' : 'available')),
            ]);
            $lockedReport->update([
                'status' => 'reviewed',
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'review_note' => $validated['review_note'] ?? null,
            ]);
        });

        return back()->with('status', 'Equipment condition report reviewed.');
    }

    private function log(Request $request, string $action, string $description, object $record): void
    {
        ActivityLog::create([
            'user_id' => $request->user()->id,
            'user_name' => $request->user()->name,
            'role' => $request->user()->role,
            'action' => $action,
            'description' => $description,
            'related_type' => $record::class,
            'related_id' => $record->id,
            'department' => $request->user()->department,
            'ip_address' => $request->ip(),
        ]);
    }

    private function logDepartmentAction(Request $request, EquipmentRequest $equipmentRequest, string $action, string $description): void
    {
        ActivityLog::query()->create([
            'user_id' => $equipmentRequest->user_id,
            'user_name' => $equipmentRequest->user?->name ?? 'Department User',
            'role' => 'department_user',
            'action' => $action,
            'description' => $description,
            'related_type' => EquipmentRequest::class,
            'related_id' => $equipmentRequest->id,
            'department' => $equipmentRequest->user?->department,
            'ip_address' => $request->ip(),
        ]);
    }

    private function sendEquipmentDecisionNotification(
        EquipmentRequest $equipmentRequest,
        string $status,
        bool $lateApproval = false,
    ): bool {
        $requester = $equipmentRequest->user;

        if ($requester === null) {
            return false;
        }

        $hasEmailAddress = filled($requester->email);

        try {
            $requester->notify(new EquipmentRequestDecisionNotification(
                $equipmentRequest,
                $status,
                $equipmentRequest->rejection_reason,
                $equipmentRequest->rejection_note,
                $lateApproval,
            ));

            return $hasEmailAddress;
        } catch (TransportExceptionInterface $exception) {
            Log::error('Equipment request decision email delivery failed.', [
                'equipment_request_id' => $equipmentRequest->id,
                'status' => $status,
                'exception' => $exception::class,
            ]);

            return false;
        }
    }
}
