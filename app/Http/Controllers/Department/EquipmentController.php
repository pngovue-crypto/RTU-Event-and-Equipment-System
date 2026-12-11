<?php

namespace App\Http\Controllers\Department;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Equipment;
use App\Models\EquipmentCategory;
use App\Models\EquipmentIssueReport;
use App\Models\EquipmentRequest;
use App\Models\EquipmentReturn;
use App\Models\User;
use App\Notifications\EquipmentWorkflowNotification;
use App\Support\EquipmentBookingService;
use App\Support\SystemSettings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class EquipmentController extends Controller
{
    public function index(Request $request, EquipmentBookingService $bookingService): View
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:100'],
            'condition' => ['nullable', Rule::in(['Good', 'Needs Maintenance', 'Damaged'])],
            'availability' => ['nullable', Rule::in(['available', 'borrowed', 'reserved', 'maintenance', 'unavailable'])],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'favorites' => ['nullable', Rule::in(['1'])],
        ]);
        $selectedDate = CarbonImmutable::parse($validated['date'] ?? today()->toDateString());
        $search = trim($validated['search'] ?? '');

        $equipment = Equipment::query()
            ->withSum([
                'returns as inspection_quantity' => fn (Builder $query) => $query
                    ->where('condition', 'Good')
                    ->where('returned_at', '>', now()->subMinutes(30)),
            ], 'quantity')
            ->withMin([
                'returns as next_inspection_returned_at' => fn (Builder $query) => $query
                    ->where('condition', 'Good')
                    ->where('returned_at', '>', now()->subMinutes(30)),
            ], 'returned_at')
            ->where('is_public', true)
            ->whereNull('voided_at')
            ->when($search !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($search): void {
                $query->where('name', 'like', '%'.$search.'%')
                    ->orWhere('category', 'like', '%'.$search.'%')
                    ->orWhere('description', 'like', '%'.$search.'%');
            }))
            ->when(filled($validated['category'] ?? null), fn (Builder $query) => $query->where('category', $validated['category']))
            ->when(filled($validated['condition'] ?? null), fn (Builder $query) => $query->where('condition', $validated['condition']))
            ->when(filled($validated['availability'] ?? null), fn (Builder $query) => $query->where('availability_status', $validated['availability']))
            ->when(($validated['favorites'] ?? null) === '1', fn (Builder $query) => $query->whereHas(
                'favoritedByUsers',
                fn (Builder $favoriteQuery) => $favoriteQuery->where('users.id', $request->user()->id),
            ))
            ->orderBy('name')
            ->paginate(12)
            ->withQueryString();

        $reservations = EquipmentRequest::query()
            ->with(['equipment:id,name,category', 'user:id,department', 'latestExtension'])
            ->whereIn('status', ['pending', 'reserved', 'borrowed'])
            ->where('user_id', '!=', $request->user()->id)
            ->whereNotNull('starts_at')
            ->whereDate('starts_at', $selectedDate->toDateString())
            ->orderBy('starts_at')
            ->get();
        $inspectionBlocks = EquipmentReturn::query()
            ->with(['equipment:id,name,category', 'equipmentRequest.user:id,department'])
            ->where('condition', 'Good')
            ->where('returned_at', '>', $selectedDate->startOfDay()->subMinutes(30))
            ->where('returned_at', '<', $selectedDate->addDay()->startOfDay())
            ->orderBy('returned_at')
            ->get();

        $myRequests = EquipmentRequest::query()
            ->with(['equipment', 'latestExtension', 'issueReports', 'latestReturn'])
            ->where('user_id', $request->user()->id)
            ->latest()
            ->limit(100)
            ->get();
        $pickupRequests = $myRequests->filter(fn (EquipmentRequest $equipmentRequest): bool => in_array($equipmentRequest->status, ['reserved', 'borrowed'], true)
            && $equipmentRequest->picked_up_at === null
            && ($equipmentRequest->pickup_deadline_at?->isFuture()
                || ($equipmentRequest->status === 'reserved'
                    && $equipmentRequest->pickup_deadline_at === null
                    && $equipmentRequest->starts_at?->isFuture())))->values();
        $currentItems = $myRequests->filter(fn (EquipmentRequest $equipmentRequest): bool => $equipmentRequest->status === 'borrowed'
            && $equipmentRequest->picked_up_at !== null)->values();
        $historyRequests = $myRequests->reject(fn (EquipmentRequest $equipmentRequest): bool => $pickupRequests->contains('id', $equipmentRequest->id)
            || $currentItems->contains('id', $equipmentRequest->id))->values();
        $equipmentSuspendedUntil = $bookingService->departmentSuspensionEnd(
            $request->user(),
            CarbonImmutable::now(),
        );
        $departmentHasOverdueEquipment = $bookingService->departmentHasOverdueBorrowing($request->user());
        $missedPickupNotifications = $request->user()->unreadNotifications()
            ->where('data->type', 'equipment_request_decision')
            ->where('data->status', 'missed')
            ->latest()
            ->limit(5)
            ->get();
        $departmentActiveUnits = EquipmentRequest::query()
            ->whereIn('user_id', User::query()
                ->where('department', $request->user()->department)
                ->pluck('id'))
            ->whereIn('status', ['pending', 'reserved', 'borrowed'])
            ->sum('quantity');

        return view('department.equipment', [
            'equipment' => $equipment,
            'categories' => EquipmentCategory::query()->orderBy('name')->pluck('name'),
            'reservations' => $reservations,
            'inspectionBlocks' => $inspectionBlocks,
            'myRequests' => $myRequests,
            'pickupRequests' => $pickupRequests,
            'currentItems' => $currentItems,
            'historyRequests' => $historyRequests,
            'favoriteEquipmentIds' => $request->user()->favoriteEquipment()->pluck('equipment.id')->all(),
            'selectedDate' => $selectedDate,
            'equipmentSuspendedUntil' => $equipmentSuspendedUntil,
            'departmentHasOverdueEquipment' => $departmentHasOverdueEquipment,
            'missedPickupNotifications' => $missedPickupNotifications,
            'departmentActiveUnits' => (int) $departmentActiveUnits,
            'equipmentReturnPolicy' => app(SystemSettings::class)->get('equipment.return_policy'),
            'equipmentAvailabilityRules' => app(SystemSettings::class)->get('equipment.availability_rules'),
            'maximumBorrowingDurationDays' => (int) app(SystemSettings::class)->get('equipment.maximum_borrowing_duration_days', 3),
            'maximumEquipmentRequestQuantity' => (int) app(SystemSettings::class)->get('equipment.maximum_quantity_per_reservation', 20),
        ]);
    }

    public function toggleFavorite(Request $request, Equipment $equipment): RedirectResponse
    {
        abort_unless($equipment->is_public && $equipment->voided_at === null, 404);

        $changes = $request->user()->favoriteEquipment()->toggle($equipment->id);
        $wasAdded = $changes['attached'] !== [];

        return back()->with('status', $wasAdded
            ? $equipment->name.' was added to your favorites.'
            : $equipment->name.' was removed from your favorites.');
    }

    public function store(
        Request $request,
        Equipment $equipment,
        EquipmentBookingService $bookingService,
        SystemSettings $systemSettings,
    ): RedirectResponse {
        $isBorrow = $request->input('request_type') === 'borrow';
        $maximumBorrowDuration = (int) $systemSettings->get('equipment.maximum_borrowing_duration_days', 3);
        $maximumQuantity = (int) $systemSettings->get('equipment.maximum_quantity_per_reservation', 20);
        $maximumDepartmentUnits = (int) $systemSettings->get('equipment.maximum_active_units_per_department', 5);
        $validator = Validator::make($request->all(), [
            'request_type' => ['required', Rule::in(['borrow', 'reserve'])],
            'quantity' => ['required', 'integer', 'min:1', 'max:'.$maximumQuantity],
            'needed_on' => $isBorrow
                ? ['nullable', 'date_format:Y-m-d']
                : ['required', 'date_format:Y-m-d', 'after:today'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => $isBorrow ? ['nullable', 'date_format:H:i'] : ['required', 'date_format:H:i'],
            'expected_return_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'expected_return_time' => ['required', 'date_format:H:i'],
            'purpose' => ['required', 'string', 'min:10', 'max:1000'],
        ]);
        $validator->after(function ($validator) use ($request, $isBorrow, $maximumBorrowDuration): void {
            if ($validator->errors()->isNotEmpty()
                || (! $isBorrow && ! $request->filled('needed_on'))
                || ! $request->filled('start_time')
                || ! $request->filled('expected_return_on')
                || ! $request->filled('expected_return_time')
                || (! $isBorrow && ! $request->filled('end_time'))) {
                return;
            }

            $neededOn = $isBorrow ? today()->toDateString() : $request->input('needed_on');
            $requestedStart = CarbonImmutable::parse($neededOn.' '.$request->input('start_time'));
            $expectedReturnAt = CarbonImmutable::parse($request->input('expected_return_on').' '.$request->input('expected_return_time'));

            if ($isBorrow) {
                $startsAt = $requestedStart->greaterThan(now()) ? $requestedStart : CarbonImmutable::now();

                if ($expectedReturnAt->lessThanOrEqualTo($startsAt)) {
                    $validator->errors()->add('expected_return_time', 'The expected return must be after the borrowing time.');
                }
                if ($expectedReturnAt->greaterThan($startsAt->addDays($maximumBorrowDuration))) {
                    $validator->errors()->add('expected_return_on', "Equipment must be returned within {$maximumBorrowDuration} days of pickup.");
                }

                return;
            }

            $endsAt = CarbonImmutable::parse($neededOn.' '.$request->input('end_time'));
            $startsAt = $requestedStart;

            if ($startsAt->lessThanOrEqualTo(now())) {
                $validator->errors()->add('start_time', 'Choose a future date and time for the reservation.');
            }
            if ($endsAt->lessThanOrEqualTo($startsAt)) {
                $validator->errors()->add('end_time', 'The end time must be after the start time on the selected date.');
            }
            if ($expectedReturnAt->lessThanOrEqualTo($endsAt)) {
                $validator->errors()->add('expected_return_time', 'The expected return must be after the time needed.');
            }
            if ($expectedReturnAt->greaterThan($startsAt->addDays($maximumBorrowDuration))) {
                $validator->errors()->add('expected_return_on', "Equipment must be returned within {$maximumBorrowDuration} days of pickup.");
            }
        });
        $validated = $validator->validate();

        abort_unless($equipment->is_public && $equipment->voided_at === null, 404);
        $inspectionQuantity = ! $isBorrow
            ? (int) EquipmentReturn::query()
                ->where('equipment_id', $equipment->id)
                ->where('condition', 'Good')
                ->where('returned_at', '>', now()->subMinutes(30))
                ->sum('quantity')
            : 0;
        $canReserveAfterInspection = ! $isBorrow
            && $inspectionQuantity > 0
            && $equipment->available_quantity <= $inspectionQuantity
            && $equipment->quantity > $equipment->maintenance_quantity;
        abort_if(
            (in_array($equipment->availability_status, ['maintenance', 'unavailable'], true) && ! $canReserveAfterInspection)
                || $equipment->condition === 'Damaged'
                || ($equipment->condition === 'Needs Maintenance' && $equipment->maintenance_quantity === 0),
            422,
            'This equipment is not currently available for requests.',
        );
        if ($validated['quantity'] > $equipment->quantity) {
            throw ValidationException::withMessages([
                'quantity' => 'The requested quantity exceeds the equipment inventory.',
            ]);
        }

        $neededOn = $isBorrow ? today()->toDateString() : $validated['needed_on'];
        $requestedStart = CarbonImmutable::parse($neededOn.' '.$validated['start_time']);
        $expectedReturnAt = CarbonImmutable::parse($validated['expected_return_on'].' '.$validated['expected_return_time']);
        $startsAt = $isBorrow && $requestedStart->lessThanOrEqualTo(now())
            ? CarbonImmutable::now()
            : $requestedStart;
        $endsAt = $isBorrow
            ? $expectedReturnAt
            : CarbonImmutable::parse($neededOn.' '.$validated['end_time']);

        $equipmentRequest = DB::transaction(function () use ($request, $equipment, $validated, $startsAt, $endsAt, $expectedReturnAt, $bookingService, $maximumDepartmentUnits): EquipmentRequest {
            $lockedEquipment = Equipment::query()->whereKey($equipment->id)->lockForUpdate()->firstOrFail();
            if ($bookingService->departmentHasOverdueBorrowing($request->user())) {
                throw ValidationException::withMessages([
                    'request_type' => 'Your department has overdue equipment. Return it and wait for MISO to accept the return before borrowing or reserving again.',
                ]);
            }
            $maxBookableQuantity = $bookingService->maximumBookableQuantity($lockedEquipment, $startsAt, $expectedReturnAt);
            if ($validated['quantity'] > $maxBookableQuantity) {
                throw ValidationException::withMessages([
                    'quantity' => $maxBookableQuantity > 0
                        ? "Only {$maxBookableQuantity} unit(s) are available for the selected time."
                        : 'No units are available for the selected time because of existing bookings or the one-hour inspection period.',
                ]);
            }
            $suspensionEnd = $bookingService->departmentSuspensionEnd($request->user(), $startsAt);
            if ($suspensionEnd !== null) {
                throw ValidationException::withMessages([
                    'request_type' => 'Your department cannot borrow equipment until '.$suspensionEnd->format('M j, Y g:i A').'.',
                ]);
            }
            if (! $bookingService->hasDepartmentCapacity($request->user(), $validated['quantity'], maximumUnits: $maximumDepartmentUnits)) {
                throw ValidationException::withMessages([
                    'quantity' => "Your department may have no more than {$maximumDepartmentUnits} equipment units checked out or awaiting approval at a time. Return an item before requesting more.",
                ]);
            }

            return $request->user()->equipmentRequests()->create([
                'equipment_id' => $lockedEquipment->id,
                'quantity' => $validated['quantity'],
                'needed_on' => $startsAt->toDateString(),
                'purpose' => trim($validated['purpose']),
                'request_type' => $validated['request_type'],
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'expected_return_at' => $expectedReturnAt,
                'pickup_deadline_at' => $startsAt->addHour(),
                'status' => 'pending',
            ]);
        });

        $this->logDepartmentAction(
            $request,
            $equipmentRequest,
            'Equipment Request Submitted',
            'Submitted BR-'.str_pad((string) $equipmentRequest->id, 4, '0', STR_PAD_LEFT).' for '.$equipment->name.'.',
        );
        $this->notifyEquipmentStaff(
            'New equipment request',
            $request->user()->department.' requested '.$validated['quantity'].' '.$equipment->name.' for '.$startsAt->format('M j, Y g:i A').'.',
            $equipmentRequest->id,
            'equipment_request',
        );

        return back()
            ->with('status', 'Your equipment request was sent to MISO staff for approval.')
            ->with('equipment_success_modal', $validated['request_type'] === 'borrow');
    }

    public function requestReturn(Request $request, EquipmentRequest $equipmentRequest): RedirectResponse
    {
        abort_unless($equipmentRequest->user_id === $request->user()->id, 404);
        $validated = $request->validate([
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $equipmentRequest = DB::transaction(function () use ($equipmentRequest, $validated): EquipmentRequest {
            $lockedRequest = EquipmentRequest::query()->whereKey($equipmentRequest->id)->lockForUpdate()->firstOrFail();
            abort_if(
                $lockedRequest->status !== 'borrowed'
                    || $lockedRequest->picked_up_at === null
                    || $lockedRequest->return_requested_at !== null,
                422,
                'Only equipment currently in your possession can be returned.',
            );
            $lockedRequest->update([
                'return_requested_at' => now(),
                'return_note' => filled($validated['note'] ?? null) ? trim($validated['note']) : null,
            ]);

            return $lockedRequest->fresh()->load(['equipment', 'user']);
        });

        $this->logDepartmentAction(
            $request,
            $equipmentRequest,
            'Equipment Return Requested',
            'Requested MISO to accept the return of '.$equipmentRequest->equipment->name.'.',
        );
        $this->notifyEquipmentStaff(
            'Equipment return requested',
            $request->user()->department.' requested to return '.$equipmentRequest->quantity.' '.$equipmentRequest->equipment->name.'.',
            $equipmentRequest->id,
            'equipment_return_request',
        );

        return back()->with('status', 'Return request sent successfully. MISO staff will review it.');
    }

    public function reportIssue(Request $request, EquipmentRequest $equipmentRequest): RedirectResponse
    {
        abort_unless($equipmentRequest->user_id === $request->user()->id, 404);
        abort_unless(in_array($equipmentRequest->status, ['reserved', 'borrowed'], true), 422, 'Only approved equipment can be reported.');

        $validated = $request->validate([
            'description' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        EquipmentIssueReport::query()->create([
            'equipment_request_id' => $equipmentRequest->id,
            'equipment_id' => $equipmentRequest->equipment_id,
            'user_id' => $request->user()->id,
            'description' => trim($validated['description']),
        ]);

        $this->notifyEquipmentStaff(
            'Equipment condition reported',
            $request->user()->department.' reported a condition issue for '.$equipmentRequest->equipment->name.'.',
            $equipmentRequest->id,
        );

        return back()->with('status', 'Your equipment condition report was sent to MISO staff.');
    }

    private function notifyEquipmentStaff(
        string $title,
        string $message,
        int $requestId,
        string $type = 'equipment_condition_report',
    ): void {
        $staffUsers = User::query()
            ->where('account_status', 'active')
            ->where(function (Builder $query): void {
                $query->where('role', 'staff')
                    ->orWhereHas('assignedRole', fn (Builder $roleQuery) => $roleQuery->where('slug', 'staff'));
            })
            ->get();

        foreach ($staffUsers as $staffUser) {
            $staffUser->notify(new EquipmentWorkflowNotification(
                $title,
                $message,
                route('staff.equipment-requests'),
                ['type' => $type, 'equipment_request_id' => $requestId],
            ));
        }
    }

    private function logDepartmentAction(Request $request, EquipmentRequest $equipmentRequest, string $action, string $description): void
    {
        ActivityLog::query()->create([
            'user_id' => $request->user()->id,
            'user_name' => $request->user()->name,
            'role' => 'department_user',
            'action' => $action,
            'description' => $description,
            'related_type' => EquipmentRequest::class,
            'related_id' => $equipmentRequest->id,
            'department' => $request->user()->department,
            'ip_address' => $request->ip(),
        ]);
    }
}
