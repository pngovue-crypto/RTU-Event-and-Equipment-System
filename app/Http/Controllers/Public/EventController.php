<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Event;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EventController extends Controller
{
    public function index(Request $request): View
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:100'],
            'department' => ['nullable', 'string', 'max:100'],
            'date' => ['nullable', 'date'],
            'status' => ['nullable', 'in:upcoming,past'],
            'sort' => ['nullable', 'in:upcoming,newest'],
        ]);

        $events = Event::publicApproved()
            ->when($validated['q'] ?? null, function ($query, string $search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('title', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%")
                        ->orWhere('organizing_department', 'like', "%{$search}%")
                        ->orWhere('venue', 'like', "%{$search}%");
                });
            })
            ->when($validated['category'] ?? null, fn ($query, string $category) => $query->where('category', $category))
            ->when($validated['department'] ?? null, fn ($query, string $department) => $query->where('organizing_department', $department))
            ->when($validated['date'] ?? null, fn ($query, string $date) => $query->whereDate('starts_at', $date))
            ->when(($validated['status'] ?? null) === 'upcoming', fn ($query) => $query->where('starts_at', '>=', now()))
            ->when(($validated['status'] ?? null) === 'past', fn ($query) => $query->where('ends_at', '<', now()))
            ->when(($validated['sort'] ?? 'upcoming') === 'newest', fn ($query) => $query->latest())
            ->when(($validated['sort'] ?? 'upcoming') === 'upcoming', fn ($query) => $query->orderBy('starts_at'))
            ->paginate(9)
            ->withQueryString();

        $categories = Event::publicApproved()->distinct()->whereNotNull('category')->orderBy('category')->pluck('category');
        $departments = Event::publicApproved()->distinct()->whereNotNull('organizing_department')->orderBy('organizing_department')->pluck('organizing_department');

        return view('public.events.index', [
            'events' => $events,
            'categories' => $categories,
            'departments' => $departments,
        ]);
    }

    public function show(Event $event): View
    {
        abort_unless($event->miso_approved && $event->is_published, 404);

        return view('public.events.show', ['event' => $event]);
    }
}
