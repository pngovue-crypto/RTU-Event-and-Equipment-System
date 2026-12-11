<?php

namespace App\Http\Controllers;

use App\Models\Equipment;
use App\Models\Event;
use App\Models\EventRequest;
use App\Models\User;
use App\Notifications\EventRequestSubmittedNotification;
use App\Support\AccountActivityLogger;
use App\Support\EventRequestCategories;
use App\Support\EventRequestVenues;
use App\Support\SystemSettings;
use DOMDocument;
use DOMXPath;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

class EventRequestController extends Controller
{
    public function create(): View
    {
        return view('public.events.request', [
            'venueSuggestions' => EventRequestVenues::ALL,
            'equipmentOptions' => Equipment::publicAvailable()
                ->where('availability_status', 'available')
                ->where('available_quantity', '>', 0)
                ->orderBy('name')
                ->get(),
            'eventCategories' => EventRequestCategories::options(),
            'pendingRequestCount' => request()->user()->eventRequests()->where('status', 'pending')->count(),
        ]);
    }

    public function store(Request $request, AccountActivityLogger $activityLogger, SystemSettings $systemSettings): RedirectResponse
    {
        $validated = $request->validate($this->eventRequestRules());
        $user = $request->user();
        $startsAt = Carbon::parse($validated['event_date'].' '.$validated['start_time']);
        $endsAt = Carbon::parse($validated['event_date'].' '.$validated['end_time']);
        if ($startsAt->lte(now())) {
            throw ValidationException::withMessages([
                'event_date' => 'The event must start in the future.',
            ]);
        }
        if ($endsAt->lte($startsAt)) {
            throw ValidationException::withMessages([
                'end_time' => 'The end time must be later than the start time on the selected date.',
            ]);
        }
        $this->validateBookingWindow($startsAt, $endsAt, $systemSettings);

        $category = $validated['category'] === 'Other'
            ? trim($validated['other_category'])
            : trim($validated['category']);
        $venue = $validated['venue'] === '__other'
            ? trim($validated['other_venue'])
            : trim($validated['venue']);
        if (blank($user->department)) {
            throw ValidationException::withMessages([
                'department' => 'Your account does not have a department assigned. Contact the administrator.',
            ]);
        }

        $storedFiles = [];
        try {
            $eventRequest = DB::transaction(function () use ($validated, $category, $venue, $startsAt, $endsAt, $request, $user, $activityLogger, &$storedFiles): EventRequest {
                $lockedUser = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
                $pendingCount = $lockedUser->eventRequests()->where('status', 'pending')->count();
                if ($pendingCount >= 5) {
                    throw ValidationException::withMessages([
                        'event' => 'You already have five pending event requests. Wait until MISO approves or rejects at least one before submitting another.',
                    ]);
                }

                EventRequest::query()
                    ->where('venue', $venue)
                    ->whereIn('status', ['pending', 'approved'])
                    ->where('starts_at', '<', $endsAt)
                    ->where('ends_at', '>', $startsAt)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get(['id']);

                $conflict = EventRequest::query()
                    ->where('venue', $venue)
                    ->whereIn('status', ['pending', 'approved'])
                    ->where('starts_at', '<', $endsAt)
                    ->where('ends_at', '>', $startsAt)
                    ->first();

                if (! $conflict) {
                    $conflict = Event::query()
                        ->where('venue', $venue)
                        ->where('miso_approved', true)
                        ->where('starts_at', '<', $endsAt)
                        ->where('ends_at', '>', $startsAt)
                        ->first();
                }

                if ($conflict) {
                    $conflictDepartment = $conflict instanceof EventRequest
                        ? $conflict->department
                        : $conflict->organizing_department;
                    throw ValidationException::withMessages([
                        'venue' => "This venue is already reserved by {$conflictDepartment} from {$conflict->starts_at->format('g:i A')} to {$conflict->ends_at->format('g:i A')}. Choose another time or venue.",
                    ]);
                }

                $equipmentIds = $validated['equipment'] ?? [];
                $selectedEquipment = Equipment::query()
                    ->whereKey($equipmentIds)
                    ->where('is_public', true)
                    ->where('availability_status', 'available')
                    ->where('available_quantity', '>', 0)
                    ->lockForUpdate()
                    ->orderBy('name')
                    ->get();
                if ($selectedEquipment->count() !== count($equipmentIds)) {
                    throw ValidationException::withMessages([
                        'equipment' => 'One or more selected equipment items are no longer available. Review the list and try again.',
                    ]);
                }

                foreach ($request->file('supporting_files', []) as $file) {
                    $path = $file->store('event-request-documents', 'local');
                    if (! is_string($path)) {
                        throw new RuntimeException('A supporting document could not be saved.');
                    }
                    $storedFiles[] = [
                        'path' => $path,
                        'name' => basename($file->getClientOriginalName()),
                    ];
                }

                $eventRequest = $lockedUser->eventRequests()->create([
                    'title' => $validated['title'],
                    'description' => $validated['description'],
                    'category' => $category,
                    'department' => $lockedUser->department,
                    'venue' => $venue,
                    'starts_at' => $startsAt,
                    'ends_at' => $endsAt,
                    'expected_participants' => $validated['expected_participants'],
                    'equipment_requirements' => $selectedEquipment->pluck('name')->all(),
                    'requester_remarks' => filled($validated['requester_remarks'] ?? null)
                        ? trim($validated['requester_remarks'])
                        : null,
                    'supporting_files' => $storedFiles,
                    'status' => 'pending',
                ]);
                $activityLogger->record(
                    $request,
                    $lockedUser,
                    'Event Request Submitted',
                    "Submitted event request: {$eventRequest->title}.",
                    $eventRequest,
                );

                $this->notifyMisoStaffOfSubmission($eventRequest, $lockedUser->name);

                return $eventRequest;
            });
        } catch (\Throwable $exception) {
            if ($storedFiles !== [] && ! Storage::disk('local')->delete(array_column($storedFiles, 'path'))) {
                Log::warning('Failed to clean up event request documents after submission failed.', [
                    'document_paths' => array_column($storedFiles, 'path'),
                ]);
            }

            throw $exception;
        }

        $statusMessage = 'Your event request EVT-'.str_pad((string) $eventRequest->id, 3, '0', STR_PAD_LEFT).' was submitted successfully. It is pending MISO approval.';

        if ($user->hasRole('department_user')) {
            return redirect()->route('department.approved-events', [
                'date' => $eventRequest->starts_at->toDateString(),
            ])->with('status', $statusMessage);
        }

        return redirect()->route('events.index')->with('status', $statusMessage);
    }

