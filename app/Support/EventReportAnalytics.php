<?php

namespace App\Support;

use App\Models\EventRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection as SupportCollection;

final class EventReportAnalytics
{
    /**
     * @param  array<string, string|null>  $filters
     * @return array{
     *     period: array{label: string, previous_label: string, current_count: int, previous_count: int, change_percent: float|null},
     *     decisions: array{approved: int, rejected: int},
     *     roles: list<array{label: string, count: int}>,
     *     event_types: list<array{label: string, count: int}>
     * }
     */
    public function summarize(array $filters, ?int $processorId = null): array
    {
        $bounds = $this->periodBounds($filters);
        $currentRequests = EventRequest::query()
            ->whereBetween('created_at', [$bounds['current_start'], $bounds['current_end']]);
        $currentCount = (clone $currentRequests)->count();
        $previousCount = EventRequest::query()
            ->whereBetween('created_at', [$bounds['previous_start'], $bounds['previous_end']])
            ->count();

        $decisionsQuery = EventRequest::query()
            ->whereIn('status', ['approved', 'rejected'])
            ->whereBetween('processed_at', [$bounds['current_start'], $bounds['current_end']]);

        if ($processorId !== null) {
            $decisionsQuery->where('processed_by', $processorId);
        }

        $decisionCounts = $decisionsQuery
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $roles = EventRequest::query()
            ->leftJoin('users', 'users.id', '=', 'event_requests.user_id')
            ->whereBetween('event_requests.created_at', [$bounds['current_start'], $bounds['current_end']])
            ->selectRaw('users.user_type, users.position, COUNT(event_requests.id) as total')
            ->groupBy('users.user_type', 'users.position')
            ->get()
            ->map(fn (object $row): array => [
                'label' => $row->user_type ?: $row->position ?: 'Department User',
                'count' => (int) $row->total,
            ])
            ->groupBy('label')
            ->map(fn (SupportCollection $items, string $label): array => [
                'label' => $label,
                'count' => (int) $items->sum('count'),
            ])
            ->sortBy('label')
            ->values()
            ->all();

        $eventTypes = (clone $currentRequests)
            ->selectRaw('category, COUNT(*) as total')
            ->groupBy('category')
            ->get()
            ->map(fn (object $row): array => [
                'label' => $row->category ?: 'Event',
                'count' => (int) $row->total,
            ])
            ->groupBy('label')
            ->map(fn (SupportCollection $items, string $label): array => [
                'label' => $label,
                'count' => (int) $items->sum('count'),
            ])
            ->sortBy('label')
            ->values()
            ->all();

        return [
            'period' => [
                'label' => $bounds['label'],
                'previous_label' => $bounds['previous_label'],
                'current_count' => $currentCount,
                'previous_count' => $previousCount,
                'change_percent' => $previousCount === 0
                    ? null
                    : round((($currentCount - $previousCount) / $previousCount) * 100, 1),
            ],
            'decisions' => [
                'approved' => (int) ($decisionCounts['approved'] ?? 0),
                'rejected' => (int) ($decisionCounts['rejected'] ?? 0),
            ],
            'roles' => $roles,
            'event_types' => $eventTypes,
        ];
    }

    /**
     * @param  array<string, string|null>  $filters
     * @return array{
     *     period: string,
     *     label: string,
     *     previous_label: string,
     *     current_start: Carbon,
     *     current_end: Carbon,
     *     previous_start: Carbon,
     *     previous_end: Carbon
     * }
     */
    public function periodBounds(array $filters): array
    {
        if (filled($filters['from_date'] ?? null)) {
            $currentStart = Carbon::parse($filters['from_date'])->startOfDay();
            $currentEnd = Carbon::parse($filters['to_date'])->endOfDay();
            $days = (int) $currentStart->diffInDays($currentEnd) + 1;
            $previousStart = $currentStart->copy()->subDays($days);

            return [
                'period' => 'custom',
                'label' => $currentStart->toDateString() === $currentEnd->toDateString()
                    ? $currentStart->format('M j, Y')
                    : $currentStart->format('M j').' – '.$currentEnd->format('M j, Y'),
                'previous_label' => 'Previous range',
                'current_start' => $currentStart,
                'current_end' => $currentEnd,
                'previous_start' => $previousStart,
                'previous_end' => $currentStart->copy()->subMicrosecond(),
            ];
        }

        $now = now();
        $period = $filters['period'] ?? 'daily';
        [$currentStart, $previousStart, $periodLabel, $previousLabel, $previousLimit] = match ($period) {
            'weekly' => [
                $now->copy()->startOfWeek(),
                $now->copy()->startOfWeek()->subWeek(),
                'This week',
                'Last week',
                $now->copy()->startOfWeek()->subWeek()->endOfWeek(),
            ],
            'monthly' => [
                $now->copy()->startOfMonth(),
                $now->copy()->startOfMonth()->subMonthNoOverflow(),
                'This month',
                'Last month',
                $now->copy()->startOfMonth()->subMonthNoOverflow()->endOfMonth(),
            ],
            'yearly' => [
                $now->copy()->startOfYear(),
                $now->copy()->startOfYear()->subYearNoOverflow(),
                'This year',
                'Last year',
                $now->copy()->startOfYear()->subYearNoOverflow()->endOfYear(),
            ],
            default => [
                $now->copy()->startOfDay(),
                $now->copy()->startOfDay()->subDay(),
                'Today',
                'Yesterday',
                $now->copy()->startOfDay()->subMicrosecond(),
            ],
        };

        return [
            'period' => $period,
            'label' => $periodLabel,
            'previous_label' => $previousLabel,
            'current_start' => $currentStart,
            'current_end' => $now,
            'previous_start' => $previousStart,
            'previous_end' => $previousLimit,
        ];
    }
}
