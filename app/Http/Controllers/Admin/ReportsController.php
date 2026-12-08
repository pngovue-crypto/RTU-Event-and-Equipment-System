<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Equipment;
use App\Models\EquipmentRequest;
use App\Models\EventRequest;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportsController extends Controller
{
    public function index(Request $request): View
    {
        $eventQuery = EventRequest::query();
        $equipmentQuery = EquipmentRequest::query();

        if ($request->filled('from')) {
            $eventQuery->whereDate('created_at', '>=', $request->string('from'));
            $equipmentQuery->whereDate('created_at', '>=', $request->string('from'));
        }
        if ($request->filled('to')) {
            $eventQuery->whereDate('created_at', '<=', $request->string('to'));
            $equipmentQuery->whereDate('created_at', '<=', $request->string('to'));
        }

        $eventRequests = (clone $eventQuery)->get();
        $equipmentRequests = (clone $equipmentQuery)->get();

        $topEquipment = EquipmentRequest::whereIn('status', ['borrowed', 'returned'])
            ->selectRaw('equipment_id, COUNT(*) as transaction_count, SUM(quantity) as total_quantity')
            ->groupBy('equipment_id')
            ->orderByDesc('total_quantity')
            ->with('equipment')
            ->limit(10)
            ->get();

        return view('admin.reports', [
            'eventRequests' => $eventRequests,
            'equipmentRequests' => $equipmentRequests,
            'topEquipment' => $topEquipment,
            'recentActivity' => ActivityLog::latest()->limit(20)->get(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $rows = EventRequest::latest()->get();

        return response()->streamDownload(function () use ($rows) {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Reference', 'Title', 'Department', 'Requester ID', 'Date', 'Venue', 'Status']);
            foreach ($rows as $row) {
                fputcsv($output, [
                    'EVT-'.str_pad((string) $row->id, 3, '0', STR_PAD_LEFT),
                    $row->title,
                    $row->department,
                    $row->user_id,
                    $row->starts_at->format('Y-m-d H:i'),
                    $row->venue,
                    $row->status,
                ]);
            }
            fclose($output);
        }, 'eventora-event-report.csv', ['Content-Type' => 'text/csv']);
    }
}