    public function update(Request $request, EventRequest $eventRequest, AccountActivityLogger $activityLogger, SystemSettings $systemSettings): RedirectResponse
    {
        abort_unless((int) $eventRequest->user_id === (int) $request->user()->id, 404);
        abort_unless(
            in_array($eventRequest->status, ['pending', 'rejected'], true),
            422,
            'Only pending or rejected event requests can be edited.',
        );

        $validated = $request->validate($this->eventRequestRules(true));
        $startsAt = Carbon::parse($validated['event_date'].' '.$validated['start_time']);
        $endsAt = Carbon::parse($validated['event_date'].' '.$validated['end_time']);

        if ($startsAt->lte(now())) {
            throw ValidationException::withMessages([
                'event_date' => 'The event must start in the future.',
            ]);
        }

        if ($endsAt->lte($startsAt)) {
            throw ValidationException::withMessages([
                'end_time' => 'The end time must be later than the start time on the selected date.',
            ]);
        }
        $this->validateBookingWindow($startsAt, $endsAt, $systemSettings);

        $user = $request->user();
        if (blank($user->department)) {
            throw ValidationException::withMessages([
                'department' => 'Your account does not have a department assigned. Contact the administrator.',
            ]);
        }

        $category = $validated['category'] === 'Other'
            ? trim($validated['other_category'])
            : trim($validated['category']);
        $venue = $validated['venue'] === '__other'
            ? trim($validated['other_venue'])
            : trim($validated['venue']);
        $storedFiles = [];
        $previousFiles = $eventRequest->supporting_files ?? [];
        $wasRejected = false;

        try {
            $eventRequest = DB::transaction(function () use ($validated, $category, $venue, $startsAt, $endsAt, $request, $user, $eventRequest, $activityLogger, &$storedFiles, &$wasRejected): EventRequest {
                $lockedUser = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
                $lockedRequest = EventRequest::query()->whereKey($eventRequest->id)->lockForUpdate()->firstOrFail();
                abort_unless((int) $lockedRequest->user_id === (int) $lockedUser->id, 404);
                $wasRejected = $lockedRequest->status === 'rejected';
                abort_unless(
                    in_array($lockedRequest->status, ['pending', 'rejected'], true),
                    422,
                    'Only pending or rejected event requests can be edited.',
                );

                if ($wasRejected && $lockedUser->eventRequests()->where('status', 'pending')->count() >= 5) {
                    throw ValidationException::withMessages([
                        'event' => 'You already have five pending event requests. Wait until MISO approves or rejects at least one before submitting another.',
                    ]);
                }

                EventRequest::query()
                    ->where('id', '!=', $lockedRequest->id)
                    ->whereIn('status', ['pending', 'approved'])
                    ->where('venue', $venue)
                    ->where('starts_at', '<', $endsAt)
                    ->where('ends_at', '>', $startsAt)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get(['id']);

                $conflict = EventRequest::query()
                    ->where('id', '!=', $lockedRequest->id)
                    ->whereIn('status', ['pending', 'approved'])
                    ->where('venue', $venue)
                    ->where('starts_at', '<', $endsAt)
                    ->where('ends_at', '>', $startsAt)
                    ->first();

                if (! $conflict) {
                    $conflict = Event::query()
                        ->where('venue', $venue)
                        ->where('miso_approved', true)
                        ->where('starts_at', '<', $endsAt)
                        ->where('ends_at', '>', $startsAt)
                        ->first();
                }

                if ($conflict) {
                    throw ValidationException::withMessages([
                        'venue' => "This venue is already reserved from {$conflict->starts_at->format('g:i A')} to {$conflict->ends_at->format('g:i A')}. Choose another time or venue.",
                    ]);
                }

                $equipmentIds = $validated['equipment'] ?? [];
                $selectedEquipment = Equipment::query()
                    ->whereKey($equipmentIds)
                    ->where('is_public', true)
                    ->where('availability_status', 'available')
                    ->where('available_quantity', '>', 0)
                    ->lockForUpdate()
                    ->orderBy('name')
                    ->get();

                if ($selectedEquipment->count() !== count($equipmentIds)) {
                    throw ValidationException::withMessages([
                        'equipment' => 'One or more selected equipment items are no longer available. Review the list and try again.',
                    ]);
                }

                foreach ($request->file('supporting_files', []) as $file) {
                    $path = $file->store('event-request-documents', 'local');
                    if (! is_string($path)) {
                        throw new RuntimeException('A supporting document could not be saved.');
                    }

                    $storedFiles[] = [
                        'path' => $path,
                        'name' => basename($file->getClientOriginalName()),
                    ];
                }

                $lockedRequest->update([
                    'title' => $validated['title'],
                    'description' => $validated['description'],
                    'category' => $category,
                    'department' => $lockedUser->department,
                    'venue' => $venue,
                    'starts_at' => $startsAt,
                    'ends_at' => $endsAt,
                    'expected_participants' => $validated['expected_participants'],
                    'equipment_requirements' => $selectedEquipment->pluck('name')->all(),
                    'requester_remarks' => filled($validated['requester_remarks'] ?? null)
                        ? trim($validated['requester_remarks'])
                        : null,
                    'supporting_files' => $storedFiles !== [] ? $storedFiles : $lockedRequest->supporting_files,
                    'status' => 'pending',
                    'remarks' => null,
                    'processed_by' => null,
                    'processed_at' => null,
                ]);
                $activityLogger->record(
                    $request,
                    $lockedUser,
                    $wasRejected ? 'Rejected Event Request Resubmitted' : 'Event Request Updated',
                    $wasRejected
                        ? "Resubmitted rejected event request: {$lockedRequest->title}."
                        : "Updated event request: {$lockedRequest->title}.",
                    $lockedRequest,
                );

                if ($wasRejected) {
                    $this->notifyMisoStaffOfSubmission($lockedRequest, $lockedUser->name);
                }

                return $lockedRequest;
            });
        } catch (\Throwable $exception) {
            if ($storedFiles !== [] && ! Storage::disk('local')->delete(array_column($storedFiles, 'path'))) {
                Log::warning('Failed to clean up event request documents after an edit failed.', [
                    'document_paths' => array_column($storedFiles, 'path'),
                ]);
            }

            throw $exception;
        }

        if ($wasRejected) {
            Cache::forget('event-request-reminder:'.$user->id.':'.$eventRequest->id);
        }

        if ($storedFiles !== [] && $previousFiles !== []) {
            $previousPaths = array_column($previousFiles, 'path');
            if (! Storage::disk('local')->delete($previousPaths)) {
                Log::warning('Failed to remove replaced event request documents.', [
                    'event_request_id' => $eventRequest->id,
                    'document_paths' => $previousPaths,
                ]);
            }
        }

        return redirect()->route('department.approved-events', [
            'date' => $eventRequest->starts_at->toDateString(),
        ])->with(
            'status',
            $wasRejected
                ? 'Your revised event request was resubmitted successfully and is pending MISO approval.'
                : 'Your event request was updated successfully and remains pending MISO approval.',
        );
    }

