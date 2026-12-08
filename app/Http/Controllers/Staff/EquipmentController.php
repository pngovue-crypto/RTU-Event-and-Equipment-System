<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Equipment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class EquipmentController extends Controller
{
    public function index(Request $request): View
    {
        $equipmentStats = [
            'total_items' => Equipment::query()->count(),
            'available_units' => Equipment::query()
                ->where('availability_status', 'available')
                ->sum('available_quantity'),
            'maintenance_items' => Equipment::query()->where('availability_status', 'maintenance')->count(),
        ];

        $equipment = Equipment::query()
            ->when($request->filled('search'), fn ($query) => $query->where('name', 'like', '%'.$request->string('search').'%'))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('staff.equipment', compact('equipment', 'equipmentStats'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'description' => ['required', 'string', 'max:2000'],
            'category' => ['required', 'string', 'max:100'],
            'quantity' => ['required', 'integer', 'min:1'],
            'condition' => ['required', 'string', 'max:100'],
            'availability_status' => ['required', 'in:available,borrowed,reserved,maintenance,unavailable'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ]);

        $imagePath = null;
        if ($request->hasFile('image')) {
            $imagePath = $request->file('image')->store('equipment', 'public');
        }

        Equipment::create([
            ...$validated,
            'slug' => Str::slug($validated['name']).'-'.Str::lower(Str::random(6)),
            'available_quantity' => $validated['quantity'],
            'borrowed_quantity' => 0,
            'image_path' => $imagePath,
            'is_public' => true,
        ]);

        return back()->with('status', 'Equipment added.');
    }

    public function update(Request $request, Equipment $equipment): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'description' => ['required', 'string', 'max:2000'],
            'category' => ['required', 'string', 'max:100'],
            'quantity' => ['required', 'integer', 'min:'.$equipment->borrowed_quantity],
            'condition' => ['required', 'string', 'max:100'],
            'availability_status' => ['required', 'in:available,borrowed,reserved,maintenance,unavailable'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ]);

        $availableQuantity = max(0, $validated['quantity'] - $equipment->borrowed_quantity);
        $update = [
            ...$validated,
            'available_quantity' => $availableQuantity,
        ];
        if ($request->hasFile('image')) {
            $update['image_path'] = $request->file('image')->store('equipment', 'public');
        }
        $equipment->update($update);

        return back()->with('status', 'Equipment updated.');
    }

    public function archive(Equipment $equipment): RedirectResponse
    {
        abort_if($equipment->borrowed_quantity > 0, 422, 'Borrowed equipment cannot be archived.');
        $equipment->update([
            'availability_status' => 'unavailable',
            'is_public' => false,
        ]);

        return back()->with('status', 'Equipment archived.');
    }
}
