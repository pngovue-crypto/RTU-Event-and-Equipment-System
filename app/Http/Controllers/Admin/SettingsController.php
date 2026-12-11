<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SystemBackup;
use App\Support\AccountActivityLogger;
use App\Support\SystemBackupService;
use App\Support\SystemSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SettingsController extends Controller
{
    public function index(SystemSettings $systemSettings): View
    {
        $storageRoot = storage_path();
        $totalBytes = disk_total_space($storageRoot);
        $freeBytes = disk_free_space($storageRoot);
        $databaseConnected = DB::connection()->getPdo() !== null;

        return view('admin.settings.index', [
            'settings' => $systemSettings->all(),
            'backups' => SystemBackup::query()->with('createdBy')->latest()->paginate(10),
            'systemStatus' => [
                'application_version' => app()->version(),
                'database' => config('database.connections.'.config('database.default').'.driver').' · '.($databaseConnected ? 'connected' : 'unavailable'),
                'storage_used' => $totalBytes !== false && $freeBytes !== false
                    ? $this->formatBytes(max(0, $totalBytes - $freeBytes)).' / '.$this->formatBytes($totalBytes)
                    : 'Unavailable',
                'last_backup' => SystemBackup::query()->where('status', 'completed')->latest('completed_at')->value('completed_at'),
            ],
        ]);
    }

    public function update(
        Request $request,
        SystemSettings $systemSettings,
        AccountActivityLogger $activityLogger,
    ): RedirectResponse {
        $validated = $request->validate([
            'appearance.primary_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'appearance.secondary_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'appearance.default_theme' => ['required', Rule::in(['light', 'dark', 'system'])],
            'appearance.enabled_themes' => ['required', 'array', 'min:1'],
            'appearance.enabled_themes.*' => [Rule::in(['light', 'dark'])],
            'backup.schedule_enabled' => ['required', 'boolean'],
            'backup.schedule_frequency' => ['required', Rule::in(['daily', 'weekly', 'monthly'])],
            'backup.schedule_time' => ['required', 'date_format:H:i'],
            'backup.retention_days' => ['required', 'integer', 'between:1,3650'],
        ]);
        $sections = $validated;
        $sections['backup']['schedule_enabled'] = $request->boolean('backup.schedule_enabled');

        $systemSettings->update($sections, $request->user());
        $activityLogger->record($request, $request->user(), 'System Settings Updated', 'Updated centralized system configuration.');

        return back()->with('toast', 'System settings saved successfully.');
    }

    public function createBackup(Request $request, SystemBackupService $backups): RedirectResponse
    {
        try {
            $backup = $backups->create($request->user());
        } catch (RuntimeException $exception) {
            Log::error('Administrator database backup failed.', ['user_id' => $request->user()->getKey(), 'error' => $exception->getMessage()]);

            return back()->withErrors(['backup' => $exception->getMessage()]);
        }

        return back()->with('toast', 'Database backup created successfully: '.$backup->filename);
    }

    public function downloadBackup(SystemBackup $systemBackup): StreamedResponse
    {
        abort_unless($systemBackup->status === 'completed' && Storage::disk('local')->exists($systemBackup->filename), 404);

        return Storage::disk('local')->download($systemBackup->filename, basename($systemBackup->filename));
    }

    public function restoreBackup(
        Request $request,
        SystemBackup $systemBackup,
        SystemBackupService $backups,
        AccountActivityLogger $activityLogger,
    ): RedirectResponse {
        $request->validate([
            'confirmation' => ['required', Rule::in(['RESTORE'])],
            'password' => ['required', 'current_password'],
        ]);

        try {
            $backups->restore($systemBackup, $request->user());
        } catch (RuntimeException $exception) {
            Log::error('Administrator database restore failed.', [
                'user_id' => $request->user()->getKey(),
                'backup_id' => $systemBackup->getKey(),
                'error' => $exception->getMessage(),
            ]);

            return back()->withErrors(['restore' => $exception->getMessage()]);
        }

        $activityLogger->record($request, $request->user(), 'System Backup Restored', 'Restored database backup '.$systemBackup->filename.'.');

        return back()->with('toast', 'Database restored. A pre-restore safety backup was created automatically.');
    }

    private function formatBytes(float|int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $unitIndex = 0;

        while ($bytes >= 1024 && $unitIndex < count($units) - 1) {
            $bytes = (int) ($bytes / 1024);
            $unitIndex++;
        }

        return $bytes.' '.$units[$unitIndex];
    }
}
