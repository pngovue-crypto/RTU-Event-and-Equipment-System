<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EventRequest;
use App\Support\EventReportAnalytics;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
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
        $requests = $query
            ->with(['user', 'processor'])
            ->orderByDesc('processed_at')
            ->limit(500)
            ->get();
        $analytics = $this->analytics->summarize($filters);

        return response()->json([
            'counts' => [
                'approved' => (int) ($counts['approved'] ?? 0),
                'rejected' => (int) ($counts['rejected'] ?? 0),
            ],
            'analytics' => $analytics,
            'records' => $requests->map(fn (EventRequest $eventRequest): array => [
                'reference' => 'EVT-'.str_pad((string) $eventRequest->id, 3, '0', STR_PAD_LEFT),
                'event' => $eventRequest->title,
                'event_type' => $eventRequest->category ?: 'Event',
                'requester' => $eventRequest->user?->name ?? 'Unknown',
                'approver' => $eventRequest->processor?->name ?? 'Unknown',
                'department' => $eventRequest->department,
                'status' => ucfirst($eventRequest->status),
                'remarks' => $eventRequest->remarks ?: '—',
                'venue' => $eventRequest->venue,
                'starts_at' => $eventRequest->starts_at->format('M j, Y g:i A'),
                'ends_at' => $eventRequest->ends_at->format('g:i A'),
                'processed_at' => $eventRequest->processed_at?->format('M j, Y g:i A') ?? '—',
            ]),
        ]);
    }

    public function index(Request $request): View
    {
        $filters = $this->reportFilters($request);
        $requests = $this->reportQuery($request, $filters)
            ->with(['user', 'processor'])
            ->orderByDesc('processed_at')
            ->paginate(25)
            ->withQueryString();

        return view('admin.event-request-reports', [
            'requests' => $requests,
            'filters' => $request->only(['q', 'status', 'from_date', 'to_date']),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $filters = $this->reportFilters($request);
        $query = $this->reportQuery($request, $filters)
            ->with(['user', 'processor']);
        $analytics = isset($filters['period']) || filled($filters['from_date'] ?? null)
            ? $this->analytics->summarize($filters)
            : null;

        return response()->streamDownload(function () use ($query, $analytics): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Reference', 'Event', 'Type', 'Department', 'Requester', 'Approver', 'Status', 'Venue', 'Starts At', 'Ends At', 'Requested At', 'Processed At', 'Reason']);

            $query->chunkById(500, function (Collection $eventRequests) use ($output): void {
                foreach ($eventRequests as $eventRequest) {
                    fputcsv($output, [
                        'EVT-'.str_pad((string) $eventRequest->id, 3, '0', STR_PAD_LEFT),
                        $this->safeCsvValue($eventRequest->title),
                        $this->safeCsvValue($eventRequest->category),
                        $this->safeCsvValue($eventRequest->department),
                        $this->safeCsvValue($eventRequest->user?->name ?? 'Unknown'),
                        $this->safeCsvValue($eventRequest->processor?->name ?? 'Unknown'),
                        ucfirst($eventRequest->status),
                        $this->safeCsvValue($eventRequest->venue),
                        $eventRequest->starts_at->format('Y-m-d H:i:s'),
                        $eventRequest->ends_at->format('Y-m-d H:i:s'),
                        $eventRequest->created_at->format('Y-m-d H:i:s'),
                        $eventRequest->processed_at?->format('Y-m-d H:i:s'),
                        $this->safeCsvValue($eventRequest->remarks ?? ''),
                    ]);
                }
            });

            if ($analytics !== null) {
                $this->writeAnalyticsCsv($output, $analytics);
            }

            fclose($output);
        }, 'event-request-decisions.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array<string, string|null>
     */
    private function reportFilters(Request $request): array
    {
        return $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:approved,rejected'],
            'period' => ['nullable', 'in:daily,weekly,monthly,yearly'],
            'from_date' => ['nullable', 'date_format:Y-m-d', 'required_with:to_date'],
            'to_date' => ['nullable', 'date_format:Y-m-d', 'required_with:from_date', 'after_or_equal:from_date'],
        ]);
    }

    /**
     * @param  array<string, string|null>  $filters
     */
    private function reportQuery(Request $request, array $filters): Builder
    {
        $query = EventRequest::query()->whereIn('status', ['approved', 'rejected']);
        if (filled($filters['status'] ?? null)) {
            $query->where('status', $filters['status']);
        }
        if (filled($filters['from_date'] ?? null)) {
            $query->whereDate('processed_at', '>=', $filters['from_date'])
                ->whereDate('processed_at', '<=', $filters['to_date']);
        } elseif (filled($filters['period'] ?? null)) {
            $bounds = $this->analytics->periodBounds($filters);
            $query->whereBetween('processed_at', [$bounds['current_start'], $bounds['current_end']]);
        }
        if (filled($filters['q'] ?? null)) {
            $term = '%'.$filters['q'].'%';
            $query->where(function (Builder $query) use ($term): void {
                $query->where('title', 'like', $term)
                    ->orWhere('category', 'like', $term)
                    ->orWhere('department', 'like', $term)
                    ->orWhere('venue', 'like', $term)
                    ->orWhereHas('user', fn (Builder $userQuery) => $userQuery->where('name', 'like', $term))
                    ->orWhereHas('processor', fn (Builder $processorQuery) => $processorQuery->where('name', 'like', $term));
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
