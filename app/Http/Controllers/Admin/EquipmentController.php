<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Equipment;
use App\Models\EquipmentCategory;
use App\Models\EquipmentConditionReport;
use App\Models\User;
use App\Notifications\EquipmentWorkflowNotification;
use App\Support\EquipmentBookingService;
use App\Support\EquipmentInventoryUpdater;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class EquipmentController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $request->merge([
            'name' => trim((string) $request->input('name')),
            'other_category' => trim((string) $request->input('other_category')),
        ]);
        $categoryNames = EquipmentCategory::query()->pluck('name')->all();
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'category' => ['required', 'string', Rule::in([...$categoryNames, '__other__'])],
            'other_category' => [
                'required_if:category,__other__',
                'nullable',
                'string',
                'max:100',
                Rule::unique('equipment_categories', 'name'),
            ],
            'quantity' => ['required', 'integer', 'min:1'],
            'description' => ['nullable', 'string', 'max:2000'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ]);

        $equipment = DB::transaction(function () use ($validated, $request): Equipment {
            $category = $validated['category'] === '__other__'
                ? EquipmentCategory::query()->create([
                    'name' => trim($validated['other_category']),
                    'is_system' => false,
                ])->name
                : $validated['category'];

            return Equipment::query()->create([
                'name' => trim($validated['name']),
                'slug' => Str::slug($validated['name']).'-'.Str::lower(Str::random(6)),
                'description' => $validated['description'] ?? null,
                'category' => $category,
                'quantity' => $validated['quantity'],
                'available_quantity' => $validated['quantity'],
                'borrowed_quantity' => 0,
                'maintenance_quantity' => 0,
                'condition' => 'Good',
                'availability_status' => 'available',
                'image_path' => $request->hasFile('image')
                    ? $request->file('image')->store('equipment', 'public')
                    : null,
                'is_public' => true,
            ]);
        });

        $this->notifyEquipmentUsers($equipment);

        return back()
            ->with('status', $equipment->name.' was added to equipment inventory.')
            ->with('equipment_success_modal', true);
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        $request->merge(['name' => trim((string) $request->input('name'))]);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('equipment_categories', 'name')],
        ]);

        EquipmentCategory::query()->create([
            'name' => trim($validated['name']),
            'is_system' => false,
        ]);

        return back()->with('status', 'Equipment category added.');
    }

    public function update(
        Request $request,
        Equipment $equipment,
        EquipmentInventoryUpdater $inventoryUpdater,
        EquipmentBookingService $bookingService,
    ): RedirectResponse {
        $inventoryUpdater->update($request, $equipment, $bookingService);

        return back()->with('status', 'Equipment updated.');
    }

    public function reviewConditionReport(Request $request, EquipmentConditionReport $conditionReport): RedirectResponse
    {
        abort_if($conditionReport->status !== 'pending', 422, 'This equipment report has already been reviewed.');

        $conditionReport->update([
            'status' => 'reviewed',
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);

        return back()->with('status', 'Equipment condition report reviewed. Update the inventory status if maintenance is needed.');
    }

    public function destroyCategory(EquipmentCategory $category): RedirectResponse
    {
        abort_if($category->is_system, 403, 'Suggested categories cannot be removed.');
        abort_if(
            Equipment::query()->where('category', $category->name)->exists(),
            422,
            'This category is used by equipment and cannot be removed.',
        );

        $category->delete();

        return back()->with('status', 'Equipment category removed.');
    }

    public function void(Request $request, Equipment $equipment): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ]);

        DB::transaction(function () use ($request, $equipment, $validated): void {
            $equipment = Equipment::query()->whereKey($equipment->id)->lockForUpdate()->firstOrFail();
            abort_if($equipment->voided_at !== null, 422, 'This equipment is already voided.');
            abort_if($equipment->borrowed_quantity > 0, 422, 'Borrowed equipment cannot be voided.');
            abort_if(
                $equipment->requests()->whereIn('status', ['pending', 'reserved', 'borrowed'])->exists(),
                422,
                'Equipment with active requests or reservations cannot be voided.',
            );

            $equipment->update([
                'void_previous_availability_status' => $equipment->availability_status,
                'availability_status' => 'unavailable',
                'is_public' => false,
                'voided_at' => now(),
                'voided_by' => $request->user()->id,
                'void_reason' => trim($validated['reason']),
                'void_previous_is_public' => $equipment->is_public,
            ]);
        });

        return back()->with('status', 'Equipment was voided and can be restored from the voided equipment list.');
    }

    public function restore(Equipment $equipment): RedirectResponse
    {
        abort_if($equipment->voided_at === null, 422, 'This equipment is not voided.');

        $equipment->update([
            'availability_status' => $equipment->void_previous_availability_status ?: 'available',
            'is_public' => $equipment->void_previous_is_public ?? true,
            'voided_at' => null,
            'voided_by' => null,
            'void_reason' => null,
            'void_previous_availability_status' => null,
            'void_previous_is_public' => null,
        ]);

        return back()->with('status', 'Equipment was restored to inventory.');
    }

    private function notifyEquipmentUsers(Equipment $equipment): void
    {
        $recipients = User::query()
            ->where('account_status', 'active')
            ->where(function (Builder $query): void {
                $query->whereIn('role', ['staff', 'department_user'])
                    ->orWhereHas('assignedRole', fn (Builder $roleQuery) => $roleQuery->whereIn('slug', ['staff', 'department_user']));
            })
            ->get();

        foreach ($recipients as $recipient) {
            $isDepartmentUser = $recipient->hasRole('department_user');
            $recipient->notify(new EquipmentWorkflowNotification(
                'New equipment added',
                $equipment->name.' is now available in the equipment inventory.',
                route($isDepartmentUser ? 'department.equipment' : 'staff.equipment'),
                ['type' => 'equipment_added', 'equipment_id' => $equipment->id],
            ));
        }
    }
}