    public function cancel(
        Request $request,
        EventRequest $eventRequest,
        AccountActivityLogger $activityLogger,
        SystemSettings $systemSettings,
    ): RedirectResponse {
        DB::transaction(function () use ($request, $eventRequest, $activityLogger, $systemSettings): void {
            $lockedRequest = EventRequest::query()->whereKey($eventRequest->getKey())->lockForUpdate()->firstOrFail();
            abort_unless((int) $lockedRequest->user_id === (int) $request->user()->getKey(), 404);
            abort_unless($lockedRequest->status === 'pending', 422, 'Only pending event requests can be cancelled.');

            $cutoffHours = (int) $systemSettings->get('events.cancellation_cutoff_hours', 24);
            if (now()->greaterThan($lockedRequest->starts_at->copy()->subHours($cutoffHours))) {
                throw ValidationException::withMessages([
                    'event' => "Event requests can only be cancelled at least {$cutoffHours} hour(s) before the scheduled start.",
                ]);
            }

            $lockedRequest->update(['status' => 'cancelled']);
            $activityLogger->record(
                $request,
                $request->user(),
                'Event Request Cancelled',
                'Cancelled event request EVT-'.str_pad((string) $lockedRequest->id, 3, '0', STR_PAD_LEFT).'.',
                $lockedRequest,
            );
        });

        return back()->with('status', 'Your pending event request was cancelled.');
    }

