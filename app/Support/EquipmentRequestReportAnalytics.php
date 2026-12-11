<?php

namespace App\Support;

use App\Models\EquipmentRequest;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

class EquipmentRequestReportAnalytics
{
    /**
     * @param  array{period: string, from?: string|null, to?: string|null, search?: string|null, department?: string|null, role?: string|null, page?: int}  $filters
     * @return array<string, mixed>
     */
    public function build(array $filters): array
    {
        [$from, $to] = $this->range($filters);
        $query = $this->records($filters, $from, $to);
        $previousRange = $this->previousRange($filters, $from, $to);
        $previousCount = $this->records($filters, ...$previousRange)->count();
        $currentCount = (clone $query)->count();
        $statusCounts = (clone $query)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');
        $borrowedCount = (clone $query)
            ->whereNotNull('equipment_requests.picked_up_at')
            ->whereBetween('equipment_requests.picked_up_at', [$from, $to])
            ->count();
        $approvedCount = (clone $query)
            ->where('equipment_requests.status', '!=', 'rejected')
            ->whereNotNull('equipment_requests.processed_at')
            ->whereBetween('equipment_requests.processed_at', [$from, $to])
            ->count();
        $rejectedCount = (clone $query)
            ->where('equipment_requests.status', 'rejected')
            ->whereBetween('equipment_requests.processed_at', [$from, $to])
            ->count();
        $departmentBreakdown = (clone $query)
            ->join('users as requester', 'requester.id', '=', 'equipment_requests.user_id')
            ->selectRaw("COALESCE(NULLIF(requester.department, ''), 'Unassigned') as name, COUNT(*) as total")
            ->groupBy('requester.department')
            ->orderByDesc('total')
            ->limit(12)
            ->get()
            ->map(fn (object $row): array => ['name' => $row->name, 'total' => (int) $row->total])
            ->all();
        $roleBreakdown = (clone $query)
            ->join('users as requester', 'requester.id', '=', 'equipment_requests.user_id')
            ->selectRaw("COALESCE(NULLIF(requester.position, ''), NULLIF(requester.user_type, ''), 'Department User') as name, COUNT(*) as total")
            ->groupBy('requester.position', 'requester.user_type')
            ->orderByDesc('total')
            ->limit(8)
            ->get()
            ->map(fn (object $row): array => ['name' => $row->name, 'total' => (int) $row->total])
            ->all();
        $trend = (clone $query)
            ->selectRaw('DATE(created_at) as date, COUNT(*) as requests')
            ->groupByRaw('DATE(created_at)')
            ->orderBy('date')
            ->get()
            ->map(fn (object $row): array => [
                'label' => CarbonImmutable::parse($row->date)->format('M j'),
                'requests' => (int) $row->requests,
            ])
            ->all();
        $records = (clone $query)
            ->with(['user', 'equipment', 'latestReturn'])
            ->latest('created_at')
            ->paginate(20, ['equipment_requests.*'], 'page', max(1, (int) ($filters['page'] ?? 1)));

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'period' => $filters['period'],
            'metrics' => [
                'total_requests' => $currentCount,
                'pending' => (int) ($statusCounts['pending'] ?? 0),
                'approved' => $approvedCount,
                'reserved' => (int) ($statusCounts['reserved'] ?? 0),
                'borrowed' => $borrowedCount,
                'rejected' => $rejectedCount,
                'deans' => $this->roleCount($filters, $from, $to, ['Dean']),
                'faculty_members' => $this->roleCount($filters, $from, $to, ['Faculty Member', 'Faculty']),
            ],
            'comparison' => [
                'current_total' => $currentCount,
                'previous_total' => $previousCount,
                'change_percent' => $previousCount === 0
                    ? ($currentCount > 0 ? 100 : 0)
                    : round((($currentCount - $previousCount) / $previousCount) * 100, 1),
            ],
            'department_breakdown' => $departmentBreakdown,
            'role_breakdown' => $roleBreakdown,
            'status_breakdown' => $statusCounts
                ->map(fn ($total, $status): array => ['name' => ucfirst(str_replace('_', ' ', $status)), 'total' => (int) $total])
                ->values()
                ->all(),
            'trend' => $trend,
            'records' => [
                'data' => $records->getCollection()
                    ->map(fn (EquipmentRequest $equipmentRequest): array => $this->formatRecord($equipmentRequest))
                    ->all(),
                'current_page' => $records->currentPage(),
                'last_page' => $records->lastPage(),
                'total' => $records->total(),
            ],
        ];
    }

    /**
     * @param  array{period: string, from?: string|null, to?: string|null, search?: string|null, department?: string|null, role?: string|null, page?: int}  $filters
     */
    public function records(array $filters, ?CarbonImmutable $from = null, ?CarbonImmutable $to = null): Builder
    {
        if ($from === null || $to === null) {
            [$from, $to] = $this->range($filters);
        }

        $search = trim($filters['search'] ?? '');

        return EquipmentRequest::query()
            ->whereBetween('equipment_requests.created_at', [$from, $to])
            ->when(filled($filters['department'] ?? null), fn (Builder $query) => $query->whereHas(
                'user',
                fn (Builder $userQuery) => $userQuery->where('department', $filters['department']),
            ))
            ->when(filled($filters['role'] ?? null), function (Builder $query) use ($filters): void {
                $roleValues = $filters['role'] === 'Faculty Member' ? ['Faculty Member', 'Faculty'] : ['Dean'];
                $query->whereHas('user', fn (Builder $userQuery) => $userQuery
                    ->where(fn (Builder $roleQuery) => $roleQuery
                        ->whereIn('position', $roleValues)
                        ->orWhereIn('user_type', $roleValues)));
            })
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('equipment_requests.purpose', 'like', '%'.$search.'%')
                        ->orWhere('equipment_requests.id', ctype_digit($search) ? (int) $search : -1)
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
            });
    }

    public function formatRecord(EquipmentRequest $equipmentRequest): array
    {
        $user = $equipmentRequest->user;
        $equipment = $equipmentRequest->equipment;

        return [
            'request_id' => 'BR-'.str_pad((string) $equipmentRequest->id, 4, '0', STR_PAD_LEFT),
            'requester_id' => $user?->account_id ?: $user?->employee_id ?: '—',
            'requester' => $user?->name ?: 'Unknown requester',
            'role' => $user?->position ?: $user?->user_type ?: 'Department User',
            'department' => $user?->department ?: '—',
            'equipment' => $equipment?->name ?: 'Deleted equipment',
            'category' => $equipment?->category ?: '—',
            'request_type' => ucfirst($equipmentRequest->request_type),
            'quantity' => $equipmentRequest->quantity,
            'purpose' => $equipmentRequest->purpose,
            'status' => $equipmentRequest->isOverdue()
                ? 'Overdue'
                : ($equipmentRequest->return_requested_at ? 'Return Requested' : ucfirst(str_replace('_', ' ', $equipmentRequest->status))),
            'condition' => $equipmentRequest->latestReturn?->condition ?: ($equipment?->condition ?: '—'),
            'requested_at' => $equipmentRequest->created_at?->format('M j, Y g:i A') ?: '—',
            'pickup_at' => $equipmentRequest->starts_at?->format('M j, Y g:i A') ?: '—',
            'expected_return_at' => $equipmentRequest->expected_return_at?->format('M j, Y g:i A') ?: '—',
        ];
    }

    /**
     * @param  array{period: string, from?: string|null, to?: string|null, search?: string|null, department?: string|null, role?: string|null, page?: int}  $filters
     * @param  array<int, string>  $roles
     */
    private function roleCount(array $filters, CarbonImmutable $from, CarbonImmutable $to, array $roles): int
    {
        $query = $this->records($filters, $from, $to);

        return $query->whereHas('user', fn (Builder $userQuery) => $userQuery
            ->where(fn (Builder $roleQuery) => $roleQuery
                ->whereIn('position', $roles)
                ->orWhereIn('user_type', $roles)))->count();
    }

    /**
     * @param  array{period: string, from?: string|null, to?: string|null}  $filters
     * @return array{CarbonImmutable, CarbonImmutable}
     */
    private function range(array $filters): array
    {
        if (filled($filters['from'] ?? null) && filled($filters['to'] ?? null)) {
            return [
                CarbonImmutable::parse($filters['from'])->startOfDay(),
                CarbonImmutable::parse($filters['to'])->endOfDay(),
            ];
        }

        $today = CarbonImmutable::now();

        return match ($filters['period']) {
            'daily' => [$today->startOfDay(), $today->endOfDay()],
            'weekly' => [$today->startOfWeek(), $today->endOfWeek()],
            'yearly' => [$today->startOfYear(), $today->endOfYear()],
            default => [$today->startOfMonth(), $today->endOfMonth()],
        };
    }

    /**
     * @param  array{period: string, from?: string|null, to?: string|null}  $filters
     * @return array{CarbonImmutable, CarbonImmutable}
     */
    private function previousRange(array $filters, CarbonImmutable $from, CarbonImmutable $to): array
    {
        if (filled($filters['from'] ?? null) && filled($filters['to'] ?? null)) {
            $days = max(1, $from->startOfDay()->diffInDays($to->startOfDay()) + 1);
            $previousTo = $from->subSecond();

            return [$previousTo->subDays($days - 1)->startOfDay(), $previousTo];
        }

        return match ($filters['period']) {
            'daily' => [$from->subDay(), $to->subDay()],
            'weekly' => [$from->subWeek()->startOfWeek(), $from->subSecond()],
            'yearly' => [$from->subYear()->startOfYear(), $from->subSecond()],
            default => [$from->subMonth()->startOfMonth(), $from->subSecond()],
        };
    }
}
