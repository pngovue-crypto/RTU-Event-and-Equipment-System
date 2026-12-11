<?php

namespace App\Console\Commands;

use App\Models\EquipmentRequest;
use App\Notifications\EquipmentPickupWindowNotification;
use App\Notifications\EquipmentRequestDecisionNotification;
use App\Notifications\EquipmentWorkflowNotification;
use App\Support\EquipmentBookingService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

#[Signature('equipment:expire-reservations')]
#[Description('Open approved equipment pickup windows and release missed pickups')]
class ExpireUncollectedEquipmentReservations extends Command
{
    public function handle(EquipmentBookingService $bookingService): int
    {
        $startedCount = 0;
        $delayedCount = 0;
        $expiredCount = 0;

        EquipmentRequest::query()
            ->where('status', 'reserved')
            ->whereNotNull('starts_at')
            ->where('starts_at', '<=', now())
            ->whereNull('pickup_deadline_at')
            ->orderBy('id')
            ->chunkById(100, function ($requests) use (&$startedCount, &$delayedCount, $bookingService): void {
                foreach ($requests as $equipmentRequest) {
                    $result = DB::transaction(function () use ($equipmentRequest, $bookingService): ?array {
                        $lockedRequest = EquipmentRequest::query()
                            ->whereKey($equipmentRequest->id)
                            ->lockForUpdate()
                            ->firstOrFail();

                        if ($lockedRequest->status !== 'reserved'
                            || $lockedRequest->starts_at === null
                            || $lockedRequest->starts_at->isFuture()
                            || $lockedRequest->pickup_deadline_at !== null) {
                            return null;
                        }

                        $equipment = $lockedRequest->equipment()->lockForUpdate()->firstOrFail();
                        $startsAt = CarbonImmutable::instance($lockedRequest->starts_at);
                        $expectedReturnAt = $lockedRequest->expected_return_at
                            ? CarbonImmutable::instance($lockedRequest->expected_return_at)
                            : $startsAt->addHour();
                        $canStart = $equipment->available_quantity >= $lockedRequest->quantity
                            && ! in_array($equipment->availability_status, ['maintenance', 'unavailable'], true)
                            && $equipment->condition !== 'Damaged'
                            && $bookingService->hasCapacity(
                                $equipment,
                                $startsAt,
                                $expectedReturnAt,
                                $lockedRequest->quantity,
                                $lockedRequest->id,
                            );

                        if (! $canStart) {
                            $oldStart = CarbonImmutable::instance($lockedRequest->starts_at);
                            $oldEnd = $lockedRequest->ends_at
                                ? CarbonImmutable::instance($lockedRequest->ends_at)
                                : $oldStart->addHour();
                            $oldReturn = $lockedRequest->expected_return_at
                                ? CarbonImmutable::instance($lockedRequest->expected_return_at)
                                : $oldEnd;
                            $durationSeconds = max(60, $oldStart->diffInSeconds($oldEnd));
                            $returnOffsetSeconds = max($durationSeconds, $oldStart->diffInSeconds($oldReturn));
                            $newStart = CarbonImmutable::now()->addHour();
                            $adjustmentNote = 'Pickup was delayed automatically because the equipment was still unavailable. Contact MISO staff if this revised time does not work.';

                            $lockedRequest->update([
                                'starts_at' => $newStart,
                                'ends_at' => $newStart->addSeconds($durationSeconds),
                                'expected_return_at' => $newStart->addSeconds($returnOffsetSeconds),
                                'pickup_deadline_at' => null,
                                'schedule_adjustment_note' => $adjustmentNote,
                            ]);

                            return [
                                'action' => 'delayed',
                                'request' => $lockedRequest->fresh()->load(['user', 'equipment']),
                                'note' => $adjustmentNote,
                            ];
                        }

                        $pickupDeadline = CarbonImmutable::now()->addHour();
                        $lockedRequest->update(['pickup_deadline_at' => $pickupDeadline]);

                        return [
                            'action' => 'started',
                            'request' => $lockedRequest->fresh()->load(['user', 'equipment']),
                        ];
                    });

                    if ($result === null) {
                        continue;
                    }

                    if ($result['action'] === 'delayed') {
                        $delayedCount++;
                        $request = $result['request'];
                        $request->user?->notify(new EquipmentWorkflowNotification(
                            'Equipment pickup time adjusted',
                            'The pickup for '.$request->equipment->name.' was moved to '.$request->starts_at->format('M j, Y g:i A').'. '.$result['note'],
                            route('department.equipment'),
                            ['type' => 'equipment_schedule_adjusted', 'equipment_request_id' => $request->id],
                        ));

                        continue;
                    }

                    $startedCount++;
                    $request = $result['request'];
                    $this->notifyPickupWindow($request);
                }
            });

        EquipmentRequest::query()
            ->whereIn('status', ['reserved', 'borrowed'])
            ->whereNull('picked_up_at')
            ->whereNotNull('pickup_deadline_at')
            ->where('pickup_deadline_at', '<=', now())
            ->orderBy('id')
            ->chunkById(100, function ($requests) use (&$expiredCount): void {
                foreach ($requests as $equipmentRequest) {
                    $expired = DB::transaction(function () use ($equipmentRequest): ?EquipmentRequest {
                        $lockedRequest = EquipmentRequest::query()
                            ->whereKey($equipmentRequest->id)
                            ->lockForUpdate()
                            ->firstOrFail();

                        if (! in_array($lockedRequest->status, ['reserved', 'borrowed'], true)
                            || $lockedRequest->picked_up_at !== null
                            || $lockedRequest->pickup_deadline_at?->isFuture()) {
                            return null;
                        }

                        if ($lockedRequest->status === 'borrowed') {
                            $equipment = $lockedRequest->equipment()->lockForUpdate()->firstOrFail();
                            $availableQuantity = $equipment->available_quantity + $lockedRequest->quantity;
                            $borrowedQuantity = max(0, $equipment->borrowed_quantity - $lockedRequest->quantity);
                            $equipment->update([
                                'available_quantity' => $availableQuantity,
                                'borrowed_quantity' => $borrowedQuantity,
                                'availability_status' => $equipment->condition === 'Damaged'
                                    || ($equipment->condition === 'Needs Maintenance' && $equipment->maintenance_quantity > 0)
                                    ? 'maintenance'
                                    : ($availableQuantity > 0 ? 'available' : ($borrowedQuantity > 0 ? 'borrowed' : 'available')),
                            ]);
                        }

                        $lockedRequest->update(['status' => 'missed']);

                        return $lockedRequest->fresh()->load(['user', 'equipment']);
                    });

                    if ($expired !== null) {
                        $expiredCount++;
                        $this->notifyMissedPickup($expired);
                    }
                }
            });

        $this->info("Started {$startedCount} pickup window(s), delayed {$delayedCount} unavailable reservation(s), and released {$expiredCount} missed pickup(s).");

        return self::SUCCESS;
    }

    private function notifyMissedPickup(EquipmentRequest $equipmentRequest): void
    {
        $requester = $equipmentRequest->user;
        if ($requester === null) {
            return;
        }

        try {
            $requester->notify(new EquipmentRequestDecisionNotification(
                $equipmentRequest,
                'missed',
                null,
                null,
            ));
        } catch (TransportExceptionInterface $exception) {
            Log::error('Equipment missed-pickup notification email delivery failed.', [
                'equipment_request_id' => $equipmentRequest->id,
                'exception' => $exception::class,
            ]);
        }
    }

    private function notifyPickupWindow(EquipmentRequest $equipmentRequest): void
    {
        $requester = $equipmentRequest->user;
        if ($requester === null) {
            return;
        }

        try {
            $requester->notify(new EquipmentPickupWindowNotification($equipmentRequest));
        } catch (TransportExceptionInterface $exception) {
            Log::error('Equipment pickup-window email delivery failed.', [
                'equipment_request_id' => $equipmentRequest->id,
                'exception' => $exception::class,
            ]);
        }
    }
}
