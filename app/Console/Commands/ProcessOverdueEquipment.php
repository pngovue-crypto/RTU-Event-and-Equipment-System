<?php

namespace App\Console\Commands;

use App\Models\Equipment;
use App\Models\EquipmentRequest;
use App\Models\EquipmentRequestExtension;
use App\Models\User;
use App\Notifications\EquipmentOverdueReminderNotification;
use App\Notifications\EquipmentWorkflowNotification;
use App\Support\EquipmentBookingService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

#[Signature('equipment:process-overdue-returns')]
#[Description('Send hourly overdue reminders and postpone conflicting reservations')]
class ProcessOverdueEquipment extends Command
{
    public function handle(EquipmentBookingService $bookingService): int
    {
        $adjustedCount = $this->adjustUpcomingReservations($bookingService);
        $remindedCount = $this->sendOverdueReminders();

        $this->info("Adjusted {$adjustedCount} upcoming reservation(s) and sent {$remindedCount} overdue reminder(s).");

        return self::SUCCESS;
    }

    private function adjustUpcomingReservations(EquipmentBookingService $bookingService): int
    {
        $equipmentIds = EquipmentRequest::query()
            ->where('status', 'borrowed')
            ->whereNotNull('picked_up_at')
            ->whereNotNull('expected_return_at')
            ->where('expected_return_at', '<', now())
            ->distinct()
            ->pluck('equipment_id');
        $adjustedCount = 0;

        foreach ($equipmentIds as $equipmentId) {
            $adjustedRequests = DB::transaction(function () use ($equipmentId, $bookingService): array {
                $equipment = Equipment::query()->whereKey($equipmentId)->lockForUpdate()->first();
                if ($equipment === null) {
                    return [];
                }

                $hasOverdueBorrowing = EquipmentRequest::query()
                    ->where('equipment_id', $equipment->id)
                    ->where('status', 'borrowed')
                    ->whereNotNull('picked_up_at')
                    ->whereNotNull('expected_return_at')
                    ->where('expected_return_at', '<', now())
                    ->exists();
                if (! $hasOverdueBorrowing) {
                    return [];
                }

                $requests = EquipmentRequest::query()
                    ->where('equipment_id', $equipment->id)
                    ->where('status', 'reserved')
                    ->whereNull('pickup_deadline_at')
                    ->whereBetween('starts_at', [now()->subMinute(), now()->addHour()])
                    ->where(function ($query): void {
                        $query->whereNull('overdue_schedule_adjusted_at')
                            ->orWhere('overdue_schedule_adjusted_at', '<=', now()->subHour());
                    })
                    ->orderBy('starts_at')
                    ->lockForUpdate()
                    ->get();
                $adjustedRequests = [];

                foreach ($requests as $equipmentRequest) {
                    if ($equipmentRequest->starts_at === null || $equipmentRequest->expected_return_at === null) {
                        continue;
                    }

                    $startsAt = CarbonImmutable::instance($equipmentRequest->starts_at);
                    $returnAt = CarbonImmutable::instance($equipmentRequest->expected_return_at);
                    if ($bookingService->hasCapacity(
                        $equipment,
                        $startsAt,
                        $returnAt,
                        $equipmentRequest->quantity,
                        $equipmentRequest->id,
                    )) {
                        continue;
                    }

                    $newStart = $startsAt->addHour();
                    $newReturnAt = $returnAt->addHour();
                    $note = 'Pickup was automatically delayed by one hour because another department has not returned this equipment yet.';
                    EquipmentRequestExtension::query()->create([
                        'equipment_request_id' => $equipmentRequest->id,
                        'processed_by' => null,
                        'previous_expected_return_at' => $equipmentRequest->expected_return_at,
                        'expected_return_at' => $newReturnAt,
                        'reason' => $note,
                    ]);
                    $equipmentRequest->update([
                        'needed_on' => $newStart->toDateString(),
                        'starts_at' => $newStart,
                        'ends_at' => $equipmentRequest->ends_at?->copy()->addHour(),
                        'expected_return_at' => $newReturnAt,
                        'overdue_schedule_adjusted_at' => now(),
                        'schedule_adjustment_note' => $note,
                    ]);
                    $adjustedRequests[] = $equipmentRequest->fresh()->load(['user', 'equipment']);
                }

                return $adjustedRequests;
            }, attempts: 3);

            foreach ($adjustedRequests as $equipmentRequest) {
                $adjustedCount++;
                $equipmentRequest->user?->notify(new EquipmentWorkflowNotification(
                    'Reservation pickup adjusted',
                    'The pickup for '.$equipmentRequest->equipment->name.' was moved to '.$equipmentRequest->starts_at->format('M j, Y g:i A').' because another department has not returned the equipment yet.',
                    route('department.equipment'),
                    ['type' => 'equipment_schedule_adjusted', 'equipment_request_id' => $equipmentRequest->id],
                ));
            }
        }

        return $adjustedCount;
    }

    private function sendOverdueReminders(): int
    {
        $staffUsers = User::query()
            ->where('account_status', 'active')
            ->where(fn ($query) => $query
                ->where('role', 'staff')
                ->orWhereHas('assignedRole', fn ($roleQuery) => $roleQuery->where('slug', 'staff')))
            ->get();
        $remindedCount = 0;

        EquipmentRequest::query()
            ->where('status', 'borrowed')
            ->whereNotNull('picked_up_at')
            ->whereNotNull('expected_return_at')
            ->where('expected_return_at', '<', now())
            ->where(function ($query): void {
                $query->whereNull('overdue_reminded_at')
                    ->orWhere('overdue_reminded_at', '<=', now()->subHour());
            })
            ->orderBy('id')
            ->chunkById(100, function ($requests) use ($staffUsers, &$remindedCount): void {
                foreach ($requests as $request) {
                    $overdueRequest = DB::transaction(function () use ($request): ?EquipmentRequest {
                        $lockedRequest = EquipmentRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
                        if ($lockedRequest->status !== 'borrowed'
                            || $lockedRequest->picked_up_at === null
                            || $lockedRequest->expected_return_at === null
                            || $lockedRequest->expected_return_at->isFuture()
                            || ($lockedRequest->overdue_reminded_at !== null
                                && $lockedRequest->overdue_reminded_at->greaterThan(now()->subHour()))) {
                            return null;
                        }

                        $lockedRequest->update(['overdue_reminded_at' => now()]);

                        return $lockedRequest->fresh()->load(['user', 'equipment']);
                    }, attempts: 3);

                    if ($overdueRequest === null) {
                        continue;
                    }

                    $remindedCount++;
                    $notification = new EquipmentOverdueReminderNotification($overdueRequest);
                    $recipients = collect([$overdueRequest->user])->merge($staffUsers)->filter()->unique('id');
                    foreach ($recipients as $recipient) {
                        try {
                            $recipient->notify($notification);
                        } catch (TransportExceptionInterface $exception) {
                            Log::error('Overdue equipment reminder email delivery failed.', [
                                'equipment_request_id' => $overdueRequest->id,
                                'recipient_id' => $recipient->id,
                                'exception' => $exception::class,
                            ]);
                        }
                    }
                }
            });

        return $remindedCount;
    }
}
