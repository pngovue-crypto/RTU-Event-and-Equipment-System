<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Equipment;
use App\Models\EquipmentRequest;
use App\Models\EventRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ActivityLogController extends Controller
{
    public function index(Request $request): View
    {
        $logs = ActivityLog::query()
            ->when($request->filled('role'), fn ($query) => $query->where('role', $request->string('role')))
            ->when($request->filled('action'), fn ($query) => $query->where('action', 'like', '%'.$request->string('action').'%'))
            ->when($request->filled('from'), fn ($query) => $query->whereDate('created_at', '>=', $request->string('from')))
            ->when($request->filled('to'), fn ($query) => $query->whereDate('created_at', '<=', $request->string('to')))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('admin.activity-logs', compact('logs'));
    }

    public function modalIndex(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $logs = ActivityLog::query()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(10, ['*'], 'page', (int) ($validated['page'] ?? 1));

        return response()->json([
            'logs' => $logs->getCollection()->map(fn (ActivityLog $log): array => [
                'created_at' => $log->created_at->format('Y-m-d g:i A'),
                'user_name' => $log->user_name,
                'role' => $log->role,
                'action' => $log->action,
                'description' => $log->description,
            ])->values(),
            'current_page' => $logs->currentPage(),
            'last_page' => $logs->lastPage(),
            'total' => $logs->total(),
        ]);
    }

    public function accountActivity(Request $request, string $target): JsonResponse
    {
        $logs = $this->accountLogsQuery($request, $target)
            ->with('user:id,employee_id,account_id,user_type')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(25);
        $sessionDurations = $this->sessionDurations($logs->getCollection());

        return response()->json([
            'logs' => $logs->getCollection()->map(function (ActivityLog $log) use ($target, $sessionDurations): array {
                $entry = [
                    'created_at' => $log->created_at->format('M j, Y g:i:s A'),
                    'account_id' => $log->user?->employee_id ?: $log->user?->account_id ?: '—',
                    'name' => $log->user_name,
                    'role' => $target === 'staff'
                        ? 'MISO Staff'
                        : ($log->user?->user_type ?: 'Department User'),
                    'action' => $log->action,
                    'session_duration' => in_array($log->action, ['Login', 'Logout'], true)
                        ? ($sessionDurations[$log->session_fingerprint ?? ''] ?? 'Not tracked')
                        : '—',
                    'ip_address' => $log->ip_address ?: '—',
                ];

                if ($target === 'department') {
                    $entry['department'] = $log->department ?: '—';
                }

                return $entry;
            })->values(),
            'current_page' => $logs->currentPage(),
            'last_page' => $logs->lastPage(),
            'total' => $logs->total(),
        ]);
    }

    /**
     * @param  Collection<int, ActivityLog>  $activityLogs
     * @return array<string, string>
     */
    private function sessionDurations(Collection $activityLogs): array
    {
        $fingerprints = $activityLogs->pluck('session_fingerprint')->filter()->unique()->values();
        if ($fingerprints->isEmpty()) {
            return [];
        }

        $sessionEvents = ActivityLog::query()
            ->whereIn('session_fingerprint', $fingerprints)
            ->whereIn('action', ['Login', 'Logout'])
            ->orderBy('created_at')
            ->orderBy('id')
            ->get(['id', 'user_id', 'session_fingerprint', 'action', 'created_at'])
            ->groupBy('session_fingerprint');
        $durations = [];
        $openLogins = [];

        foreach ($sessionEvents as $fingerprint => $events) {
            $login = $events->firstWhere('action', 'Login');
            if (! $login) {
                continue;
            }

            $loginTimestamp = $login->created_at->getTimestamp();
            $logout = $events->first(
                fn (ActivityLog $event): bool => $event->action === 'Logout'
                    && $event->created_at->getTimestamp() >= $loginTimestamp,
            );

            if ($logout) {
                $durations[$fingerprint] = $this->formatSessionDuration(
                    max(0, $logout->created_at->getTimestamp() - $loginTimestamp),
                );

                continue;
            }

            $openLogins[$fingerprint] = $login;
        }

        if ($openLogins === []) {
            return $durations;
        }

        if (config('session.driver') !== 'database') {
            foreach ($openLogins as $fingerprint => $login) {
                $duration = $this->formatSessionDuration(
                    max(0, now()->getTimestamp() - $login->created_at->getTimestamp()),
                );
                $durations[$fingerprint] = 'Ongoing · '.$duration;
            }

            return $durations;
        }

        $sessionsByFingerprint = $this->databaseSessionsByFingerprint($openLogins);
        $nowTimestamp = now()->getTimestamp();
        $sessionLifetimeSeconds = max(1, (int) config('session.lifetime', 120)) * 60;

        foreach ($openLogins as $fingerprint => $login) {
            $session = $sessionsByFingerprint[$fingerprint] ?? null;
            if (! $session) {
                $durations[$fingerprint] = 'Not tracked';

                continue;
            }

            $loginTimestamp = $login->created_at->getTimestamp();
            $lastActivity = min((int) $session->last_activity, $nowTimestamp);
            $isActive = $nowTimestamp - $lastActivity <= $sessionLifetimeSeconds;
            $durationEnd = $isActive ? $nowTimestamp : max($loginTimestamp, $lastActivity);
            $duration = $this->formatSessionDuration(max(0, $durationEnd - $loginTimestamp));
            $durations[$fingerprint] = ($isActive ? 'Active · ' : 'Last active · ').$duration;
        }

        return $durations;
    }

    /**
     * @param  array<string, ActivityLog>  $openLogins
     * @return array<string, object>
     */
    private function databaseSessionsByFingerprint(array $openLogins): array
    {
        $fingerprintsByUser = [];
        foreach ($openLogins as $fingerprint => $login) {
            if ($login->user_id !== null) {
                $fingerprintsByUser[(int) $login->user_id][] = $fingerprint;
            }
        }

        if ($fingerprintsByUser === []) {
            return [];
        }

        $sessions = DB::table(config('session.table', 'sessions'))
            ->whereIn('user_id', array_keys($fingerprintsByUser))
            ->orderByDesc('last_activity')
            ->get(['user_id', 'payload', 'last_activity']);
        $sessionsByFingerprint = [];

        foreach ($sessions as $session) {
            $payload = base64_decode($session->payload, true);
            if ($payload === false) {
                continue;
            }

            foreach ($fingerprintsByUser[(int) $session->user_id] ?? [] as $fingerprint) {
                if (! isset($sessionsByFingerprint[$fingerprint]) && str_contains($payload, $fingerprint)) {
                    $sessionsByFingerprint[$fingerprint] = $session;
                }
            }
        }

        return $sessionsByFingerprint;
    }

    private function formatSessionDuration(int $seconds): string
    {
        $minutes = intdiv($seconds, 60);
        if ($minutes === 0) {
            return 'Under 1 min';
        }

        $hours = intdiv($minutes, 60);
        $remainingMinutes = $minutes % 60;

        if ($hours === 0) {
            return "{$remainingMinutes} min";
        }

        return $remainingMinutes === 0
            ? "{$hours} hr"
            : "{$hours} hr {$remainingMinutes} min";
    }

    public function accountPerformance(Request $request, string $target): JsonResponse
    {
        abort_unless(in_array($target, ['staff', 'department'], true), 404);
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $search = trim($filters['search'] ?? '');
        $records = DB::query()
            ->fromSub($this->performanceRecordsQuery($target), 'performance_records')
            ->when(isset($filters['from']), fn (QueryBuilder $query) => $query->whereDate('record_at', '>=', $filters['from']))
            ->when(isset($filters['to']), fn (QueryBuilder $query) => $query->whereDate('record_at', '<=', $filters['to']))
            ->when($search !== '', function (QueryBuilder $query) use ($search): void {
                $query->where(function (QueryBuilder $query) use ($search): void {
                    foreach (['account_id', 'user_name', 'department', 'role', 'type', 'status', 'record_name'] as $column) {
                        $query->orWhere($column, 'like', "%{$search}%");
                    }
                });
            })
            ->orderByDesc('record_at')
            ->orderByDesc('activity_id')
            ->paginate(25);
        $rows = $records->getCollection()->map(fn (object $record): array => [
            'account_id' => $record->account_id ?: '—',
            'user_name' => $record->user_name ?: '—',
            'department' => $record->department ?: '—',
            'role' => $record->role ?: 'Department User',
            'type' => $record->type,
            'status' => $target === 'department'
                ? $this->formatRequestStatus($record->status)
                : $record->status,
            'record_name' => $record->record_name ?: '—',
            'date_time' => Carbon::parse($record->record_at)->format('M j, Y g:i A'),
        ])->values();

        return response()->json([
            'records' => $rows,
            'current_page' => $records->currentPage(),
            'last_page' => $records->lastPage(),
            'total' => $records->total(),
        ]);
    }

    private function performanceRecordsQuery(string $target): QueryBuilder
    {
        return $target === 'staff'
            ? $this->staffPerformanceRecordsQuery()
            : $this->departmentPerformanceRecordsQuery();
    }

    private function staffPerformanceRecordsQuery(): QueryBuilder
    {
        $eventRecords = DB::table('activity_logs as logs')
            ->join('users as account_user', 'account_user.id', '=', 'logs.user_id')
            ->join('event_requests as request', 'request.id', '=', 'logs.related_id')
            ->where('logs.role', 'staff')
            ->where('logs.related_type', EventRequest::class)
            ->whereIn('logs.action', ['Event Approved', 'Event Rejected'])
            ->selectRaw("logs.id as activity_id, COALESCE(NULLIF(account_user.employee_id, ''), NULLIF(account_user.account_id, ''), '—') as account_id, logs.user_name as user_name, request.department as department, 'MISO Staff' as role, 'Event' as type, CASE logs.action WHEN 'Event Approved' THEN 'Approved' ELSE 'Rejected' END as status, request.title as record_name, logs.created_at as record_at");

        $equipmentRecords = DB::table('activity_logs as logs')
            ->join('users as account_user', 'account_user.id', '=', 'logs.user_id')
            ->join('equipment_requests as request', 'request.id', '=', 'logs.related_id')
            ->leftJoin('equipment', 'equipment.id', '=', 'request.equipment_id')
            ->leftJoin('users as requester', 'requester.id', '=', 'request.user_id')
            ->where('logs.role', 'staff')
            ->where('logs.related_type', EquipmentRequest::class)
            ->whereIn('logs.action', [
                'Equipment Request Approved',
                'Equipment Borrowed',
                'Equipment Request Rejected',
                'Equipment Returned',
                'Equipment Return Extended',
                'Equipment Return Violation',
                'Equipment Pickup Missed',
                'Equipment Schedule Adjusted',
            ])
            ->selectRaw("logs.id as activity_id, COALESCE(NULLIF(account_user.employee_id, ''), NULLIF(account_user.account_id, ''), '—') as account_id, logs.user_name as user_name, requester.department as department, 'MISO Staff' as role, 'Equipment' as type, CASE logs.action WHEN 'Equipment Request Approved' THEN 'Approved' WHEN 'Equipment Borrowed' THEN 'Borrowed' WHEN 'Equipment Request Rejected' THEN 'Rejected' WHEN 'Equipment Returned' THEN 'Returned' WHEN 'Equipment Return Extended' THEN 'Extended' WHEN 'Equipment Return Violation' THEN 'Overdue' WHEN 'Equipment Pickup Missed' THEN 'Missed pickup' ELSE 'Schedule adjusted' END as status, COALESCE(equipment.name, logs.description, '—') as record_name, logs.created_at as record_at");

        $equipmentEditRecords = DB::table('activity_logs as logs')
            ->join('users as account_user', 'account_user.id', '=', 'logs.user_id')
            ->leftJoin('equipment', 'equipment.id', '=', 'logs.related_id')
            ->where('logs.role', 'staff')
            ->where('logs.related_type', Equipment::class)
            ->where('logs.action', 'Equipment Updated')
            ->selectRaw("logs.id as activity_id, COALESCE(NULLIF(account_user.employee_id, ''), NULLIF(account_user.account_id, ''), '—') as account_id, logs.user_name as user_name, COALESCE(NULLIF(logs.department, ''), '—') as department, 'MISO Staff' as role, 'Equipment' as type, 'Updated' as status, COALESCE(equipment.name, logs.description, '—') as record_name, logs.created_at as record_at");

        return $eventRecords->unionAll($equipmentRecords)->unionAll($equipmentEditRecords);
    }

    private function departmentPerformanceRecordsQuery(): QueryBuilder
    {
        $eventRecords = DB::table('activity_logs as logs')
            ->join('users as account_user', 'account_user.id', '=', 'logs.user_id')
            ->join('event_requests as request', 'request.id', '=', 'logs.related_id')
            ->where('logs.role', 'department_user')
            ->where('logs.related_type', EventRequest::class)
            ->where('logs.action', 'Event Request Submitted')
            ->selectRaw("logs.id as activity_id, COALESCE(NULLIF(account_user.employee_id, ''), NULLIF(account_user.account_id, ''), '—') as account_id, logs.user_name as user_name, COALESCE(NULLIF(request.department, ''), account_user.department, '—') as department, COALESCE(NULLIF(account_user.user_type, ''), NULLIF(account_user.position, ''), 'Department User') as role, 'Event' as type, request.status as status, request.title as record_name, logs.created_at as record_at");

        $equipmentRecords = DB::table('activity_logs as logs')
            ->join('users as account_user', 'account_user.id', '=', 'logs.user_id')
            ->join('equipment_requests as request', 'request.id', '=', 'logs.related_id')
            ->leftJoin('equipment', 'equipment.id', '=', 'request.equipment_id')
            ->where('logs.role', 'department_user')
            ->where('logs.related_type', EquipmentRequest::class)
            ->whereIn('logs.action', ['Equipment Request Submitted', 'Equipment Return Requested', 'Equipment Returned'])
            ->selectRaw("logs.id as activity_id, COALESCE(NULLIF(account_user.employee_id, ''), NULLIF(account_user.account_id, ''), '—') as account_id, logs.user_name as user_name, COALESCE(NULLIF(account_user.department, ''), '—') as department, COALESCE(NULLIF(account_user.user_type, ''), NULLIF(account_user.position, ''), 'Department User') as role, 'Equipment' as type, CASE logs.action WHEN 'Equipment Request Submitted' THEN request.status WHEN 'Equipment Return Requested' THEN 'Return requested' ELSE 'Returned' END as status, COALESCE(equipment.name, '—') as record_name, logs.created_at as record_at");

        return $eventRecords->unionAll($equipmentRecords);
    }

    private function formatRequestStatus(string $status): string
    {
        return match ($status) {
            'pending' => 'Pending',
            'approved' => 'Approved',
            'borrowed' => 'Borrowed',
            'rejected' => 'Rejected',
            'returned' => 'Returned',
            'missed' => 'Pickup missed',
            default => ucfirst($status),
        };
    }

    private function accountLogsQuery(Request $request, string $target): Builder
    {
        abort_unless(in_array($target, ['staff', 'department'], true), 404);
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $role = $target === 'staff' ? 'staff' : 'department_user';
        $search = trim($filters['search'] ?? '');

        return ActivityLog::query()
            ->where('role', $role)
            ->when(isset($filters['from']), fn (Builder $query) => $query->whereDate('created_at', '>=', $filters['from']))
            ->when(isset($filters['to']), fn (Builder $query) => $query->whereDate('created_at', '<=', $filters['to']))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('user_name', 'like', "%{$search}%")
                        ->orWhere('department', 'like', "%{$search}%")
                        ->orWhere('action', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%")
                        ->orWhere('ip_address', 'like', "%{$search}%")
                        ->orWhereHas('user', function (Builder $userQuery) use ($search): void {
                            $userQuery->where('employee_id', 'like', "%{$search}%")
                                ->orWhere('account_id', 'like', "%{$search}%");
                        });
                });
            });
    }
}
