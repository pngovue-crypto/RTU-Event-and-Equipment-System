<?php

namespace App\Http\Controllers;

use App\Models\Equipment;
use App\Support\AccountActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EquipmentRequestController extends Controller
{
    public function create(Equipment $equipment): View
    {
        abort_unless($equipment->is_public, 404);
        abort_if($equipment->availability_status === 'unavailable' || $equipment->quantity < 1, 404);

        return view('public.equipment.request', ['equipment' => $equipment]);
    }

    public function store(Request $request, Equipment $equipment, AccountActivityLogger $activityLogger): RedirectResponse
    {
        abort_unless($equipment->is_public, 404);
        abort_if($equipment->availability_status === 'unavailable' || $equipment->quantity < 1, 404);

        $validated = $request->validate([
            'quantity' => ['required', 'integer', 'min:1', 'max:'.$equipment->quantity],
            'needed_on' => ['required', 'date', 'after_or_equal:today'],
            'purpose' => ['required', 'string', 'min:10', 'max:1000'],
        ]);

        $equipmentRequest = $request->user()->equipmentRequests()->create([
            ...$validated,
            'equipment_id' => $equipment->id,
        ]);
        $activityLogger->record(
            $request,
            $request->user(),
            'Equipment Request Submitted',
            "Requested {$equipmentRequest->quantity} {$equipment->name}.",
            $equipmentRequest,
        );

        return redirect()->route('equipment.show', $equipment)
            ->with('status', 'Your equipment request was submitted for review.');
    }
}
