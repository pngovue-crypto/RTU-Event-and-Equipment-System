<?php

namespace App\Support;

use App\Models\SystemBackup;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Process;

class SystemBackupService
{
    public function create(?User $actor): SystemBackup
    {
        $backup = SystemBackup::query()->create([
            'filename' => 'admin-backups/backup-'.now()->format('Ymd-His').'-'.Str::lower(Str::random(8)).'.sql',
            'status' => 'running',
            'created_by' => $actor?->getKey(),
        ]);
        $disk = Storage::disk('local');
        $disk->makeDirectory('admin-backups');
        $credentialsPath = 'admin-backups/.mysql-'.Str::uuid().'.cnf';

        try {
            $disk->put($credentialsPath, $this->credentialsFile());
            $outputPath = $disk->path($backup->filename);
            $process = new Process([
                $this->binary('mysqldump_binary', 'mysqldump'),
                '--defaults-extra-file='.$disk->path($credentialsPath),
                '--protocol=TCP',
                '--single-transaction',
                '--routines',
                '--triggers',
                '--events',
                '--default-character-set=utf8mb4',
                '--result-file='.$outputPath,
                $this->databaseName(),
            ], base_path(), timeout: 300);
            $process->run();

            if (! $process->isSuccessful() || ! $disk->exists($backup->filename)) {
                throw new RuntimeException($this->processError($process));
            }

            $backup->update([
                'size_bytes' => $disk->size($backup->filename),
                'status' => 'completed',
                'completed_at' => now(),
                'error_message' => null,
            ]);
            $this->pruneExpired();

            return $backup->refresh();
        } catch (RuntimeException $exception) {
            $disk->delete($backup->filename);
            $backup->update([
                'status' => 'failed',
                'error_message' => Str::limit($exception->getMessage(), 1000),
            ]);

            throw new RuntimeException('Database backup failed: '.$exception->getMessage(), previous: $exception);
        } finally {
            $disk->delete($credentialsPath);
        }
    }

    public function restore(SystemBackup $backup, User $actor): SystemBackup
    {
        $disk = Storage::disk('local');
        if ($backup->status !== 'completed' || ! $disk->exists($backup->filename)) {
            throw new RuntimeException('The selected backup is not available for restore.');
        }

        $safetyBackup = $this->create($actor);

        try {
            $this->import($backup);
        } catch (RuntimeException $exception) {
            try {
                $this->import($safetyBackup);
            } catch (RuntimeException $rollbackException) {
                throw new RuntimeException(
                    'Restore failed and automatic rollback also failed. Preserve the pre-restore safety backup '.$safetyBackup->filename.' and contact the database administrator.',
                    previous: $rollbackException,
                );
            }

            throw new RuntimeException('Restore failed. The database was rolled back to its pre-restore state.', previous: $exception);
        }

        return $backup->refresh();
    }

    public function pruneExpired(): void
    {
        $retentionDays = max(1, (int) app(SystemSettings::class)->get('backup.retention_days', 30));
        $disk = Storage::disk('local');

        SystemBackup::query()
            ->where('status', 'completed')
            ->where('completed_at', '<', now()->subDays($retentionDays))
            ->each(function (SystemBackup $backup) use ($disk): void {
                $disk->delete($backup->filename);
                $backup->delete();
            });
    }

    private function binary(string $setting, string $fallback): string
    {
        return (string) config('services.database_backup.'.$setting, $fallback);
    }

    private function databaseName(): string
    {
        return (string) config('database.connections.mysql.database');
    }

    private function credentialsFile(): string
    {
        $connection = config('database.connections.mysql');
        $values = [
            'host' => $connection['host'],
            'port' => (string) $connection['port'],
            'user' => $connection['username'],
            'password' => (string) ($connection['password'] ?? ''),
        ];
        $lines = ['[client]'];

        foreach ($values as $key => $value) {
            $escapedValue = str_replace(['\\', '"'], ['\\\\', '\\"'], (string) $value);
            $lines[] = $key.'="'.$escapedValue.'"';
        }

        return implode(PHP_EOL, $lines).PHP_EOL;
    }

    private function import(SystemBackup $backup): void
    {
        $disk = Storage::disk('local');
        $credentialsPath = 'admin-backups/.mysql-'.Str::uuid().'.cnf';
        $input = fopen($disk->path($backup->filename), 'rb');

        if ($input === false) {
            throw new RuntimeException('The selected backup file could not be opened.');
        }

        try {
            $disk->put($credentialsPath, $this->credentialsFile());
            $process = new Process([
                $this->binary('mysql_binary', 'mysql'),
                '--defaults-extra-file='.$disk->path($credentialsPath),
                '--protocol=TCP',
                '--default-character-set=utf8mb4',
                $this->databaseName(),
            ], base_path(), timeout: 600);
            $process->setInput($input);
            $process->run();

            if (! $process->isSuccessful()) {
                throw new RuntimeException($this->processError($process));
            }
        } finally {
            fclose($input);
            $disk->delete($credentialsPath);
        }
    }

    private function processError(Process $process): string
    {
        $error = trim($process->getErrorOutput());

        return $error !== '' ? $error : 'The database utility exited with code '.$process->getExitCode().'.';
    }
}
