<?php

namespace App\Console\Commands;

use App\Models\SystemBackup;
use App\Support\SystemBackupService;
use App\Support\SystemSettings;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use RuntimeException;

#[Signature('app:create-system-backup {--scheduled}')]
#[Description('Create a private database backup')]
class CreateSystemBackup extends Command
{
    public function handle(SystemBackupService $backups, SystemSettings $settings): int
    {
        if ($this->option('scheduled') && ! $this->shouldRunScheduledBackup($settings)) {
            return self::SUCCESS;
        }

        try {
            $backup = $backups->create(null);
            $this->info('Database backup created: '.$backup->filename);

            return self::SUCCESS;
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }

    private function shouldRunScheduledBackup(SystemSettings $settings): bool
    {
        $timezone = $settings->get('general.timezone', config('app.timezone'));
        $currentTime = now($timezone);

        if (! $settings->get('backup.schedule_enabled', false)
            || $currentTime->format('H:i') !== $settings->get('backup.schedule_time', '02:00')) {
            return false;
        }

        $frequency = $settings->get('backup.schedule_frequency', 'daily');
        $periodStart = match ($frequency) {
            'weekly' => $currentTime->copy()->startOfWeek(),
            'monthly' => $currentTime->copy()->startOfMonth(),
            default => $currentTime->copy()->startOfDay(),
        };

        return ! SystemBackup::query()
            ->where('status', 'completed')
            ->where('created_at', '>=', $periodStart)
            ->exists();
    }
}
