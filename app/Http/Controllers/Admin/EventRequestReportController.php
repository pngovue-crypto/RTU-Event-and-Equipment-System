<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EventRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EventRequestReportController extends Controller
{
    public function index(Request $request): View
    {
        $requests = $this->reportQuery($request)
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
        $query = $this->reportQuery($request)
            ->with(['user', 'processor']);

        return response()->streamDownload(function () use ($query): void {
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

            fclose($output);
        }, 'event-request-decisions.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function reportQuery(Request $request): Builder
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:approved,rejected'],
            'from_date' => ['nullable', 'date_format:Y-m-d', 'required_with:to_date'],
            'to_date' => ['nullable', 'date_format:Y-m-d', 'required_with:from_date', 'after_or_equal:from_date'],
        ]);

        $query = EventRequest::query()->whereIn('status', ['approved', 'rejected']);
        if (filled($filters['status'] ?? null)) {
            $query->where('status', $filters['status']);
        }
        if (filled($filters['from_date'] ?? null)) {
            $query->whereDate('processed_at', '>=', $filters['from_date'])
                ->whereDate('processed_at', '<=', $filters['to_date']);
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

    private function safeCsvValue(string $value): string
    {
        return preg_match('/^[\t\r ]*[=+\-@]/', $value) === 1 ? "'".$value : $value;
    }
}
