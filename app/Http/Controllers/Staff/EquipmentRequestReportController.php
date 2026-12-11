<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Support\EquipmentRequestReportAnalytics;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EquipmentRequestReportController extends Controller
{
    public function data(Request $request, EquipmentRequestReportAnalytics $analytics): JsonResponse
    {
        return response()->json($analytics->build($this->filters($request)));
    }

    public function export(Request $request, EquipmentRequestReportAnalytics $analytics): StreamedResponse
    {
        $filters = $this->filters($request);
        [$from, $to] = $this->range($filters);
        $query = $analytics->records($filters, $from, $to);

        return response()->streamDownload(function () use ($query, $analytics): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, [
                'Request ID',
                'Requester ID',
                'Requester name',
                'Role',
                'Department',
                'Equipment',
                'Category',
                'Request type',
                'Quantity',
                'Purpose',
                'Status',
                'Condition',
                'Requested at',
                'Pickup at',
                'Expected return',
            ]);
            $query->with(['user', 'equipment', 'latestReturn'])->chunkById(250, function ($requests) use ($output, $analytics): void {
                foreach ($requests as $equipmentRequest) {
                    fputcsv($output, array_values($analytics->formatRecord($equipmentRequest)));
                }
            });
            fclose($output);
        }, 'equipment-requests-report-'.$from->toDateString().'-to-'.$to->toDateString().'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @return array{period: string, from?: string|null, to?: string|null, search?: string|null, department?: string|null, role?: string|null, page?: int}
     */
    private function filters(Request $request): array
    {
        $filters = $request->validate([
            'period' => ['nullable', Rule::in(['daily', 'weekly', 'monthly', 'yearly'])],
            'from' => ['nullable', 'date_format:Y-m-d', 'required_with:to'],
            'to' => ['nullable', 'date_format:Y-m-d', 'required_with:from', 'after_or_equal:from'],
            'search' => ['nullable', 'string', 'max:100'],
            'department' => ['nullable', 'string', 'max:150'],
            'role' => ['nullable', Rule::in(['Dean', 'Faculty Member'])],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $filters['period'] = $filters['period'] ?? 'monthly';

        return $filters;
    }

    /**
     * @param  array{period: string, from?: string|null, to?: string|null}  $filters
     * @return array{Carbon\CarbonImmutable, Carbon\CarbonImmutable}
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
}
