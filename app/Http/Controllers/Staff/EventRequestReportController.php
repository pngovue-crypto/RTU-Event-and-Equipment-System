<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\EventRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EventRequestReportController extends Controller
{
    public function data(Request $request): JsonResponse
    {
        $query = $this->reportQuery($request);
        $counts = (clone $query)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');
        $records = $query->orderByDesc('processed_at')->limit(500)->get();

        return response()->json([
            'counts' => [
                'approved' => (int) ($counts['approved'] ?? 0),
                'rejected' => (int) ($counts['rejected'] ?? 0),
            ],
            'records' => $records->map(fn (EventRequest $eventRequest): array => [
                'requester_id' => $eventRequest->user?->employee_id ?: $eventRequest->user?->account_id ?: '—',
                'requester_name' => $eventRequest->user?->name ?? 'Unknown',
                'requester_role' => $eventRequest->user?->user_type ?: $eventRequest->user?->position ?: 'Department User',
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
        $query = $this->reportQuery($request);

        return response()->streamDownload(function () use ($query): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Requester ID', 'Requester Name', 'Requester Role', 'Event Type', 'Event', 'Status', 'Event Date', 'Time In', 'Time Out']);

            $query->chunkById(500, function (Collection $eventRequests) use ($output): void {
                foreach ($eventRequests as $eventRequest) {
                    fputcsv($output, [
                        $this->safeCsvValue($eventRequest->user?->employee_id ?: $eventRequest->user?->account_id ?: '—'),
                        $this->safeCsvValue($eventRequest->user?->name ?? 'Unknown'),
                        $this->safeCsvValue($eventRequest->user?->user_type ?: $eventRequest->user?->position ?: 'Department User'),
                        $this->safeCsvValue($eventRequest->category ?: 'Event'),
                        $this->safeCsvValue($eventRequest->title),
                        ucfirst($eventRequest->status),
                        $eventRequest->starts_at->format('Y-m-d'),
                        $eventRequest->starts_at->format('H:i'),
                        $eventRequest->ends_at->format('H:i'),
                    ]);
                }
            });

            fclose($output);
        }, 'miso-event-performance.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function reportQuery(Request $request): Builder
    {
        $filters = $request->validate([
            'period' => ['nullable', 'in:daily,weekly,monthly,yearly'],
            'from_date' => ['nullable', 'date_format:Y-m-d', 'required_with:to_date'],
            'to_date' => ['nullable', 'date_format:Y-m-d', 'required_with:from_date', 'after_or_equal:from_date'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $query = EventRequest::query()
            ->with('user')
            ->whereIn('status', ['approved', 'rejected'])
            ->where('processed_by', $request->user()->id);

        if (filled($filters['from_date'] ?? null)) {
            $query->whereDate('processed_at', '>=', $filters['from_date'])
                ->whereDate('processed_at', '<=', $filters['to_date']);
        } else {
            $period = $filters['period'] ?? 'weekly';
            $start = match ($period) {
                'daily' => now()->startOfDay(),
                'monthly' => now()->startOfMonth(),
                'yearly' => now()->startOfYear(),
                default => now()->startOfWeek(),
            };
            $query->whereBetween('processed_at', [$start, now()]);
        }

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

    private function safeCsvValue(string $value): string
    {
        return preg_match('/^[\t\r ]*[=+\-@]/', $value) === 1 ? "'".$value : $value;
    }
}
