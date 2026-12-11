<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\EquipmentReportAnalytics;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EquipmentReportController extends Controller
{
    public function data(Request $request, EquipmentReportAnalytics $analytics): JsonResponse
    {
        return response()->json($analytics->build($this->filters($request)));
    }

    public function export(Request $request, EquipmentReportAnalytics $analytics): StreamedResponse
    {
        $report = $analytics->build($this->filters($request));

        return response()->streamDownload(function () use ($report): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Equipment Performance Report', $report['from'].' - '.$report['to']]);
            fputcsv($output, ['Metric', 'Value']);
            foreach ($report['metrics'] as $metric => $value) {
                fputcsv($output, [ucwords(str_replace('_', ' ', $metric)), $value]);
            }

            fputcsv($output, []);
            fputcsv($output, ['Date', 'Units borrowed', 'Units returned']);
            foreach ($report['trend'] as $trend) {
                fputcsv($output, [$trend['label'], $trend['borrowed'], $trend['returned']]);
            }

            foreach ([
                'Top Equipment' => $report['top_equipment'],
                'Top Categories' => $report['top_categories'],
                'Top Departments' => $report['top_departments'],
            ] as $title => $rows) {
                fputcsv($output, []);
                fputcsv($output, [$title]);
                fputcsv($output, ['Name', 'Total']);
                foreach ($rows as $row) {
                    fputcsv($output, [$row['name'], $row['total']]);
                }
            }

            fclose($output);
        }, 'equipment-performance-'.$report['from'].'-to-'.$report['to'].'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @return array{period: string, from?: string|null, to?: string|null}
     */
    private function filters(Request $request): array
    {
        $validated = $request->validate([
            'period' => ['nullable', Rule::in(['daily', 'weekly', 'monthly', 'yearly'])],
            'from' => ['nullable', 'date_format:Y-m-d', 'required_with:to'],
            'to' => ['nullable', 'date_format:Y-m-d', 'required_with:from', 'after_or_equal:from'],
        ]);
        $validated['period'] = $validated['period'] ?? 'monthly';

        return $validated;
    }
}
