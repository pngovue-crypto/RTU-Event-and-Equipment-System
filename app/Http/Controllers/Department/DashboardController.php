<?php

namespace App\Http\Controllers\Department;

use App\Http\Controllers\Controller;
use App\Models\Equipment;
use App\Models\EquipmentRequest;
use App\Models\Event;
use App\Models\EventRequest;
use App\Support\EventRequestCategories;
use App\Support\EventRequestVenues;
use App\Support\UserPreferences;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $userId = $request->user()->id;
        $stats = [
            'borrowed_units' => EquipmentRequest::where('user_id', $userId)
                ->where('status', 'borrowed')
                ->sum('quantity'),
            'event_requests' => EventRequest::where('user_id', $userId)->count(),
            'pending_requests' => EventRequest::where('user_id', $userId)->where('status', 'pending')->count()
                + EquipmentRequest::where('user_id', $userId)->where('status', 'pending')->count(),
            'available_equipment' => Equipment::where('is_public', true)
                ->where('availability_status', 'available')
                ->sum('available_quantity'),
        ];

        return view('department.dashboard', [
            'equipment' => Equipment::where('is_public', true)
                ->where('availability_status', 'available')
                ->latest()
                ->limit(8)
                ->get(),
            'stats' => $stats,
        ]);
    }

    public function approvedEvents(Request $request): View
    {
        $validated = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $selectedDate = CarbonImmutable::parse($validated['date'] ?? today()->toDateString());
        $dayStartsAt = $selectedDate->startOfDay();
        $dayEndsAt = $dayStartsAt->addDay();
        $calendarView = app(UserPreferences::class)->forUser($request->user())['display']['calendar_view'];
        $calendarPeriodStart = match ($calendarView) {
            'day' => $dayStartsAt,
            'month' => $selectedDate->startOfMonth(),
            default => $selectedDate->startOfWeek(),
        };
        $calendarPeriodEnd = match ($calendarView) {
            'day' => $calendarPeriodStart->addDay(),
            'month' => $calendarPeriodStart->addMonth(),
            default => $calendarPeriodStart->addWeek(),
        };
        $calendarDayCount = match ($calendarView) {
            'day' => 1,
            'month' => $calendarPeriodStart->daysInMonth,
            default => 7,
        };
        $search = trim($validated['search'] ?? '');
        $eventIdSearch = str_starts_with(strtoupper($search), 'EVT-')
            ? substr($search, 4)
            : $search;
        $approvedEvents = Event::publicApproved()
            ->with('eventRequest:id,user_id')
            ->when($search === '', fn ($query) => $query
                ->where('starts_at', '<', $dayEndsAt)
                ->where('ends_at', '>=', $dayStartsAt))
            ->when($search !== '', fn ($query) => $query
                ->where(function ($query) use ($search, $eventIdSearch): void {
                    $query->where('title', 'like', '%'.$search.'%')
                        ->orWhere('category', 'like', '%'.$search.'%')
                        ->orWhere('venue', 'like', '%'.$search.'%')
                        ->orWhere('organizing_department', 'like', '%'.$search.'%');

                    if (ctype_digit($eventIdSearch)) {
                        $query->orWhere('id', (int) $eventIdSearch)
                            ->orWhere('event_request_id', (int) $eventIdSearch);
                    }
                }))
            ->orderBy('starts_at')
            ->get()
            ->map(fn (Event $event): array => [
                'title' => $event->title,
                'category' => $event->category,
                'department' => $event->organizing_department,
                'venue' => $event->venue,
                'event_request_id' => $event->event_request_id,
                'dom_id' => $event->event_request_id
                    ? 'event-request-'.$event->event_request_id
                    : 'event-'.$event->id,
                'starts_at' => $event->starts_at,
                'ends_at' => $event->ends_at,
                'status' => ! $event->starts_at->isFuture() && ! $event->ends_at->isPast() ? 'ongoing' : 'approved',
                'is_own_request' => $event->eventRequest !== null
                    && (int) $event->eventRequest->user_id === $request->user()->id,
                'is_past' => $event->ends_at->lt(now()),
                'art_variant' => abs(crc32((string) $event->id)) % 3,
                'url' => route('events.show', $event),
            ]);
        $ownRequests = EventRequest::query()
            ->where('user_id', $request->user()->id)
            ->whereIn('status', ['pending', 'rejected'])
            ->when($search === '', fn ($query) => $query
                ->where('starts_at', '>=', $dayStartsAt)
                ->where('starts_at', '<', $dayEndsAt))
            ->when($search !== '', fn ($query) => $query
                ->where(function ($query) use ($search, $eventIdSearch): void {
                    $query->where('title', 'like', '%'.$search.'%')
                        ->orWhere('category', 'like', '%'.$search.'%')
                        ->orWhere('venue', 'like', '%'.$search.'%')
                        ->orWhere('department', 'like', '%'.$search.'%');

                    if (ctype_digit($eventIdSearch)) {
                        $query->orWhere('id', (int) $eventIdSearch);
                    }
                }))
            ->orderBy('starts_at')
            ->get()
            ->map(fn (EventRequest $eventRequest): array => [
                'event_request_id' => $eventRequest->id,
                'title' => $eventRequest->title,
                'category' => $eventRequest->category,
                'department' => $eventRequest->department,
                'venue' => $eventRequest->venue,
                'starts_at' => $eventRequest->starts_at,
                'ends_at' => $eventRequest->ends_at,
                'description' => $eventRequest->description,
                'expected_participants' => $eventRequest->expected_participants,
                'requester_remarks' => $eventRequest->requester_remarks,
                'equipment_requirements' => $eventRequest->equipment_requirements ?? [],
                'supporting_files' => $eventRequest->supporting_files ?? [],
                'status' => $eventRequest->status,
                'rejection_reason' => $eventRequest->remarks,
                'is_own_request' => true,
                'dom_id' => 'event-request-'.$eventRequest->id,
                'reminder_count' => (int) data_get(Cache::get(
                    'event-request-reminder:'.$request->user()->id.':'.$eventRequest->id,
                    [],
                ), 'count', 0),
                'is_past' => $eventRequest->ends_at->lt(now()),
                'art_variant' => abs(crc32((string) $eventRequest->id)) % 3,
                'url' => null,
            ]);
        $calendarApprovedEvents = Event::publicApproved()
            ->where('ends_at', '>=', $calendarPeriodStart)
            ->where('starts_at', '<', $calendarPeriodEnd)
            ->get(['starts_at', 'ends_at']);
        $calendarPendingRequests = EventRequest::query()
            ->where('user_id', $request->user()->id)
            ->whereIn('status', ['pending', 'rejected'])
            ->where('starts_at', '>=', $calendarPeriodStart)
            ->where('starts_at', '<', $calendarPeriodEnd)
            ->get(['starts_at', 'status']);
        $calendarStatusByDate = [];

        foreach ($calendarApprovedEvents as $event) {
            $date = $event->starts_at->lessThan($dayStartsAt)
                ? $dayStartsAt->toDateString()
                : $event->starts_at->toDateString();
            $status = ! $event->starts_at->isFuture() && ! $event->ends_at->isPast() ? 'ongoing' : 'approved';
            $calendarStatusByDate[$date] = $status === 'ongoing'
                ? $status
                : ($calendarStatusByDate[$date] ?? $status);
        }

        foreach ($calendarPendingRequests as $eventRequest) {
            $date = $eventRequest->starts_at->toDateString();
            if ($eventRequest->status === 'rejected'
                || ! in_array($calendarStatusByDate[$date] ?? null, ['rejected', 'ongoing'], true)) {
                $calendarStatusByDate[$date] = $eventRequest->status;
            }
        }
        $ownEventRequests = EventRequest::query()
            ->where('user_id', $request->user()->id)
            ->where(function (Builder $query): void {
                $query->where(function (Builder $upcomingRequests): void {
                    $upcomingRequests->whereIn('status', ['pending', 'approved'])
                        ->where('starts_at', '>=', now());
                })->orWhere('status', 'rejected');
            })
            ->orderBy('starts_at')
            ->get(['id', 'title', 'venue', 'starts_at', 'status']);
        $scheduleEvents = $approvedEvents
            ->concat($ownRequests)
            ->sortBy(fn (array $event): string => $event['starts_at']->toIso8601String())
            ->values();

        return view('department.approved-events', [
            'scheduleEvents' => $scheduleEvents,
            'selectedDate' => $selectedDate,
            'calendarView' => $calendarView,
            'calendarStatusByDate' => $calendarStatusByDate,
            'ownEventRequests' => $ownEventRequests,
            'calendarDates' => collect(range(0, $calendarDayCount - 1))
                ->map(fn (int $offset): CarbonImmutable => $calendarPeriodStart->addDays($offset)),
            'previousWeekDate' => match ($calendarView) {
                'day' => $selectedDate->subDay()->toDateString(),
                'month' => $selectedDate->startOfMonth()->subMonth()->toDateString(),
                default => $selectedDate->subWeek()->toDateString(),
            },
            'nextWeekDate' => match ($calendarView) {
                'day' => $selectedDate->addDay()->toDateString(),
                'month' => $selectedDate->startOfMonth()->addMonth()->toDateString(),
                default => $selectedDate->addWeek()->toDateString(),
            },
            'search' => $search,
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

    public function activityHistory(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', 'in:event,equipment'],
            'from_date' => ['nullable', 'date_format:Y-m-d', 'required_with:to_date'],
            'to_date' => ['nullable', 'date_format:Y-m-d', 'required_with:from_date', 'after_or_equal:from_date'],
        ]);
        $userId = $request->user()->id;
        $type = $filters['type'] ?? 'event';
        $search = trim($filters['q'] ?? '');
        $eventIdSearch = str_starts_with(strtoupper($search), 'EVT-')
            ? substr($search, 4)
            : $search;
        $eventRequests = $type === 'equipment'
            ? collect()
            : EventRequest::query()
                ->where('user_id', $userId)
                ->when(filled($filters['from_date'] ?? null), fn ($query) => $query
                    ->whereDate('created_at', '>=', $filters['from_date'])
                    ->whereDate('created_at', '<=', $filters['to_date']))
                ->when($search !== '', function ($query) use ($search, $eventIdSearch): void {
                    $query->where(function ($query) use ($search, $eventIdSearch): void {
                        $query->where('title', 'like', '%'.$search.'%')
                            ->orWhere('category', 'like', '%'.$search.'%')
                            ->orWhere('venue', 'like', '%'.$search.'%');

                        if (ctype_digit($eventIdSearch)) {
                            $query->orWhere('id', (int) $eventIdSearch);
                        }
                    });
                })
                ->latest()
                ->limit(200)
                ->get()
                ->map(fn (EventRequest $eventRequest): array => [
                    'event_id' => 'EVT-'.str_pad((string) $eventRequest->id, 3, '0', STR_PAD_LEFT),
                    'event_name' => $eventRequest->title,
                    'event_type' => $eventRequest->category,
                    'date' => $eventRequest->created_at->format('M j, Y g:i A'),
                    'requested_at' => $eventRequest->created_at->format('M j, Y g:i A'),
                    'activity' => 'Event request submitted',
                    'item' => $eventRequest->title,
                    'status' => ucfirst($eventRequest->status),
                    'venue' => $eventRequest->venue,
                    'event_schedule' => $eventRequest->starts_at->format('M j, Y g:i A').' – '.$eventRequest->ends_at->format('g:i A'),
                    'expected_participants' => $eventRequest->expected_participants,
                    'equipment_requirements' => filled($eventRequest->equipment_requirements)
                        ? implode(', ', $eventRequest->equipment_requirements)
                        : 'None requested',
                    'requester_remarks' => $eventRequest->requester_remarks ?: '—',
                    'details' => $eventRequest->venue.' · '.$eventRequest->starts_at->format('M j, Y g:i A'),
                    'sort' => $eventRequest->created_at->timestamp,
                ]);
        $equipmentRequests = $type === 'event'
            ? collect()
            : EquipmentRequest::query()
                ->with('equipment')
                ->where('user_id', $userId)
                ->when(filled($filters['from_date'] ?? null), fn ($query) => $query
                    ->whereDate('created_at', '>=', $filters['from_date'])
                    ->whereDate('created_at', '<=', $filters['to_date']))
                ->when(filled($filters['q'] ?? null), fn ($query) => $query
                    ->where(function ($query) use ($filters): void {
                        $query->where('purpose', 'like', '%'.$filters['q'].'%')
                            ->orWhereHas('equipment', fn ($equipmentQuery) => $equipmentQuery->where('name', 'like', '%'.$filters['q'].'%'));
                    }))
                ->latest()
                ->limit(200)
                ->get()
                ->map(fn (EquipmentRequest $equipmentRequest): array => [
                    'request_id' => 'EQR-'.str_pad((string) $equipmentRequest->id, 3, '0', STR_PAD_LEFT),
                    'date' => $equipmentRequest->created_at->format('M j, Y g:i A'),
                    'requested_at' => $equipmentRequest->created_at->format('M j, Y g:i A'),
                    'activity' => 'Equipment request submitted',
                    'item' => $equipmentRequest->equipment?->name ?? 'Equipment',
                    'equipment' => $equipmentRequest->equipment?->name ?? 'Equipment',
                    'status' => ucfirst($equipmentRequest->status),
                    'needed_on' => $equipmentRequest->needed_on?->format('M j, Y') ?? 'No due date',
                    'quantity' => $equipmentRequest->quantity,
                    'purpose' => $equipmentRequest->purpose,
                    'details' => $equipmentRequest->needed_on?->format('M j, Y') ?? 'No due date',
                    'sort' => $equipmentRequest->created_at->timestamp,
                ]);

        return response()->json([
            'type' => $type,
            'records' => $eventRequests->concat($equipmentRequests)
                ->sortByDesc('sort')
                ->take(300)
                ->values()
                ->map(fn (array $record): array => collect($record)->except('sort')->all()),
        ]);
    }
}
