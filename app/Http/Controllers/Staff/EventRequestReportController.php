<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\EventRequest;
use App\Support\EventReportAnalytics;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EventRequestReportController extends Controller
{
    public function __construct(private EventReportAnalytics $analytics) {}

    public function data(Request $request): JsonResponse
    {
        $filters = $this->reportFilters($request);
        $query = $this->reportQuery($request, $filters);
        $counts = (clone $query)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');
        $records = $query->orderByDesc('processed_at')->limit(500)->get();
        $analytics = $this->analytics->summarize($filters, $request->user()->id);

        return response()->json([
            'counts' => [
                'approved' => (int) ($counts['approved'] ?? 0),
                'rejected' => (int) ($counts['rejected'] ?? 0),
            ],
            'analytics' => $analytics,
            'records' => $records->map(fn (EventRequest $eventRequest): array => [
                'requester_id' => $eventRequest->user?->employee_id ?: $eventRequest->user?->account_id ?: '—',
                'requester_name' => $eventRequest->user?->name ?? 'Unknown',
                'requester_role' => $eventRequest->user?->user_type ?: $eventRequest->user?->position ?: 'Department User',
                'processor_name' => $eventRequest->processor?->name ?? 'Unknown',
                'processor_id' => $eventRequest->processor?->employee_id
                    ?: $eventRequest->processor?->account_id
                    ?: '—',
                'event_type' => $eventRequest->category ?: 'Event',
                'event_name' => $eventRequest->title,
                'status' => ucfirst($eventRequest->status),
                'event_date' => $eventRequest->starts_at->format('M j, Y'),
                'time_in' => $eventRequest->starts_at->format('g:i A'),
                'time_out' => $eventRequest->ends_at->format('g:i A'),
            ]),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $filters = $this->reportFilters($request);
        $query = $this->reportQuery($request, $filters);
        $analytics = $this->analytics->summarize($filters, $request->user()->id);

        return response()->streamDownload(function () use ($query, $analytics): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Requester ID', 'Requester Name', 'Requester Role', 'MISO Staff Name', 'MISO Staff ID', 'Event Type', 'Event', 'Status', 'Event Date', 'Time In', 'Time Out']);

            $query->chunkById(500, function (Collection $eventRequests) use ($output): void {
                foreach ($eventRequests as $eventRequest) {
                    fputcsv($output, [
                        $this->safeCsvValue($eventRequest->user?->employee_id ?: $eventRequest->user?->account_id ?: '—'),
                        $this->safeCsvValue($eventRequest->user?->name ?? 'Unknown'),
                        $this->safeCsvValue($eventRequest->user?->user_type ?: $eventRequest->user?->position ?: 'Department User'),
                        $this->safeCsvValue($eventRequest->processor?->name ?? 'Unknown'),
                        $this->safeCsvValue($eventRequest->processor?->employee_id ?: $eventRequest->processor?->account_id ?: '—'),
                        $this->safeCsvValue($eventRequest->category ?: 'Event'),
                        $this->safeCsvValue($eventRequest->title),
                        ucfirst($eventRequest->status),
                        $eventRequest->starts_at->format('Y-m-d'),
                        $eventRequest->starts_at->format('H:i'),
                        $eventRequest->ends_at->format('H:i'),
                    ]);
                }
            });

            $this->writeAnalyticsCsv($output, $analytics);
            fclose($output);
        }, 'miso-event-performance.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array<string, string|null>
     */
    private function reportFilters(Request $request): array
    {
        return $request->validate([
            'period' => ['nullable', 'in:daily,weekly,monthly,yearly'],
            'from_date' => ['nullable', 'date_format:Y-m-d', 'required_with:to_date'],
            'to_date' => ['nullable', 'date_format:Y-m-d', 'required_with:from_date', 'after_or_equal:from_date'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
    }

    /**
     * @param  array<string, string|null>  $filters
     */
    private function reportQuery(Request $request, array $filters): Builder
    {
        $bounds = $this->analytics->periodBounds($filters);
        $query = EventRequest::query()
            ->with(['user', 'processor'])
            ->whereIn('status', ['approved', 'rejected'])
            ->where('processed_by', $request->user()->id)
            ->whereBetween('processed_at', [$bounds['current_start'], $bounds['current_end']]);

        if (filled($filters['q'] ?? null)) {
            $term = '%'.$filters['q'].'%';
            $query->where(function (Builder $query) use ($term): void {
                $query->where('title', 'like', $term)
                    ->orWhere('category', 'like', $term)
                    ->orWhere('department', 'like', $term)
                    ->orWhere('venue', 'like', $term)
                    ->orWhereHas('user', function (Builder $userQuery) use ($term): void {
                        $userQuery->where('name', 'like', $term)
                            ->orWhere('employee_id', 'like', $term)
                            ->orWhere('account_id', 'like', $term)
                            ->orWhere('user_type', 'like', $term)
                            ->orWhere('position', 'like', $term);
                    });
            });
        }

        return $query;
    }

    /**
     * @param  resource  $output
     * @param  array{
     *     period: array{label: string, previous_label: string, current_count: int, previous_count: int, change_percent: float|null},
     *     decisions: array{approved: int, rejected: int},
     *     roles: list<array{label: string, count: int}>,
     *     event_types: list<array{label: string, count: int}>
     * }  $analytics
     */
    private function writeAnalyticsCsv($output, array $analytics): void
    {
        fputcsv($output, []);
        fputcsv($output, ['Report Analytics']);
        fputcsv($output, ['Period', $analytics['period']['label'], 'Compared with', $analytics['period']['previous_label']]);
        fputcsv($output, ['Requests received', $analytics['period']['current_count']]);
        fputcsv($output, ['Requests received in previous period', $analytics['period']['previous_count']]);
        fputcsv($output, ['Change percent', $analytics['period']['change_percent'] ?? 'N/A']);
        fputcsv($output, ['Decision outcomes']);
        fputcsv($output, ['Approved', $analytics['decisions']['approved']]);
        fputcsv($output, ['Rejected', $analytics['decisions']['rejected']]);
        fputcsv($output, ['Requests by role']);

        foreach ($analytics['roles'] as $role) {
            fputcsv($output, [$this->safeCsvValue($role['label']), $role['count']]);
        }

        fputcsv($output, ['Requests by event type']);

        foreach ($analytics['event_types'] as $eventType) {
            fputcsv($output, [$this->safeCsvValue($eventType['label']), $eventType['count']]);
        }
    }

    private function safeCsvValue(string $value): string
    {
        return preg_match('/^[\t\r ]*[=+\-@]/', $value) === 1 ? "'".$value : $value;
    }
}
