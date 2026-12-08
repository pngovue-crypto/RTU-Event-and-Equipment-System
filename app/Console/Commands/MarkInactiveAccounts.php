<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

#[Signature('accounts:mark-inactive')]
#[Description('Mark staff and department accounts inactive after 72 hours without a login')]
class MarkInactiveAccounts extends Command
{
    public function handle(): int
    {
        $cutoff = now()->subHours(72);
        $markedAt = now();

        $count = User::query()
            ->where(function (Builder $query): void {
                $query->whereIn('role', ['staff', 'department_user'])
                    ->orWhere(function (Builder $query): void {
                        $query->whereNotIn('role', ['admin', 'super_admin'])
                            ->whereHas('assignedRole', fn (Builder $roleQuery) => $roleQuery->whereIn('slug', ['staff', 'department_user']));
                    });
            })
            ->where('account_status', 'active')
            ->whereNull('auto_inactive_at')
            ->where(function (Builder $query) use ($cutoff): void {
                $query->where('last_login_at', '<=', $cutoff)
                    ->orWhere(function (Builder $query) use ($cutoff): void {
                        $query->whereNull('last_login_at')
                            ->where('created_at', '<=', $cutoff);
                    });
            })
            ->update([
                'account_status' => 'inactive',
                'status' => 'inactive',
                'auto_inactive_at' => $markedAt,
                'updated_at' => $markedAt,
            ]);

        $this->info("Marked {$count} account(s) inactive.");

        return self::SUCCESS;
    }
}
