<?php

namespace App\Http\Controllers;

use App\Models\Equipment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class EquipmentRequestController extends Controller
{
    public function create(Equipment $equipment): RedirectResponse
    {
        abort_unless(auth()->user()?->hasRole('department_user'), 403);
        abort_unless($equipment->is_public && $equipment->voided_at === null, 404);

        return redirect()->route('department.equipment')->with('status', 'Use the equipment page in your department portal to submit a scheduled request.');
    }

    public function store(Request $request, Equipment $equipment): RedirectResponse
    {
        abort_unless($request->user()->hasRole('department_user'), 403);
        abort_unless($equipment->is_public && $equipment->voided_at === null, 404);

        return redirect()->route('department.equipment')->with('status', 'Use the equipment page in your department portal to submit a scheduled request.');
    }
}
