<?php

namespace App\Support;

use App\Models\Equipment;
use App\Models\EquipmentRequest;
use App\Models\EquipmentReturn;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class EquipmentReportAnalytics
{
    /**
     * @param  array{period: string, from?: string|null, to?: string|null}  $filters
     * @return array<string, mixed>
     */
    public function build(array $filters): array
    {
        $period = $filters['period'];
        $isCustomRange = isset($filters['from'], $filters['to']);
        [$from, $to] = $this->range($period, $filters['from'] ?? null, $filters['to'] ?? null);
        [$previousFrom, $previousTo] = $this->previousRange($period, $from, $to, $isCustomRange);
        $currentBorrowed = $this->borrowedRequests($from, $to)->count();
        $previousBorrowed = $this->borrowedRequests($previousFrom, $previousTo)->count();

        return [
            'period' => $period,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'comparison' => [
                'current_borrowed' => $currentBorrowed,
                'previous_borrowed' => $previousBorrowed,
                'change_percent' => $previousBorrowed === 0
                    ? ($currentBorrowed === 0 ? 0 : 100)
                    : round((($currentBorrowed - $previousBorrowed) / $previousBorrowed) * 100, 1),
                'current_label' => $this->label($from, $to),
                'previous_label' => $this->label($previousFrom, $previousTo),
            ],
            'metrics' => [
                'equipment_records' => Equipment::query()->whereNull('voided_at')->count(),
                'total_units' => (int) Equipment::query()->whereNull('voided_at')->sum('quantity'),
                'available_units' => (int) Equipment::query()
                    ->whereNull('voided_at')
                    ->where('availability_status', 'available')
                    ->sum('available_quantity'),
                'maintenance_units' => Equipment::query()
                    ->whereNull('voided_at')
                    ->sum(DB::raw("CASE WHEN availability_status = 'maintenance' AND quantity > borrowed_quantity THEN quantity - borrowed_quantity WHEN availability_status = 'maintenance' THEN 0 ELSE maintenance_quantity END")),
                'good_condition_units' => (int) Equipment::query()
                    ->whereNull('voided_at')
                    ->where('condition', 'Good')
                    ->sum('quantity'),
                'overdue_returns' => EquipmentRequest::query()
                    ->where('status', 'borrowed')
                    ->whereNotNull('expected_return_at')
                    ->where('expected_return_at', '<', now())
                    ->count(),
                'violations' => EquipmentRequest::query()
                    ->whereNotNull('violation_at')
                    ->whereBetween('violation_at', [$from->startOfDay(), $to->endOfDay()])
                    ->count(),
                'requests' => EquipmentRequest::query()
                    ->whereBetween('created_at', [$from->startOfDay(), $to->endOfDay()])
                    ->count(),
                'borrowed_units' => (int) $this->borrowedRequests($from, $to)->sum('quantity'),
                'borrowers' => $this->borrowedRequests($from, $to)->distinct('user_id')->count('user_id'),
                'departments' => $this->borrowedRequests($from, $to)
                    ->join('users', 'equipment_requests.user_id', '=', 'users.id')
                    ->whereNotNull('users.department')
                    ->where('users.department', '!=', '')
                    ->distinct()
                    ->count('users.department'),
            ],
            'trend' => $this->trend($from, $to),
            'top_equipment' => $this->topEquipment($from, $to),
            'top_categories' => $this->topCategories($from, $to),
            'top_departments' => $this->topDepartments($from, $to),
        ];
    }

    /**
     * @return array{CarbonImmutable, CarbonImmutable}
     */
    private function range(string $period, ?string $from, ?string $to): array
    {
        if ($from !== null && $to !== null) {
            return [
                CarbonImmutable::parse($from)->startOfDay(),
                CarbonImmutable::parse($to)->startOfDay(),
            ];
        }

        $today = CarbonImmutable::today();

        return match ($period) {
            'daily' => [$today, $today],
            'weekly' => [$today->subDays(6), $today],
            'yearly' => [$today->startOfYear(), $today],
            default => [$today->startOfMonth(), $today],
        };
    }

    /**
     * @return array{CarbonImmutable, CarbonImmutable}
     */
    private function previousRange(string $period, CarbonImmutable $from, CarbonImmutable $to, bool $isCustomRange): array
    {
        if ($isCustomRange) {
            $days = $from->diffInDays($to) + 1;
            $previousTo = $from->subDay();

            return [$previousTo->subDays($days - 1), $previousTo];
        }

        return match ($period) {
            'weekly' => [$from->subDays(7), $to->subDays(7)],
            'monthly' => [
                $from->subMonthNoOverflow(),
                $from->subMonthNoOverflow()->addDays($to->day - 1),
            ],
            'yearly' => [$from->subYearNoOverflow(), $to->subYearNoOverflow()],
            default => [$from->subDay(), $to->subDay()],
        };
    }

    private function borrowedRequests(CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return EquipmentRequest::query()
            ->whereNotNull('picked_up_at')
            ->whereBetween('picked_up_at', [$from->startOfDay(), $to->endOfDay()]);
    }

    /**
     * @return Collection<int, array{label: string, borrowed: int, returned: int}>
     */
    private function trend(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        $borrowedByDate = $this->borrowedRequests($from, $to)
            ->selectRaw('DATE(picked_up_at) as activity_date')
            ->selectRaw('SUM(quantity) as units')
            ->groupByRaw('DATE(picked_up_at)')
            ->pluck('units', 'activity_date');

        $returnedByDate = EquipmentReturn::query()
            ->whereBetween('returned_at', [$from->startOfDay(), $to->endOfDay()])
            ->selectRaw('DATE(returned_at) as activity_date, SUM(quantity) as units')
            ->groupByRaw('DATE(returned_at)')
            ->pluck('units', 'activity_date');

        if ($from->diffInDays($to) > 60) {
            $months = collect();
            for ($month = $from->startOfMonth(); $month->lessThanOrEqualTo($to); $month = $month->addMonth()) {
                $key = $month->format('Y-m');
                $months->put($key, [
                    'label' => $month->format('M Y'),
                    'borrowed' => 0,
                    'returned' => 0,
                ]);
            }

            foreach ($borrowedByDate as $date => $units) {
                $key = CarbonImmutable::parse($date)->format('Y-m');
                if ($months->has($key)) {
                    $months[$key]['borrowed'] += (int) $units;
                }
            }
            foreach ($returnedByDate as $date => $units) {
                $key = CarbonImmutable::parse($date)->format('Y-m');
                if ($months->has($key)) {
                    $months[$key]['returned'] += (int) $units;
                }
            }

            return $months->values();
        }

        $dates = collect();
        for ($date = $from; $date->lessThanOrEqualTo($to); $date = $date->addDay()) {
            $key = $date->toDateString();
            $dates->push([
                'label' => $date->format('D j'),
                'borrowed' => (int) ($borrowedByDate[$key] ?? 0),
                'returned' => (int) ($returnedByDate[$key] ?? 0),
            ]);
        }

        return $dates;
    }

    /**
     * @return Collection<int, array{id: int, name: string, total: int}>
     */
    private function topEquipment(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return $this->borrowedRequests($from, $to)
            ->join('equipment', 'equipment_requests.equipment_id', '=', 'equipment.id')
            ->select('equipment.id', 'equipment.name')
            ->selectRaw('SUM(equipment_requests.quantity) as total')
            ->groupBy('equipment.id', 'equipment.name')
            ->orderByDesc('total')
            ->limit(10)
            ->get()
            ->map(fn ($row): array => ['id' => (int) $row->id, 'name' => $row->name, 'total' => (int) $row->total]);
    }

    /**
     * @return Collection<int, array{name: string, total: int}>
     */
    private function topCategories(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return $this->borrowedRequests($from, $to)
            ->join('equipment', 'equipment_requests.equipment_id', '=', 'equipment.id')
            ->select('equipment.category as name')
            ->selectRaw('SUM(equipment_requests.quantity) as total')
            ->groupBy('equipment.category')
            ->orderByDesc('total')
            ->limit(10)
            ->get()
            ->map(fn ($row): array => ['name' => $row->name, 'total' => (int) $row->total]);
    }

    /**
     * @return Collection<int, array{name: string, total: int}>
     */
    private function topDepartments(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return $this->borrowedRequests($from, $to)
            ->join('users', 'equipment_requests.user_id', '=', 'users.id')
            ->whereNotNull('users.department')
            ->where('users.department', '!=', '')
            ->select('users.department as name')
            ->selectRaw('COUNT(DISTINCT equipment_requests.user_id) as total')
            ->groupBy('users.department')
            ->orderByDesc('total')
            ->limit(10)
            ->get()
            ->map(fn ($row): array => ['name' => $row->name, 'total' => (int) $row->total]);
    }

    private function label(CarbonImmutable $from, CarbonImmutable $to): string
    {
        return $from->isSameDay($to)
            ? $from->format('M j, Y')
            : $from->format('M j').' – '.$to->format('M j, Y');
    }
}
