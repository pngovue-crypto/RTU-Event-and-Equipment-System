<?php

namespace App\Support;

use App\Models\Equipment;
use App\Models\EquipmentRequest;
use App\Models\EquipmentReturn;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

class EquipmentBookingService
{
    private const INSPECTION_BUFFER_HOURS = 1;

    private const RETURN_INSPECTION_MINUTES = 30;

    public const MAX_ACTIVE_UNITS_PER_DEPARTMENT = 5;

    public function hasDepartmentCapacity(
        User $requester,
        int $quantity,
        ?int $ignoreRequestId = null,
        ?int $maximumUnits = null,
    ): bool {
        $department = trim((string) $requester->department);
        $departmentUserIds = User::query()
            ->when(
                $department !== '',
                fn ($query) => $query->where('department', $department),
                fn ($query) => $query->whereKey($requester->id),
            )
            ->lockForUpdate()
            ->pluck('id');
        $activeUnits = EquipmentRequest::query()
            ->whereIn('user_id', $departmentUserIds)
            ->whereIn('status', ['pending', 'reserved', 'borrowed'])
            ->when($ignoreRequestId !== null, fn ($query) => $query->where('id', '!=', $ignoreRequestId))
            ->sum('quantity');

        return $activeUnits + $quantity <= ($maximumUnits ?? self::MAX_ACTIVE_UNITS_PER_DEPARTMENT);
    }

    public function departmentHasOverdueBorrowing(User $requester): bool
    {
        $department = trim((string) $requester->department);

        return EquipmentRequest::query()
            ->where('status', 'borrowed')
            ->whereNotNull('picked_up_at')
            ->whereNotNull('expected_return_at')
            ->where('expected_return_at', '<', now())
            ->whereHas('user', fn (Builder $query) => $query->when(
                $department !== '',
                fn (Builder $departmentQuery) => $departmentQuery->where('department', $department),
                fn (Builder $departmentQuery) => $departmentQuery->whereKey($requester->id),
            ))
            ->exists();
    }

    public function departmentSuspensionEnd(User $requester, CarbonImmutable $startsAt): ?CarbonImmutable
    {
        $department = trim((string) $requester->department);
        if ($department === '') {
            return null;
        }

        $suspensionEnd = EquipmentRequest::query()
            ->where('penalty_department', $department)
            ->whereNotNull('suspension_ends_at')
            ->where('suspension_ends_at', '>', $startsAt)
            ->max('suspension_ends_at');

        return $suspensionEnd === null ? null : CarbonImmutable::parse($suspensionEnd);
    }

    public function maximumBookableQuantity(
        Equipment $equipment,
        CarbonImmutable $startsAt,
        CarbonImmutable $expectedReturnAt,
        ?int $ignoreRequestId = null,
    ): int {
        $low = 0;
        $high = max(0, min($equipment->quantity - $equipment->maintenance_quantity, $equipment->quantity));

        while ($low < $high) {
            $quantity = intdiv($low + $high + 1, 2);

            if ($this->hasCapacity($equipment, $startsAt, $expectedReturnAt, $quantity, $ignoreRequestId)) {
                $low = $quantity;
            } else {
                $high = $quantity - 1;
            }
        }

        return $low;
    }

