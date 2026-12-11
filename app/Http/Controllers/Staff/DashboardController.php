<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\EquipmentRequest;
use App\Models\Event;
use App\Models\EventRequest;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $staff = $request->user();
        $canReviewEvents = $staff->hasPermission('events.review');
        $canManageEquipment = $staff->hasPermission('equipment.manage');
        $pendingEvents = $canReviewEvents
            ? EventRequest::with('user')->where('status', 'pending')->latest()->limit(5)->get()
            : collect();
        $pendingEquipment = $canManageEquipment
            ? EquipmentRequest::with(['user', 'equipment'])->where('status', 'pending')->latest()->limit(5)->get()
            : collect();
        $approvedEvents = $canReviewEvents
            ? EventRequest::with('user')
                ->where('status', 'approved')
                ->where('processed_by', $staff->id)
                ->latest('processed_at')
                ->limit(5)
                ->get()
            : collect();
        $approvedEquipment = $canManageEquipment
            ? EquipmentRequest::with(['user', 'equipment'])
                ->whereIn('status', ['reserved', 'borrowed'])
                ->where('processed_by', $staff->id)
                ->latest('processed_at')
                ->limit(5)
                ->get()
            : collect();
        $stats = [
            'pending_events' => $canReviewEvents
                ? EventRequest::where('status', 'pending')->count()
                : 0,
            'pending_equipment' => $canManageEquipment
                ? EquipmentRequest::where('status', 'pending')->count()
                : 0,
            'approved_events' => $canReviewEvents
                ? EventRequest::where('status', 'approved')->where('processed_by', $staff->id)->count()
                : 0,
            'approved_equipment' => $canManageEquipment
                ? EquipmentRequest::whereIn('status', ['reserved', 'borrowed'])->where('processed_by', $staff->id)->count()
                : 0,
        ];
        $currentMonth = CarbonImmutable::now()->startOfMonth();
        $calendarEvents = $this->calendarEventsForMonth($currentMonth, $canReviewEvents);

        return view('staff.dashboard', [
            'approvedEquipment' => $approvedEquipment,
            'approvedEvents' => $approvedEvents,
            'calendarEvents' => $calendarEvents,
            'canManageEquipment' => $canManageEquipment,
            'canReviewEvents' => $canReviewEvents,
            'currentMonth' => $currentMonth,
            'pendingEquipment' => $pendingEquipment,
            'pendingEvents' => $pendingEvents,
            'stats' => $stats,
        ]);
    }

    public function calendarEvents(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
        ]);

        return response()->json($this->calendarEventsForMonth(
            CarbonImmutable::parse($validated['month'].'-01')->startOfMonth(),
            $request->user()->hasPermission('events.review'),
        ));
    }

    private function calendarEventsForMonth(CarbonImmutable $month, bool $includePendingRequests): Collection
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
                'sort_at' => $event->starts_at->toIso8601String(),
            ]);

        $pendingRequests = $includePendingRequests
            ? EventRequest::query()
                ->where('status', 'pending')
                ->whereBetween('starts_at', [$month->startOfMonth(), $month->endOfMonth()])
                ->orderBy('starts_at')
                ->get(['id', 'title', 'venue', 'starts_at', 'ends_at'])
                ->map(fn (EventRequest $eventRequest): array => [
                    'id' => 'request-'.$eventRequest->id,
                    'title' => $eventRequest->title,
                    'date' => $eventRequest->starts_at->toDateString(),
                    'start_time' => $eventRequest->starts_at->format('g:i A'),
                    'end_time' => $eventRequest->ends_at->format('g:i A'),
                    'venue' => $eventRequest->venue,
                    'status' => 'pending',
                    'sort_at' => $eventRequest->starts_at->toIso8601String(),
                ])
            : collect();

        return $approvedEvents
            ->concat($pendingRequests)
            ->sortBy('sort_at')
            ->values()
            ->map(static function (array $event): array {
                unset($event['sort_at']);

                return $event;
            });
    }
}