    public function remindStaff(Request $request, EventRequest $eventRequest): RedirectResponse
    {
        abort_unless((int) $eventRequest->user_id === (int) $request->user()->id, 404);
        abort_if($eventRequest->status !== 'pending', 422, 'Only pending event requests can be sent as a reminder.');

        $staffUsers = User::query()
            ->where(function (Builder $query): void {
                $query->whereHas('assignedRole', fn (Builder $roleQuery) => $roleQuery->where('slug', 'staff'))
                    ->orWhere('role', 'staff');
            })
            ->where('status', 'active')
            ->where('account_status', 'active')
            ->get();

        if ($staffUsers->isEmpty()) {
            return back()->with('error', 'No active MISO staff accounts are available to receive this reminder.');
        }

        $cacheKey = 'event-request-reminder:'.$request->user()->id.':'.$eventRequest->id;
        $reminderState = Cache::lock($cacheKey.':lock', 10)->block(5, function () use (
            $cacheKey,
            $eventRequest,
            $request,
            $staffUsers,
        ): array {
            $state = Cache::get($cacheKey, ['count' => 0]);
            $blockedUntil = $state['blocked_until'] ?? null;

            if ($blockedUntil !== null && now()->lt(Carbon::parse($blockedUntil))) {
                return [
                    'blocked' => true,
                    'count' => (int) ($state['count'] ?? 5),
                    'remaining_seconds' => max(0, Carbon::parse($blockedUntil)->getTimestamp() - now()->getTimestamp()),
                ];
            }

            foreach ($staffUsers as $staffUser) {
                $staffUser->notify(new EventRequestSubmittedNotification(
                    $eventRequest->id,
                    $eventRequest->title,
                    $eventRequest->department,
                    $eventRequest->venue,
                    $request->user()->name,
                    true,
                ));
            }

            $count = ((int) ($state['count'] ?? 0)) + 1;
            if ($count >= 5) {
                $blockedUntil = now()->addMinutes(30);
                Cache::put($cacheKey, [
                    'count' => 5,
                    'blocked_until' => $blockedUntil->toIso8601String(),
                ], $blockedUntil);

                return [
                    'blocked' => false,
                    'count' => 5,
                    'cooldown_until' => $blockedUntil->toIso8601String(),
                ];
            }

            Cache::forever($cacheKey, ['count' => $count]);

            return ['blocked' => false, 'count' => $count];
        });

        $mailTo = $staffUsers->pluck('email')->filter()->unique()->implode(',');
        $gmailComposeUrl = $mailTo === ''
            ? null
            : 'https://mail.google.com/mail/?view=cm&fs=1&to='.rawurlencode($mailTo)
                .'&su='.rawurlencode('Follow-up for event request EVT-'.str_pad((string) $eventRequest->id, 3, '0', STR_PAD_LEFT))
                .'&body='.rawurlencode("Hello MISO Administrator,\n\nI would like to follow up on my pending event request \"{$eventRequest->title}\" (EVT-".str_pad((string) $eventRequest->id, 3, '0', STR_PAD_LEFT).").\n\nThank you.");

        if ($reminderState['blocked']) {
            return redirect()->route('department.approved-events', [
                'date' => $eventRequest->starts_at->toDateString(),
            ])->with('reminder-limit', [
                'message' => 'You have used all 5 reminders for this request. You can send 5 more after the 30-minute cooldown.',
                'remaining_seconds' => $reminderState['remaining_seconds'],
                'contact_url' => $gmailComposeUrl,
            ]);
        }

        if (isset($reminderState['cooldown_until'])) {
            return redirect()->route('department.approved-events', [
                'date' => $eventRequest->starts_at->toDateString(),
            ])->with('reminder-limit', [
                'message' => 'You have used all 5 reminders for this request. You can send 5 more after the 30-minute cooldown.',
                'remaining_seconds' => 1800,
                'contact_url' => $gmailComposeUrl,
            ])->with('status', 'MISO staff were reminded about this existing request. No duplicate event request was created.');
        }

        return redirect()->route('department.approved-events', [
            'date' => $eventRequest->starts_at->toDateString(),
        ])->with('status', 'MISO staff were reminded about event request EVT-'.str_pad((string) $eventRequest->id, 3, '0', STR_PAD_LEFT).'. Reminder '.$reminderState['count'].' of 5; no duplicate request was created.');
    }

    public function downloadSupportingDocument(EventRequest $eventRequest, int $documentIndex): StreamedResponse
    {
        $document = $this->supportingDocument($eventRequest, $documentIndex);

        return Storage::disk('local')->download($document['path'], basename($document['name']));
    }