    public function hasCapacity(
        Equipment $equipment,
        CarbonImmutable $startsAt,
        CarbonImmutable $expectedReturnAt,
        int $quantity,
        ?int $ignoreRequestId = null,
    ): bool {
        $effectiveEnd = $expectedReturnAt->addHours(self::INSPECTION_BUFFER_HOURS);
        $overlapCutoff = $startsAt->subHours(self::INSPECTION_BUFFER_HOURS);
        $bookings = EquipmentRequest::query()
            ->where('equipment_id', $equipment->id)
            ->whereIn('status', ['pending', 'reserved', 'borrowed'])
            ->when($ignoreRequestId !== null, fn ($query) => $query->where('id', '!=', $ignoreRequestId))
            ->where(function ($query) use ($overlapCutoff, $effectiveEnd): void {
                $query->where(function ($query) use ($overlapCutoff, $effectiveEnd): void {
                    $query->whereNotNull('starts_at')
                        ->whereNotNull('expected_return_at')
                        ->where('starts_at', '<', $effectiveEnd)
                        ->where('expected_return_at', '>', $overlapCutoff);
                })->orWhere(function ($query) use ($overlapCutoff): void {
                    $query->where('status', 'borrowed')
                        ->where(function ($query) use ($overlapCutoff): void {
                            $query->whereNull('expected_return_at')
                                ->orWhere('expected_return_at', '<=', $overlapCutoff);
                        });
                });
            })
            ->get(['id', 'quantity', 'status', 'starts_at', 'expected_return_at']);

        $boundaries = collect([$startsAt]);
        foreach ($bookings as $booking) {
            if ($booking->starts_at !== null
                && $booking->starts_at->greaterThanOrEqualTo($startsAt)
                && $booking->starts_at->lessThan($effectiveEnd)) {
                $boundaries->push(CarbonImmutable::instance($booking->starts_at));
            }

            if ($booking->expected_return_at !== null) {
                $bookingEnd = CarbonImmutable::instance($booking->expected_return_at)
                    ->addHours(self::INSPECTION_BUFFER_HOURS);
                if ($bookingEnd->greaterThan($startsAt) && $bookingEnd->lessThan($effectiveEnd)) {
                    $boundaries->push($bookingEnd);
                }
            }
        }

        $inspectionReturns = EquipmentReturn::query()
            ->where('equipment_id', $equipment->id)
            ->where('condition', 'Good')
            ->where('returned_at', '>', $overlapCutoff)
            ->where('returned_at', '<', $effectiveEnd)
            ->get(['quantity', 'returned_at']);

        foreach ($inspectionReturns as $equipmentReturn) {
            $returnedAt = CarbonImmutable::instance($equipmentReturn->returned_at);
            if ($returnedAt->greaterThanOrEqualTo($startsAt) && $returnedAt->lessThan($effectiveEnd)) {
                $boundaries->push($returnedAt);
            }
            $inspectionEnd = CarbonImmutable::instance($equipmentReturn->returned_at)
                ->addMinutes(self::RETURN_INSPECTION_MINUTES);
            if ($inspectionEnd->greaterThan($startsAt) && $inspectionEnd->lessThan($effectiveEnd)) {
                $boundaries->push($inspectionEnd);
            }
        }

        foreach ($boundaries->unique(fn (CarbonImmutable $boundary): string => $boundary->toIso8601String()) as $boundary) {
            $usedQuantity = $quantity;

            foreach ($bookings as $booking) {
                if ($booking->starts_at === null || $booking->expected_return_at === null) {
                    $usedQuantity += $booking->quantity;

                    continue;
                }

                $bookingStart = CarbonImmutable::instance($booking->starts_at);
                $bookingEnd = CarbonImmutable::instance($booking->expected_return_at)
                    ->addHours(self::INSPECTION_BUFFER_HOURS);

                if ($booking->status === 'borrowed' && $bookingEnd->isPast()) {
                    $bookingEnd = CarbonImmutable::now()->addYears(10);
                }

                if ($bookingStart->lessThanOrEqualTo($boundary) && $bookingEnd->greaterThan($boundary)) {
                    $usedQuantity += $booking->quantity;
                }
            }

            foreach ($inspectionReturns as $equipmentReturn) {
                $returnedAt = CarbonImmutable::instance($equipmentReturn->returned_at);
                $inspectionEnd = $returnedAt->addMinutes(self::RETURN_INSPECTION_MINUTES);
                if ($returnedAt->lessThanOrEqualTo($boundary) && $inspectionEnd->greaterThan($boundary)) {
                    $usedQuantity += $equipmentReturn->quantity;
                }
            }

            if ($usedQuantity > $equipment->quantity - $equipment->maintenance_quantity) {
                return false;
            }
        }

        return true;
    }
}
