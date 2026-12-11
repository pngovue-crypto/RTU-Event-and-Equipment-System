<?php

namespace App\Support;

use App\Models\Equipment;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EquipmentInventoryUpdater
{
    /**
     * @return list<string>
     */
    public function update(
        Request $request,
        Equipment $equipment,
        EquipmentBookingService $bookingService,
    ): array {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'category' => ['required', 'string', Rule::exists('equipment_categories', 'name')],
            'quantity' => ['required', 'integer', 'min:'.$equipment->borrowed_quantity],
            'maintenance_quantity' => ['required', 'integer', 'min:0', 'lte:quantity'],
            'condition' => ['required', Rule::in(['Good', 'Needs Maintenance', 'Damaged'])],
            'availability_status' => ['required', Rule::in(['available', 'borrowed', 'reserved', 'maintenance', 'unavailable'])],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ]);
        $submittedFields = array_keys($validated);
        unset($validated['image']);
        if ($request->hasFile('image')) {
            $submittedFields[] = 'image';
        }

        DB::transaction(function () use ($request, $equipment, $validated, $bookingService): void {
            $equipment = Equipment::query()->whereKey($equipment->id)->lockForUpdate()->firstOrFail();
            abort_if($equipment->voided_at !== null, 422, 'Voided equipment must be restored before it can be edited.');

            if ($validated['quantity'] < $equipment->borrowed_quantity + $validated['maintenance_quantity']) {
                throw ValidationException::withMessages([
                    'maintenance_quantity' => 'Total quantity must cover both borrowed and maintenance units.',
                ]);
            }

            $maintenanceQuantity = $validated['maintenance_quantity'];
            if ($validated['condition'] === 'Damaged'
                || ($validated['condition'] === 'Needs Maintenance' && $maintenanceQuantity === 0)) {
                $maintenanceQuantity = $validated['quantity'] - $equipment->borrowed_quantity;
            }

            $equipment->quantity = $validated['quantity'];
            $equipment->maintenance_quantity = $maintenanceQuantity;
            if (! $bookingService->hasCapacity(
                $equipment,
                CarbonImmutable::now(),
                CarbonImmutable::now()->addYears(10),
                0,
            )) {
                throw ValidationException::withMessages([
                    'maintenance_quantity' => 'The maintenance quantity would conflict with existing equipment reservations.',
                ]);
            }

            $availabilityStatus = $validated['availability_status'];
            if ($availabilityStatus === 'available'
                && $validated['quantity'] === $equipment->borrowed_quantity + $maintenanceQuantity) {
                $availabilityStatus = 'maintenance';
            }

            $equipment->update([
                ...$validated,
                'availability_status' => $availabilityStatus,
                'maintenance_quantity' => $maintenanceQuantity,
                'available_quantity' => max(
                    0,
                    $validated['quantity'] - $equipment->borrowed_quantity - $maintenanceQuantity,
                ),
                'image_path' => $request->hasFile('image')
                    ? $request->file('image')->store('equipment', 'public')
                    : $equipment->image_path,
            ]);
        });

        return $submittedFields;
    }
}