    public function previewSupportingDocument(EventRequest $eventRequest, int $documentIndex): View|BinaryFileResponse
    {
        $document = $this->supportingDocument($eventRequest, $documentIndex);
        $extension = strtolower(pathinfo($document['name'], PATHINFO_EXTENSION));
        $path = Storage::disk('local')->path($document['path']);

        if ($extension === 'pdf') {
            return response()->file($path, [
                'Content-Type' => 'application/pdf',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        $documentParts = $extension === 'docx' ? $this->docxDocumentParts($path) : null;
        $message = match (true) {
            $extension === 'doc' => 'This older Word format cannot be previewed in the browser. Download the file to open it.',
            $documentParts === null => 'This document could not be previewed. Download the file to open it.',
            default => null,
        };

        return view('staff.events.document-preview', [
            'filename' => basename($document['name']),
            'headerBlocks' => $documentParts['headers'] ?? [],
            'documentBlocks' => $documentParts['body'] ?? [],
            'footerBlocks' => $documentParts['footers'] ?? [],
            'message' => $message,
        ]);
    }

    public function availability(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'venue' => ['required', 'string', 'max:150'],
            'event_request_id' => ['nullable', 'integer'],
        ]);
        $eventRequestId = $validated['event_request_id'] ?? null;
        if ($eventRequestId !== null) {
            $ownsPendingRequest = EventRequest::query()
                ->whereKey($eventRequestId)
                ->where('user_id', $request->user()->id)
                ->where('status', 'pending')
                ->exists();
            abort_unless($ownsPendingRequest, 404);
        }
        $dayStart = $validated['date'].' 00:00:00';
        $dayEnd = Carbon::parse($validated['date'])->addDay()->toDateString().' 00:00:00';
        $requests = EventRequest::query()
            ->where('venue', $validated['venue'])
            ->where('status', 'pending')
            ->when($eventRequestId !== null, fn (Builder $query) => $query->where('id', '!=', $eventRequestId))
            ->where('starts_at', '<', $dayEnd)
            ->where('ends_at', '>', $dayStart)
            ->orderBy('starts_at')
            ->get(['title', 'department', 'starts_at', 'ends_at', 'status'])
            ->map(fn (EventRequest $event): array => [
                'title' => $event->title,
                'department' => $event->department,
                'starts_at' => $event->starts_at->format('g:i A'),
                'ends_at' => $event->ends_at->format('g:i A'),
                'starts_at_iso' => $event->starts_at->toIso8601String(),
                'ends_at_iso' => $event->ends_at->toIso8601String(),
                'status' => $event->status,
            ]);
        $approvedEvents = Event::query()
            ->where('venue', $validated['venue'])
            ->where('miso_approved', true)
            ->where('starts_at', '<', $dayEnd)
            ->where('ends_at', '>', $dayStart)
            ->orderBy('starts_at')
            ->get(['organizing_department', 'starts_at', 'ends_at', 'title'])
            ->map(fn (Event $event): array => [
                'title' => $event->title,
                'department' => $event->organizing_department,
                'starts_at' => $event->starts_at->format('g:i A'),
                'ends_at' => $event->ends_at->format('g:i A'),
                'starts_at_iso' => $event->starts_at->toIso8601String(),
                'ends_at_iso' => $event->ends_at->toIso8601String(),
                'status' => 'approved',
            ]);

        return response()->json([
            'schedule' => $requests->concat($approvedEvents)->sortBy('starts_at_iso')->values(),
        ]);
    }

    private function notifyMisoStaffOfSubmission(EventRequest $eventRequest, string $requesterName): void
    {
        $staffUsers = User::query()
            ->where(function (Builder $query): void {
                $query->whereHas('assignedRole', fn (Builder $roleQuery) => $roleQuery->where('slug', 'staff'))
                    ->orWhere('role', 'staff');
            })
            ->where('status', 'active')
            ->where('account_status', 'active')
            ->get();

        foreach ($staffUsers as $staffUser) {
            $staffUser->notify(new EventRequestSubmittedNotification(
                $eventRequest->id,
                $eventRequest->title,
                $eventRequest->department,
                $eventRequest->venue,
                $requesterName,
            ));
        }
    }

    /**
     * @return array<string, list<string>>
     */
    private function eventRequestRules(bool $isEdit = false): array
    {
        return [
            'title' => ['required', 'string', 'max:150'],
            'description' => ['required', 'string', 'min:20', 'max:2000'],
            'category' => ['required', Rule::in(EventRequestCategories::options())],
            'other_category' => ['nullable', 'required_if:category,Other', 'string', 'max:100'],
            'venue' => ['required', 'string', 'max:150'],
            'other_venue' => ['nullable', 'required_if:venue,__other', 'string', 'max:150'],
            'event_date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i'],
            'expected_participants' => ['required', 'integer', 'min:100', 'max:100000'],
            'equipment' => ['nullable', 'array', 'max:20'],
            'equipment.*' => ['integer', 'distinct', 'exists:equipment,id'],
            'supporting_files' => $isEdit
                ? ['nullable', 'array', 'max:5']
                : ['required', 'array', 'min:1', 'max:5'],
            'supporting_files.*' => ['file', 'mimes:pdf,doc,docx', 'extensions:pdf,doc,docx', 'max:10240'],
            'requester_remarks' => ['nullable', 'string', 'max:2000'],
        ];
    }

