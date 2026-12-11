<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Equipment;
use App\Models\EquipmentCategory;
use App\Models\EquipmentConditionReport;
use App\Models\EquipmentRequest;
use App\Models\User;
use App\Notifications\EquipmentWorkflowNotification;
use App\Support\AccountActivityLogger;
use App\Support\EquipmentBookingService;
use App\Support\EquipmentInventoryUpdater;
use App\Support\SystemSettings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class EquipmentController extends Controller
{
    public function returnRequests(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasRole('staff'), 403);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'status' => ['nullable', Rule::in(['return_requested', 'overdue', 'returned', 'fee_due'])],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $search = trim($filters['search'] ?? '');
        $statusFilter = $filters['status'] ?? '';
        $returnRequests = EquipmentRequest::query()
            ->with(['user:id,name,department,position,account_id', 'equipment:id,name,category', 'latestReturn'])
            ->where(function (Builder $query): void {
                $query->where(function (Builder $query): void {
                    $query->where('status', 'borrowed')
                        ->whereNotNull('return_requested_at');
                })->orWhere('status', 'returned');
            })
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('id', ctype_digit($search) ? (int) $search : -1)
                        ->orWhere('return_report_reason', 'like', '%'.$search.'%')
                        ->orWhere('return_note', 'like', '%'.$search.'%')
                        ->orWhereHas('user', fn (Builder $userQuery) => $userQuery
                            ->where('name', 'like', '%'.$search.'%')
                            ->orWhere('department', 'like', '%'.$search.'%')
                            ->orWhere('account_id', 'like', '%'.$search.'%'))
                        ->orWhereHas('equipment', fn (Builder $equipmentQuery) => $equipmentQuery
                            ->where('name', 'like', '%'.$search.'%')
                            ->orWhere('category', 'like', '%'.$search.'%'));
                });
            })
            ->when(filled($filters['from'] ?? null) || filled($filters['to'] ?? null), function (Builder $query) use ($filters): void {
                $query->where(function (Builder $query) use ($filters): void {
                    $query->where(function (Builder $query) use ($filters): void {
                        $query->where('status', 'borrowed')
                            ->whereNotNull('return_requested_at')
                            ->when(filled($filters['from'] ?? null), fn (Builder $query) => $query->whereDate('return_requested_at', '>=', $filters['from']))
                            ->when(filled($filters['to'] ?? null), fn (Builder $query) => $query->whereDate('return_requested_at', '<=', $filters['to']));
                    })->orWhere(function (Builder $query) use ($filters): void {
                        $query->where('status', 'returned')
                            ->whereHas('latestReturn', fn (Builder $returnQuery) => $returnQuery
                                ->when(filled($filters['from'] ?? null), fn (Builder $returnQuery) => $returnQuery->whereDate('returned_at', '>=', $filters['from']))
                                ->when(filled($filters['to'] ?? null), fn (Builder $returnQuery) => $returnQuery->whereDate('returned_at', '<=', $filters['to'])));
                    });
                });
            })
            ->when($statusFilter === 'return_requested', fn (Builder $query) => $query
                ->where('status', 'borrowed')
                ->whereNotNull('return_requested_at'))
            ->when($statusFilter === 'overdue', fn (Builder $query) => $query
                ->where('status', 'borrowed')
                ->whereNotNull('return_requested_at')
                ->whereNotNull('expected_return_at')
                ->where('expected_return_at', '<', now()))
            ->when($statusFilter === 'fee_due', fn (Builder $query) => $query
                ->where('status', 'returned')
                ->whereNotNull('penalty_fee_amount')
                ->whereNull('penalty_fee_paid_at'))
            ->when($statusFilter === 'returned', fn (Builder $query) => $query->where('status', 'returned'))
            ->latest('return_requested_at')
            ->latest('processed_at')
            ->paginate(20);

        return response()->json([
            'data' => $returnRequests->getCollection()->map(fn (EquipmentRequest $equipmentRequest): array => [
                'id' => $equipmentRequest->id,
                'reference' => 'BR-'.str_pad((string) $equipmentRequest->id, 4, '0', STR_PAD_LEFT),
                'requester' => $equipmentRequest->user?->name ?: 'Unknown requester',
                'department' => $equipmentRequest->user?->department ?: '—',
                'account_id' => $equipmentRequest->user?->account_id ?: '—',
                'equipment' => $equipmentRequest->equipment?->name ?: 'Equipment',
                'category' => $equipmentRequest->equipment?->category ?: '—',
                'quantity' => $equipmentRequest->quantity,
                'request_type' => $equipmentRequest->request_type,
                'requested_at' => $equipmentRequest->return_requested_at?->format('M j, Y g:i A'),
                'returned_at' => $equipmentRequest->latestReturn?->returned_at?->format('M j, Y g:i A'),
                'expected_return_at' => $equipmentRequest->expected_return_at?->format('M j, Y g:i A') ?: '—',
                'return_note' => $equipmentRequest->return_note ?: 'No note provided.',
                'condition' => $equipmentRequest->latestReturn?->condition,
                'inspection_note' => $equipmentRequest->latestReturn?->remarks,
                'status' => $equipmentRequest->status === 'returned'
                    ? ($equipmentRequest->penalty_fee_amount !== null && $equipmentRequest->penalty_fee_paid_at === null ? 'fee_due' : 'returned')
                    : ($equipmentRequest->isOverdue() ? 'overdue' : 'return_requested'),
                'report_reason' => $equipmentRequest->return_report_reason,
                'fee_amount' => $equipmentRequest->penalty_fee_amount,
                'fee_paid' => $equipmentRequest->penalty_fee_paid_at !== null,
                'suspension_ends_at' => $equipmentRequest->suspension_ends_at?->format('M j, Y g:i A'),
                'accept_url' => route('staff.equipment-requests.return', $equipmentRequest),
                'report_url' => route('staff.equipment-returns.report', $equipmentRequest),
                'fee_paid_url' => route('staff.equipment-returns.fee-paid', $equipmentRequest),
            ]),
            'current_page' => $returnRequests->currentPage(),
            'last_page' => $returnRequests->lastPage(),
            'total' => $returnRequests->total(),
        ]);
    }

    public function schedule(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasRole('staff'), 403);

        $validated = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
        ]);
        $month = CarbonImmutable::parse(($validated['month'] ?? now()->format('Y-m')).'-01');

        $reservations = EquipmentRequest::query()
            ->with(['equipment:id,name,category', 'user:id,department'])
            ->whereIn('status', ['reserved', 'borrowed'])
            ->where(function (Builder $query) use ($month): void {
                $query->whereBetween('starts_at', [$month->startOfMonth(), $month->endOfMonth()])
                    ->orWhere(function (Builder $overdueQuery): void {
                        $overdueQuery->where('status', 'borrowed')
                            ->whereNotNull('picked_up_at')
                            ->whereNotNull('expected_return_at')
                            ->where('expected_return_at', '<', now());
                    });
            })
            ->orderBy('starts_at')
            ->get()
            ->map(fn (EquipmentRequest $equipmentRequest): array => [
                'date' => $equipmentRequest->isOverdue()
                    ? now()->toDateString()
                    : ($equipmentRequest->starts_at?->toDateString() ?? $equipmentRequest->needed_on?->toDateString()),
                'equipment' => $equipmentRequest->equipment?->name ?? 'Deleted equipment',
                'category' => $equipmentRequest->equipment?->category ?? '—',
                'department' => $equipmentRequest->user?->department ?: 'Department',
                'quantity' => $equipmentRequest->quantity,
                'request_type' => $equipmentRequest->request_type,
                'status' => $equipmentRequest->isOverdue() ? 'overdue' : $equipmentRequest->status,
                'handover_url' => route('staff.equipment-requests.handover', $equipmentRequest),
                'no_show_url' => route('staff.equipment-requests.no-show', $equipmentRequest),
                'can_confirm_handover' => in_array($equipmentRequest->status, ['reserved', 'borrowed'], true)
                    && $equipmentRequest->picked_up_at === null
                    && $equipmentRequest->starts_at !== null
                    && $equipmentRequest->starts_at->lessThanOrEqualTo(now())
                    && ($equipmentRequest->pickup_deadline_at ?? $equipmentRequest->starts_at->copy()->addHour())->isFuture(),
                'can_mark_no_show' => in_array($equipmentRequest->status, ['reserved', 'borrowed'], true)
                    && $equipmentRequest->picked_up_at === null
                    && $equipmentRequest->pickup_deadline_at !== null
                    && $equipmentRequest->pickup_deadline_at->lessThanOrEqualTo(now()),
                'return_requested' => $equipmentRequest->return_requested_at !== null,
                'schedule_adjustment_note' => $equipmentRequest->schedule_adjustment_note,
                'start_time' => $equipmentRequest->starts_at?->format('g:i A') ?? '—',
                'end_time' => $equipmentRequest->ends_at?->format('g:i A') ?? '—',
                'expected_return_at' => $equipmentRequest->expected_return_at?->format('M j, Y g:i A') ?? '—',
            ]);

        return response()->json($reservations);
    }

    public function index(Request $request, SystemSettings $systemSettings): View
    {
        $equipmentStatusOptions = $systemSettings->get('equipment.status_options', ['available', 'borrowed', 'reserved', 'maintenance', 'unavailable']);
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:100'],
            'condition' => ['nullable', Rule::in(['Good', 'Needs Maintenance', 'Damaged'])],
            'availability' => ['nullable', Rule::in($equipmentStatusOptions)],
        ]);
        $search = trim($validated['search'] ?? '');
        $isAdmin = $request->user()->hasRole('admin');

        $equipmentQuery = Equipment::query()
            ->whereNull('voided_at')
            ->when($search !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($search): void {
                $query->where('name', 'like', '%'.$search.'%')
                    ->orWhere('description', 'like', '%'.$search.'%')
                    ->orWhere('category', 'like', '%'.$search.'%');
            }))
            ->when(filled($validated['category'] ?? null), fn (Builder $query) => $query->where('category', $validated['category']))
            ->when(filled($validated['condition'] ?? null), fn (Builder $query) => $query->where('condition', $validated['condition']))
            ->when(filled($validated['availability'] ?? null), fn (Builder $query) => $query->where('availability_status', $validated['availability']));

        $equipmentStats = [
            'total_items' => Equipment::query()->whereNull('voided_at')->count(),
            'available_units' => Equipment::query()
                ->whereNull('voided_at')
                ->where('availability_status', 'available')
                ->sum('available_quantity'),
            'maintenance_items' => Equipment::query()
                ->whereNull('voided_at')
                ->sum(DB::raw("CASE WHEN availability_status = 'maintenance' AND quantity > borrowed_quantity THEN quantity - borrowed_quantity WHEN availability_status = 'maintenance' THEN 0 ELSE maintenance_quantity END")),
        ];

        return view('staff.equipment', [
            'equipment' => $equipmentQuery->latest()->paginate(15)->withQueryString(),
            'equipmentStats' => $equipmentStats,
            'categories' => EquipmentCategory::query()->withCount('equipment')->orderBy('name')->get(),
            'isAdmin' => $isAdmin,
            'equipmentStatusOptions' => $equipmentStatusOptions,
            'equipmentConditionReports' => $isAdmin
                ? EquipmentConditionReport::query()
                    ->with(['equipment:id,name,slug', 'user:id,name,account_id', 'reviewedBy:id,name'])
                    ->latest()
                    ->limit(100)
                    ->get()
                : collect(),
            'pendingEquipmentConditionReportCount' => $isAdmin
                ? EquipmentConditionReport::query()->where('status', 'pending')->count()
                : 0,
            'pendingEquipmentReturnCount' => EquipmentRequest::query()
                ->where('status', 'borrowed')
                ->whereNotNull('return_requested_at')
                ->count(),
            'voidedEquipment' => $isAdmin
                ? Equipment::query()->whereNotNull('voided_at')->latest('voided_at')->paginate(10, ['*'], 'voided_page')->withQueryString()
                : collect(),
        ]);
    }

    public function reportCondition(Request $request, Equipment $equipment): RedirectResponse
    {
        abort_if(! $equipment->is_public || $equipment->voided_at !== null, 404);

        $validated = $request->validate([
            'reason' => ['required', Rule::in(['Needs Maintenance', 'Damaged', 'Missing Parts', 'Other'])],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $report = EquipmentConditionReport::query()->create([
            'equipment_id' => $equipment->id,
            'user_id' => $request->user()->id,
            'reason' => $validated['reason'],
            'note' => filled($validated['note'] ?? null) ? trim($validated['note']) : null,
        ]);

        $admins = User::query()
            ->where('account_status', 'active')
            ->where(function (Builder $query): void {
                $query->whereIn('role', ['admin', 'super_admin'])
                    ->orWhereHas('assignedRole', fn (Builder $roleQuery) => $roleQuery->where('slug', 'admin'));
            })
            ->get();

        foreach ($admins as $admin) {
            $admin->notify(new EquipmentWorkflowNotification(
                'Equipment condition report',
                $equipment->name.' was reported by '.$request->user()->name.': '.$validated['reason'].'.',
                route('admin.equipment'),
                ['type' => 'equipment_condition_report', 'equipment_condition_report_id' => $report->id],
            ));
        }

        return back()->with('status', 'The equipment condition report was sent to the administrator for review.');
    }

    public function update(
        Request $request,
        Equipment $equipment,
        EquipmentInventoryUpdater $inventoryUpdater,
        EquipmentBookingService $bookingService,
        AccountActivityLogger $activityLogger,
    ): RedirectResponse {
        $updatedFields = $inventoryUpdater->update($request, $equipment, $bookingService);
        $activityLogger->record(
            $request,
            $request->user(),
            'Equipment Updated',
            'Updated equipment inventory fields: '.implode(', ', $updatedFields).'.',
            $equipment->fresh(),
        );

        return back()->with('status', 'Equipment updated.');
    }
}
