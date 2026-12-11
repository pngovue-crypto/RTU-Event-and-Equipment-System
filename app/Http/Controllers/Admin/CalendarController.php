<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\EventRequest;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CalendarController extends Controller
{
    public function approvedEvents(Request $request): View
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'department' => ['nullable', 'string', 'max:150'],
            'category' => ['nullable', 'string', 'max:150'],
            'venue' => ['nullable', 'string', 'max:150'],
        ]);
        $now = now();
        $search = trim($validated['search'] ?? '');
        $department = trim($validated['department'] ?? '');
        $category = trim($validated['category'] ?? '');
        $venue = trim($validated['venue'] ?? '');

        $eventsQuery = Event::publicApproved()
            ->where('ends_at', '>=', $now)
            ->when($department !== '', fn (Builder $query) => $query->where('organizing_department', $department))
            ->when($category !== '', fn (Builder $query) => $query->where('category', $category))
            ->when($venue !== '', fn (Builder $query) => $query->where('venue', $venue))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('title', 'like', '%'.$search.'%')
                        ->orWhere('organizing_department', 'like', '%'.$search.'%')
                        ->orWhere('venue', 'like', '%'.$search.'%');
                });
            });

        $events = $eventsQuery
            ->orderBy('starts_at')
            ->paginate(15)
            ->withQueryString();

        $eventStats = [
            'approved' => Event::publicApproved()->count(),
            'pending' => EventRequest::query()->where('status', 'pending')->count(),
            'upcoming' => Event::publicApproved()
                ->whereBetween('starts_at', [$now, $now->copy()->addDays(7)])
                ->count(),
        ];
        $departments = Event::publicApproved()->whereNotNull('organizing_department')->distinct()->orderBy('organizing_department')->pluck('organizing_department');
        $categories = Event::publicApproved()->distinct()->orderBy('category')->pluck('category');
        $venues = Event::publicApproved()->distinct()->orderBy('venue')->pluck('venue');

        return view('admin.approved-events', compact('events', 'eventStats', 'search', 'department', 'category', 'venue', 'departments', 'categories', 'venues'));
    }

    public function eventHistory(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'department' => ['nullable', 'string', 'max:150'],
            'category' => ['nullable', 'string', 'max:150'],
            'venue' => ['nullable', 'string', 'max:150'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $search = trim($validated['search'] ?? '');

        $events = Event::publicApproved()
            ->where('ends_at', '<', now())
            ->when(filled($validated['department'] ?? null), fn (Builder $query) => $query->where('organizing_department', $validated['department']))
            ->when(filled($validated['category'] ?? null), fn (Builder $query) => $query->where('category', $validated['category']))
            ->when(filled($validated['venue'] ?? null), fn (Builder $query) => $query->where('venue', $validated['venue']))
            ->when($search !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($search): void {
                $query->where('title', 'like', '%'.$search.'%')
                    ->orWhere('organizing_department', 'like', '%'.$search.'%')
                    ->orWhere('venue', 'like', '%'.$search.'%');
            }))
            ->orderByDesc('ends_at')
            ->paginate(15);

        return response()->json([
            'data' => $events->getCollection()->map(fn (Event $event): array => [
                'id' => $event->id,
                'reference' => 'EVT-'.str_pad((string) $event->id, 4, '0', STR_PAD_LEFT),
                'title' => $event->title,
                'category' => $event->category,
                'department' => $event->organizing_department,
                'starts_at' => $event->starts_at->format('M j, Y g:i A'),
                'ends_at' => $event->ends_at->format('M j, Y g:i A'),
                'venue' => $event->venue,
            ])->all(),
            'current_page' => $events->currentPage(),
            'last_page' => $events->lastPage(),
            'total' => $events->total(),
        ]);
    }

    public function index(Request $request): View
    {
        $month = $request->filled('month') ? Carbon::parse($request->string('month')->toString().'-01') : now()->startOfMonth();

        $eventRecords = Event::publicApproved()
            ->whereBetween('starts_at', [$month->copy()->startOfMonth(), $month->copy()->endOfMonth()])
            ->get();
        $requestRecords = EventRequest::query()
            ->whereBetween('starts_at', [$month->copy()->startOfMonth(), $month->copy()->endOfMonth()])
            ->get();

        $eventsByDate = [];
        foreach ($eventRecords as $event) {
            $eventsByDate[$event->starts_at->format('Y-m-d')][] = [
                'title' => $event->title,
                'status' => ! $event->starts_at->isFuture() && ! $event->ends_at->isPast() ? 'ongoing' : 'approved',
                'venue' => $event->venue,
                'id' => $event->id,
            ];
        }
        foreach ($requestRecords as $requestRecord) {
            $eventsByDate[$requestRecord->starts_at->format('Y-m-d')][] = [
                'title' => $requestRecord->title,
                'status' => $requestRecord->status,
                'venue' => $requestRecord->venue,
                'id' => $requestRecord->id,
            ];
        }

        return view('admin.calendar', [
            'month' => $month,
            'eventsByDate' => $eventsByDate,
        ]);
    }

    public function events(Request $request): JsonResponse
    {
        $events = Event::publicApproved()->get(['id', 'title', 'venue', 'starts_at', 'ends_at']);
        $requests = EventRequest::query()->get(['id', 'title', 'venue', 'starts_at', 'ends_at', 'status']);

        $payload = $events->map(fn (Event $event) => [
            'id' => 'event-'.$event->id,
            'title' => $event->title,
            'start' => $event->starts_at->toIso8601String(),
            'end' => $event->ends_at->toIso8601String(),
            'color' => ! $event->starts_at->isFuture() && ! $event->ends_at->isPast() ? '#16866a' : '#1761cf',
            'extendedProps' => [
                'venue' => $event->venue,
                'status' => ! $event->starts_at->isFuture() && ! $event->ends_at->isPast() ? 'ongoing' : 'approved',
            ],
        ]);

        foreach ($requests as $requestRecord) {
            $payload->push([
                'id' => 'request-'.$requestRecord->id,
                'title' => $requestRecord->title,
                'start' => $requestRecord->starts_at->toIso8601String(),
                'end' => $requestRecord->ends_at->toIso8601String(),
                'color' => match ($requestRecord->status) {
                    'approved' => '#1761cf',
                    'rejected' => '#d94b4b',
                    'cancelled' => '#9ca3af',
                    default => '#f59e0b',
                },
                'extendedProps' => ['venue' => $requestRecord->venue, 'status' => $requestRecord->status],
            ]);
        }

        return response()->json($payload);
    }
}