    private function validateBookingWindow(Carbon $startsAt, Carbon $endsAt, SystemSettings $settings): void
    {
        $minimumAdvanceDays = (int) $settings->get('events.minimum_advance_booking_days', 0);
        $maximumDurationDays = (int) $settings->get('events.maximum_booking_duration_days', 30);

        if ($startsAt->lt(now()->startOfDay()->addDays($minimumAdvanceDays))) {
            throw ValidationException::withMessages([
                'event_date' => "Event requests must be submitted at least {$minimumAdvanceDays} day(s) in advance.",
            ]);
        }

        if ($endsAt->greaterThan($startsAt->copy()->addDays($maximumDurationDays))) {
            throw ValidationException::withMessages([
                'end_time' => "An event cannot be scheduled for longer than {$maximumDurationDays} day(s).",
            ]);
        }
    }

    /**
     * @return array{path: string, name: string}
     */
    private function supportingDocument(EventRequest $eventRequest, int $documentIndex): array
    {
        $document = $eventRequest->supporting_files[$documentIndex] ?? null;
        abort_unless(is_array($document) && isset($document['path'], $document['name']), 404);
        abort_unless(Storage::disk('local')->exists($document['path']), 404);

        return [
            'path' => $document['path'],
            'name' => basename($document['name']),
        ];
    }

    /**
     * @return array{headers: list<array<string, mixed>>, body: list<array<string, mixed>>, footers: list<array<string, mixed>>}|null
     */
    private function docxDocumentParts(string $path): ?array
    {
        $archive = new ZipArchive;
        if ($archive->open($path) !== true) {
            return null;
        }

        try {
            $document = $this->docxXml($archive, 'word/document.xml');
            if ($document === null) {
                return null;
            }

            $xpath = new DOMXPath($document);
            $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
            $bodyNodes = $xpath->query('/w:document/w:body');
            $body = $bodyNodes === false ? null : $bodyNodes->item(0);

            if (! $body instanceof \DOMElement) {
                return null;
            }

            $bodyRelationships = $this->docxRelationships($archive, 'word/document.xml');
            $parts = [
                'headers' => [],
                'body' => $this->docxBlocks($xpath, $body, $archive, $bodyRelationships),
                'footers' => [],
            ];

            for ($index = 0; $index < $archive->numFiles; $index++) {
                $entry = $archive->getNameIndex($index);
                if (! is_string($entry) || ! preg_match('#^word/(header|footer)\d+\.xml$#', $entry)) {
                    continue;
                }

                $partDocument = $this->docxXml($archive, $entry);
                if ($partDocument === null) {
                    continue;
                }

                $partXPath = new DOMXPath($partDocument);
                $partXPath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
                $partRoot = $partDocument->documentElement;
                if (! $partRoot instanceof \DOMElement) {
                    continue;
                }

                $partName = str_starts_with($entry, 'word/header') ? 'headers' : 'footers';
                $parts[$partName] = array_merge(
                    $parts[$partName],
                    $this->docxBlocks($partXPath, $partRoot, $archive, $this->docxRelationships($archive, $entry)),
                );
            }

            return $parts;
        } finally {
            $archive->close();
        }
    }

    private function docxXml(ZipArchive $archive, string $entry): ?DOMDocument
    {
        $stat = $archive->statName($entry);
        if (! is_array($stat) || ($stat['size'] ?? PHP_INT_MAX) > 20_000_000) {
            return null;
        }

        $xml = $archive->getFromName($entry);
        if (! is_string($xml)) {
            return null;
        }

        $document = new DOMDocument;
        $previousErrorMode = libxml_use_internal_errors(true);
        try {
            $loaded = $document->loadXML($xml, LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrorMode);
        }

        return $loaded ? $document : null;
    }

    /**
     * @return array<string, string>
     */
    private function docxRelationships(ZipArchive $archive, string $part): array
    {
        $relationshipsPath = dirname($part).'/_rels/'.basename($part).'.rels';
        $document = $this->docxXml($archive, $relationshipsPath);
        if ($document === null) {
            return [];
        }

        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('rel', 'http://schemas.openxmlformats.org/package/2006/relationships');
        $relationshipNodes = $xpath->query('/rel:Relationships/rel:Relationship');
        if ($relationshipNodes === false) {
            return [];
        }

        $relationships = [];
        foreach ($relationshipNodes as $relationship) {
            if (! $relationship instanceof \DOMElement
                || $relationship->getAttribute('TargetMode') === 'External'
                || ! str_contains($relationship->getAttribute('Type'), '/image')) {
                continue;
            }

            $target = str_replace('\\', '/', $relationship->getAttribute('Target'));
            if (str_starts_with($target, '/')) {
                $target = ltrim($target, '/');
            } else {
                $target = dirname($part).'/'.$target;
            }

            $segments = [];
            foreach (explode('/', $target) as $segment) {
                if ($segment === '' || $segment === '.') {
                    continue;
                }
                if ($segment === '..') {
                    $segments = [];
                    break;
                }
                $segments[] = $segment;
            }

            if ($segments !== []) {
                $relationships[$relationship->getAttribute('Id')] = implode('/', $segments);
            }
        }

        return $relationships;
    }

