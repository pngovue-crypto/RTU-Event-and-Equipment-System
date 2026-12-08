<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\EquipmentRequest;
use App\Models\EquipmentReturn;
use App\Models\Event;
use App\Models\EventRequest;
use App\Notifications\EventRequestDecisionNotification;
use Illuminate\Database\Eloquent\Builder;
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
        ]);
        $search = trim($validated['search'] ?? '');
        $requesterRole = $validated['requester_role'] ?? '';
        $department = trim($validated['department'] ?? '');
        $eventIdSearch = str_starts_with(strtoupper($search), 'EVT-')
            ? substr($search, 4)
            : $search;

        $requests = EventRequest::with('user')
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

        return view('staff.events', [
            'requests' => $requests,
            'search' => $search,
            'requesterRole' => $requesterRole,
            'department' => $department,
            'requesterRoles' => ['Dean', 'Faculty Member'],
            'departments' => EventRequest::query()
                ->whereNotNull('department')
                ->where('department', '!=', '')
                ->distinct()
                ->orderBy('department')
                ->pluck('department'),
        ]);
    }

    public function approveEvent(Request $request, EventRequest $eventRequest): RedirectResponse
    {
        $eventRequest = DB::transaction(function () use ($eventRequest, $request): EventRequest {
            $eventRequest = EventRequest::whereKey($eventRequest->id)->lockForUpdate()->firstOrFail();
            abort_if($eventRequest->status !== 'pending', 422, 'This event request has already been processed.');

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

            return $eventRequest->load('user');
        });

        $emailSent = $this->sendDecisionEmail($eventRequest, 'approved');

        return back()->with('status', $emailSent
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

        abort_if($eventRequest->status !== 'pending', 422, 'This event request has already been processed.');
        $remarks = $validated['reason'] === 'Other'
            ? 'Other: '.trim($validated['other_reason'])
            : $validated['reason'];
        if (filled($validated['remarks'] ?? null)) {
            $remarks .= ' — '.$validated['remarks'];
        }

        $eventRequest = DB::transaction(function () use ($eventRequest, $request, $remarks): EventRequest {
            $eventRequest = EventRequest::whereKey($eventRequest->id)->lockForUpdate()->firstOrFail();
            abort_if($eventRequest->status !== 'pending', 422, 'This event request has already been processed.');
            $eventRequest->update([
                'status' => 'rejected',
                'remarks' => $remarks,
                'processed_by' => $request->user()->id,
                'processed_at' => now(),
            ]);
            $this->log($request, 'Event Rejected', 'Rejected EVT-'.str_pad((string) $eventRequest->id, 3, '0', STR_PAD_LEFT), $eventRequest);

            return $eventRequest->load('user');
        });

        $emailSent = $this->sendDecisionEmail($eventRequest, 'rejected');

        return back()->with('status', $emailSent
            ? 'Event request rejected and the requester was emailed the reason.'
            : 'Event request rejected, but the requester email could not be delivered. Check the mail settings and try again.');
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

    public function equipment(): View
    {
        return view('staff.equipment-requests', [
            'requests' => EquipmentRequest::with(['user', 'equipment'])->latest()->paginate(15),
        ]);
    }

    public function approveEquipment(Request $request, EquipmentRequest $equipmentRequest): RedirectResponse
    {
        DB::transaction(function () use ($equipmentRequest, $request) {
            $equipmentRequest = EquipmentRequest::whereKey($equipmentRequest->id)->lockForUpdate()->firstOrFail();
            $equipment = $equipmentRequest->equipment()->lockForUpdate()->firstOrFail();

            abort_if($equipmentRequest->status !== 'pending', 422, 'This borrowing request has already been processed.');
            abort_if($equipment->available_quantity < $equipmentRequest->quantity, 422, 'Not enough equipment is available.');

            $equipmentRequest->update(['status' => 'borrowed', 'processed_by' => $request->user()->id, 'processed_at' => now()]);
            $equipment->update([
                'available_quantity' => $equipment->available_quantity - $equipmentRequest->quantity,
                'borrowed_quantity' => $equipment->borrowed_quantity + $equipmentRequest->quantity,
                'availability_status' => $equipment->available_quantity - $equipmentRequest->quantity === 0 ? 'borrowed' : 'available',
            ]);
            $this->log($request, 'Equipment Borrowed', 'Processed borrowing request BR-'.str_pad((string) $equipmentRequest->id, 3, '0', STR_PAD_LEFT), $equipmentRequest);
        });

        return back()->with('status', 'Equipment borrowing approved.');
    }

    public function rejectEquipment(Request $request, EquipmentRequest $equipmentRequest): RedirectResponse
    {
        $equipmentRequest->update([
            'status' => 'rejected',
            'processed_by' => $request->user()->id,
            'processed_at' => now(),
        ]);
        $this->log($request, 'Equipment Request Rejected', 'Rejected borrowing request BR-'.str_pad((string) $equipmentRequest->id, 3, '0', STR_PAD_LEFT), $equipmentRequest);

        return back()->with('status', 'Equipment request rejected.');
    }

    public function returnEquipment(Request $request, EquipmentRequest $equipmentRequest): RedirectResponse
    {
        $validated = $request->validate([
            'condition' => ['nullable', 'string', 'max:100'],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($equipmentRequest, $request, $validated) {
            $equipmentRequest = EquipmentRequest::whereKey($equipmentRequest->id)->lockForUpdate()->firstOrFail();
            $equipment = $equipmentRequest->equipment()->lockForUpdate()->firstOrFail();
            abort_if($equipmentRequest->status !== 'borrowed', 422, 'This transaction is not currently borrowed.');

            EquipmentReturn::create([
                'equipment_request_id' => $equipmentRequest->id,
                'equipment_id' => $equipment->id,
                'processed_by' => $request->user()->id,
                'quantity' => $equipmentRequest->quantity,
                'condition' => $validated['condition'] ?? $equipment->condition,
                'remarks' => $validated['remarks'] ?? null,
                'returned_at' => now(),
            ]);

            $equipmentRequest->update(['status' => 'returned', 'processed_by' => $request->user()->id, 'processed_at' => now()]);
            $equipment->update([
                'available_quantity' => $equipment->available_quantity + $equipmentRequest->quantity,
                'borrowed_quantity' => max(0, $equipment->borrowed_quantity - $equipmentRequest->quantity),
                'availability_status' => 'available',
                'condition' => $validated['condition'] ?? $equipment->condition,
            ]);
            $this->log($request, 'Equipment Returned', 'Recorded return for BR-'.str_pad((string) $equipmentRequest->id, 3, '0', STR_PAD_LEFT), $equipmentRequest);
        });

        return back()->with('status', 'Equipment return recorded.');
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
}
