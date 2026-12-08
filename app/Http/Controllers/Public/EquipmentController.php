<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Equipment;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EquipmentController extends Controller
{
    public function index(Request $request): View
    {
            $validated = $request->validate([
                'q' => ['nullable', 'string', 'max:100'],
                'category' => ['nullable', 'string', 'max:100'],
                'status' => ['nullable', 'in:available,limited,unavailable'],
                'quantity' => ['nullable', 'in:1,more'],
                'sort' => ['nullable', 'in:name,quantity,newest'],
            ]);

            $equipment = Equipment::publicAvailable()
                ->when($validated['q'] ?? null, function ($query, string $search): void {
                    $query->where(function ($query) use ($search): void {
                        $query->where('name', 'like', "%{$search}%")
                            ->orWhere('description', 'like', "%{$search}%")
                            ->orWhere('category', 'like', "%{$search}%");
                    });
                })
                ->when($validated['category'] ?? null, fn ($query, string $category) => $query->where('category', $category))
                ->when($validated['status'] ?? null, fn ($query, string $status) => $query->where('availability_status', $status))
                ->when(($validated['quantity'] ?? null) === '1', fn ($query) => $query->where('quantity', 1))
                ->when(($validated['quantity'] ?? null) === 'more', fn ($query) => $query->where('quantity', '>', 1))
                ->when(($validated['sort'] ?? 'name') === 'name', fn ($query) => $query->orderBy('name'))
                ->when(($validated['sort'] ?? 'name') === 'quantity', fn ($query) => $query->orderByDesc('quantity'))
                ->when(($validated['sort'] ?? 'name') === 'newest', fn ($query) => $query->latest())
                ->paginate(12)
                ->withQueryString();

            $categories = Equipment::publicAvailable()->distinct()->whereNotNull('category')->orderBy('category')->pluck('category');

            return view('public.equipment.index', [
                'equipment' => $equipment,
                'categories' => $categories,
        ]);
    }

    public function show(Equipment $equipment): View
    {
        abort_unless($equipment->is_public, 404);

        return view('public.equipment.show', ['equipment' => $equipment]);
    }
}