    /**
     * @param  array<string, string>  $relationships
     * @return list<array<string, mixed>>
     */
    private function docxBlocks(DOMXPath $xpath, \DOMElement $parent, ZipArchive $archive, array $relationships): array
    {
        $blocks = [];
        foreach ($parent->childNodes as $child) {
            if (! $child instanceof \DOMElement) {
                continue;
            }

            if ($child->localName === 'p') {
                $blocks[] = $this->docxParagraph($xpath, $child, $archive, $relationships);
            } elseif ($child->localName === 'tbl') {
                $blocks[] = $this->docxTable($xpath, $child, $archive, $relationships);
            }
        }

        return $blocks;
    }

    /**
     * @param  array<string, string>  $relationships
     * @return array<string, mixed>
     */
    private function docxParagraph(DOMXPath $xpath, \DOMElement $paragraph, ZipArchive $archive, array $relationships): array
    {
        $style = [];
        $alignment = $this->docxQueryFirst($xpath, './w:pPr/w:jc', $paragraph)?->attributes?->getNamedItem('val')?->nodeValue;
        if (in_array($alignment, ['left', 'center', 'right', 'both'], true)) {
            $style[] = 'text-align:'.($alignment === 'both' ? 'justify' : $alignment);
        }

        $indent = $this->docxQueryFirst($xpath, './w:pPr/w:ind', $paragraph);
        if ($indent instanceof \DOMElement) {
            foreach (['left' => 'margin-left', 'right' => 'margin-right', 'firstLine' => 'text-indent'] as $attribute => $property) {
                $value = $indent->getAttributeNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', $attribute);
                if ($value !== '' && preg_match('/^-?\d+$/', $value)) {
                    $style[] = $property.':'.((int) $value / 20).'pt';
                }
            }
            $hanging = $indent->getAttributeNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'hanging');
            if ($hanging !== '' && preg_match('/^\d+$/', $hanging)) {
                $style[] = 'text-indent:-'.((int) $hanging / 20).'pt';
            }
        }

