<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Equipment;
use App\Models\Event;
use App\Models\EventRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $stats = [
            'department_users' => User::whereHas('assignedRole', fn ($query) => $query->where('slug', 'department_user'))->count(),
            'staff' => User::whereHas('assignedRole', fn ($query) => $query->where('slug', 'staff'))->count(),
            'available_equipment' => Equipment::query()
                ->where('availability_status', 'available')
                ->sum('available_quantity'),
            'approved_events' => Event::publicApproved()->count(),
        ];

        $upcomingEvents = Event::publicApproved()
            ->where('ends_at', '>=', now())
            ->orderBy('starts_at')
            ->limit(8)
            ->get(['id', 'title', 'organizing_department', 'starts_at', 'ends_at', 'venue']);

        $recentEquipment = Equipment::query()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(5)
            ->get(['id', 'name', 'category', 'quantity', 'available_quantity', 'availability_status', 'image_path', 'created_at']);
        $currentMonth = CarbonImmutable::now()->startOfMonth();
        $calendarEvents = $this->calendarEventsForMonth($currentMonth);

        return view('admin.dashboard', compact('stats', 'upcomingEvents', 'recentEquipment', 'currentMonth', 'calendarEvents'));
    }

    public function calendarEvents(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
        ]);
        $month = CarbonImmutable::parse($validated['month'].'-01')->startOfMonth();

        return response()->json($this->calendarEventsForMonth($month));
    }

    private function calendarEventsForMonth(CarbonImmutable $month): Collection
    {
        $approvedEvents = Event::publicApproved()
            ->whereBetween('starts_at', [$month->startOfMonth(), $month->endOfMonth()])
            ->orderBy('starts_at')
            ->get(['id', 'title', 'venue', 'starts_at', 'ends_at'])
            ->map(fn (Event $event): array => [
                'id' => 'event-'.$event->id,
                'title' => $event->title,
                'date' => $event->starts_at->toDateString(),
                'start_time' => $event->starts_at->format('g:i A'),
                'end_time' => $event->ends_at->format('g:i A'),
                'venue' => $event->venue,
                'status' => ! $event->starts_at->isFuture() && ! $event->ends_at->isPast() ? 'ongoing' : 'approved',
            ]);

        $pendingRequests = EventRequest::query()
            ->where('status', 'pending')
            ->whereBetween('starts_at', [$month->startOfMonth(), $month->endOfMonth()])
            ->orderBy('starts_at')
            ->get(['id', 'title', 'venue', 'starts_at', 'ends_at'])
            ->map(fn (EventRequest $request): array => [
                'id' => 'request-'.$request->id,
                'title' => $request->title,
                'date' => $request->starts_at->toDateString(),
                'start_time' => $request->starts_at->format('g:i A'),
                'end_time' => $request->ends_at->format('g:i A'),
                'venue' => $request->venue,
                'status' => 'pending',
            ]);

        return $approvedEvents
            ->concat($pendingRequests)
            ->sortBy(fn (array $event): string => $event['date'].' '.$event['start_time'])
            ->values();
    }
}