        $spacing = $this->docxQueryFirst($xpath, './w:pPr/w:spacing', $paragraph);
        if ($spacing instanceof \DOMElement) {
            $after = $spacing->getAttributeNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'after');
            if ($after !== '' && preg_match('/^\d+$/', $after)) {
                $style[] = 'margin-bottom:'.min((int) $after / 20, 72).'pt';
            }
        }

        $numbered = $this->docxQueryHas($xpath, './w:pPr/w:numPr', $paragraph);
        $parts = $this->docxParagraphParts($paragraph, $archive, $relationships);

        return [
            'type' => 'paragraph',
            'style' => implode(';', $style),
            'list_item' => $numbered,
            'parts' => $parts,
        ];
    }

    /**
     * @param  array<string, string>  $relationships
     * @return list<array<string, mixed>>
     */
    private function docxParagraphParts(\DOMElement $parent, ZipArchive $archive, array $relationships): array
    {
        $parts = [];
        foreach ($parent->childNodes as $child) {
            if (! $child instanceof \DOMElement) {
                continue;
            }

            if ($child->localName === 'r') {
                array_push($parts, ...$this->docxRunParts($child, $archive, $relationships));
            } elseif (in_array($child->localName, ['hyperlink', 'smartTag', 'sdt', 'customXml'], true)) {
                array_push($parts, ...$this->docxParagraphParts($child, $archive, $relationships));
            }
        }

        return $parts;
    }

    /**
     * @param  array<string, string>  $relationships
     * @return list<array<string, mixed>>
     */
    private function docxRunParts(\DOMElement $run, ZipArchive $archive, array $relationships): array
    {
        $style = [];
        $formatting = null;
        foreach ($run->childNodes as $child) {
            if ($child instanceof \DOMElement && $child->localName === 'rPr') {
                $formatting = $child;
                break;
            }
        }

        if ($formatting instanceof \DOMElement) {
            foreach (['b' => 'font-weight:bold', 'i' => 'font-style:italic', 'strike' => 'text-decoration:line-through'] as $tag => $declaration) {
                $node = null;
                foreach ($formatting->childNodes as $formatNode) {
                    if ($formatNode instanceof \DOMElement && $formatNode->localName === $tag) {
                        $node = $formatNode;
                        break;
                    }
                }
                if ($node instanceof \DOMElement && $node->getAttributeNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'val') !== '0') {
                    $style[] = $declaration;
                }
            }

            foreach ($formatting->childNodes as $formatNode) {
                if (! $formatNode instanceof \DOMElement) {
                    continue;
                }

                $value = $formatNode->getAttributeNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'val');
                if ($formatNode->localName === 'u' && $value !== 'none') {
                    $style[] = 'text-decoration:underline';
                } elseif ($formatNode->localName === 'color' && preg_match('/^[0-9A-Fa-f]{6}$/', $value)) {
                    $style[] = 'color:#'.$value;
                } elseif ($formatNode->localName === 'sz' && ctype_digit($value)) {
                    $style[] = 'font-size:'.min((int) $value / 2, 96).'pt';
                } elseif ($formatNode->localName === 'vertAlign' && in_array($value, ['superscript', 'subscript'], true)) {
                    $style[] = 'vertical-align:'.($value === 'superscript' ? 'super' : 'sub');
                }
            }
        }
        $runStyle = implode(';', $style);
        $parts = [];

        foreach ($run->childNodes as $child) {
            if (! $child instanceof \DOMElement) {
                continue;
            }

            if ($child->localName === 't') {
                $parts[] = ['type' => 'text', 'text' => $child->textContent, 'style' => $runStyle];
            } elseif ($child->localName === 'tab') {
                $parts[] = ['type' => 'text', 'text' => "\t", 'style' => $runStyle];
            } elseif (in_array($child->localName, ['br', 'cr'], true)) {
                $breakType = $child->getAttributeNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'type');
                $parts[] = $breakType === 'page'
                    ? ['type' => 'page-break']
                    : ['type' => 'text', 'text' => "\n", 'style' => $runStyle];
            } elseif ($child->localName === 'drawing' || $child->localName === 'pict') {
                $image = $this->docxImage($child, $archive, $relationships);
                if ($image !== null) {
                    $parts[] = $image;
                }
            }
        }

        return $parts;
    }

    /**
     * @param  array<string, string>  $relationships
     * @return array<string, mixed>|null
     */
    private function docxImage(\DOMElement $drawing, ZipArchive $archive, array $relationships): ?array
    {
        $xpath = new DOMXPath($drawing->ownerDocument);
        $xpath->registerNamespace('a', 'http://schemas.openxmlformats.org/drawingml/2006/main');
        $xpath->registerNamespace('r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');
        $xpath->registerNamespace('wp', 'http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing');
        $imageNode = $this->docxQueryFirst($xpath, './/a:blip', $drawing);
        $relationshipId = $imageNode?->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'embed');
        $imagePath = is_string($relationshipId) ? ($relationships[$relationshipId] ?? null) : null;
        if ($imagePath === null) {
            return null;
        }

        $stat = $archive->statName($imagePath);
        if (! is_array($stat) || ($stat['size'] ?? PHP_INT_MAX) > 8_000_000) {
            return null;
        }

        $contents = $archive->getFromName($imagePath);
        if (! is_string($contents) || $contents === '') {
            return null;
        }

        $mimeType = (new \finfo(FILEINFO_MIME_TYPE))->buffer($contents);
        if (! in_array($mimeType, ['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'image/bmp'], true)) {
            return null;
        }

        $extent = $this->docxQueryFirst($xpath, './/wp:extent', $drawing);
        $width = null;
        if ($extent instanceof \DOMElement && ctype_digit($extent->getAttribute('cx'))) {
            $width = min((int) round((int) $extent->getAttribute('cx') / 9525), 600);
        }

        $description = $this->docxQueryFirst($xpath, './/wp:docPr', $drawing)?->attributes?->getNamedItem('descr')?->nodeValue;

        return [
            'type' => 'image',
            'src' => 'data:'.$mimeType.';base64,'.base64_encode($contents),
            'alt' => is_string($description) ? $description : 'Document image',
            'width' => $width,
        ];
    }

    /**
     * @param  array<string, string>  $relationships
     * @return array{type: string, rows: list<list<list<array<string, mixed>>>>}
     */
    private function docxTable(DOMXPath $xpath, \DOMElement $table, ZipArchive $archive, array $relationships): array
    {
        $rows = [];
        $rowNodes = $xpath->query('./w:tr', $table);
        if ($rowNodes !== false) {
            foreach ($rowNodes as $rowNode) {
                if (! $rowNode instanceof \DOMElement) {
                    continue;
                }
                $cells = [];
                $cellNodes = $xpath->query('./w:tc', $rowNode);
                if ($cellNodes !== false) {
                    foreach ($cellNodes as $cellNode) {
                        if ($cellNode instanceof \DOMElement) {
                            $cells[] = $this->docxBlocks($xpath, $cellNode, $archive, $relationships);
                        }
                    }
                }
                $rows[] = $cells;
            }
        }

        return ['type' => 'table', 'rows' => $rows];
    }

    private function docxQueryFirst(DOMXPath $xpath, string $query, ?\DOMNode $context = null): ?\DOMNode
    {
        $nodes = $xpath->query($query, $context);

        return $nodes === false ? null : $nodes->item(0);
    }

    private function docxQueryHas(DOMXPath $xpath, string $query, ?\DOMNode $context = null): bool
    {
        $nodes = $xpath->query($query, $context);

        return $nodes !== false && $nodes->length > 0;
    }
}
