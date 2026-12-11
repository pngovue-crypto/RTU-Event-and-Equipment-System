<?php

namespace Tests\Feature;

use App\Models\Equipment;
use App\Models\EquipmentConditionReport;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EquipmentAdminManagementTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A basic feature test example.
     */
    public function test_example(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
    }

    public function test_equipment_management_renders_responsive_records_and_keeps_new_equipment_on_the_same_page(): void
    {
        $this->seed();
        $admin = User::where('is_initial_admin', true)->firstOrFail();

        Equipment::factory()->create([
            'name' => 'Mobile Projector',
            'slug' => 'mobile-projector',
        ]);

        $this->actingAs($admin)
            ->get(route('staff.equipment'))
            ->assertOk()
            ->assertSee('Equipment Records')
            ->assertSee('Equipment ID')
            ->assertSee('Description')
            ->assertSee('Date Added')
            ->assertSee('Category')
            ->assertSee('Status')
            ->assertSee('Mobile Projector')
            ->assertSee('Search equipment...')
            ->assertSee('Add Equipment')
            ->assertSee('data-equipment-modal', false);

        $this->from(route('staff.equipment'))
            ->post(route('staff.equipment.store'), [
                'name' => 'Document Camera',
                'description' => 'Portable document camera for classroom use.',
                'category' => 'Audio-Visual Equipment',
                'quantity' => 3,
            ])
            ->assertRedirect(route('staff.equipment'));

        $this->assertDatabaseHas('equipment', [
            'name' => 'Document Camera',
            'quantity' => 3,
            'available_quantity' => 3,
        ]);
    }

    public function test_equipment_list_keeps_table_headers_visible_when_inventory_is_empty(): void
    {
        $this->seed();
        $admin = User::where('is_initial_admin', true)->firstOrFail();

        $this->actingAs($admin)
            ->get(route('staff.equipment'))
            ->assertOk()
            ->assertSee('Equipment ID')
            ->assertSee('Equipment')
            ->assertSee('Category')
            ->assertSee('Date Added')
            ->assertSee('Status')
            ->assertSee('No equipment found')
            ->assertSee('Total equipment')
            ->assertSee('Available units')
            ->assertSee('Maintenance')
            ->assertSee('Under maintenance');
    }

    public function test_equipment_search_filters_records_and_offers_automatic_filter_controls(): void
    {
        $this->seed();
        $admin = User::where('is_initial_admin', true)->firstOrFail();
        Equipment::factory()->create([
            'name' => 'Mobile Projector',
            'slug' => 'mobile-projector',
            'availability_status' => 'available',
            'available_quantity' => 3,
        ]);
        Equipment::factory()->create([
            'name' => 'Desktop Printer',
            'slug' => 'desktop-printer',
            'availability_status' => 'maintenance',
            'quantity' => 1,
            'available_quantity' => 0,
            'borrowed_quantity' => 0,
            'maintenance_quantity' => 1,
        ]);

        $this->actingAs($admin)
            ->get(route('staff.equipment', ['search' => 'Mobile']))
            ->assertOk()
            ->assertSee('Mobile Projector')
            ->assertDontSee('Desktop Printer')
            ->assertSee('name="search"', false)
            ->assertSee('data-equipment-auto-filter', false)
            ->assertSee('data-equipment-report-open', false)
            ->assertDontSee('equipment-filter-submit', false)
            ->assertViewHas('equipmentStats', fn (array $stats): bool => $stats['total_items'] === 2
                && $stats['available_units'] === 3
                && $stats['maintenance_items'] === 1);
    }

    public function test_admin_can_edit_maintenance_quantity_and_available_units(): void
    {
        $this->seed();
        $admin = User::where('is_initial_admin', true)->firstOrFail();
        $equipment = Equipment::factory()->create([
            'quantity' => 5,
            'available_quantity' => 5,
            'borrowed_quantity' => 0,
            'maintenance_quantity' => 0,
        ]);

        $this->actingAs($admin)
            ->put(route('admin.equipment.update', $equipment), [
                'name' => $equipment->name,
                'description' => 'Updated inventory description.',
                'category' => 'Audio-Visual Equipment',
                'quantity' => 5,
                'maintenance_quantity' => 2,
                'condition' => 'Needs Maintenance',
                'availability_status' => 'available',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('equipment', [
            'id' => $equipment->id,
            'maintenance_quantity' => 2,
            'available_quantity' => 3,
            'condition' => 'Needs Maintenance',
        ]);

        $this->put(route('admin.equipment.update', $equipment), [
            'name' => $equipment->name,
            'description' => 'Updated inventory description.',
            'category' => 'Audio-Visual Equipment',
            'quantity' => 5,
            'maintenance_quantity' => 0,
            'condition' => 'Damaged',
            'availability_status' => 'available',
        ])->assertRedirect();

        $this->assertDatabaseHas('equipment', [
            'id' => $equipment->id,
            'maintenance_quantity' => 5,
            'available_quantity' => 0,
            'availability_status' => 'maintenance',
        ]);
    }

    public function test_staff_condition_report_waits_for_admin_review_without_changing_inventory(): void
    {
        $this->seed();
        $admin = User::where('is_initial_admin', true)->firstOrFail();
        $staffRole = Role::query()->where('slug', 'staff')->firstOrFail();
        $staff = User::factory()->create([
            'name' => 'MISO Reporter',
            'role' => 'staff',
            'role_id' => $staffRole->id,
            'status' => 'active',
            'account_status' => 'active',
            'must_change_password' => false,
        ]);
        $equipment = Equipment::factory()->create([
            'availability_status' => 'available',
            'condition' => 'Good',
            'available_quantity' => 4,
            'quantity' => 4,
        ]);

        $this->actingAs($staff)
            ->from(route('staff.equipment'))
            ->post(route('staff.equipment-condition-reports.store', $equipment), [
                'reason' => 'Damaged',
                'note' => 'The casing is cracked.',
            ])
            ->assertRedirect(route('staff.equipment'));

        $report = EquipmentConditionReport::query()->firstOrFail();
        $this->assertSame('pending', $report->status);
        $this->assertSame('available', $equipment->fresh()->availability_status);
        $this->assertSame('Good', $equipment->fresh()->condition);
        $this->assertSame(4, $equipment->fresh()->available_quantity);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $admin->id,
            'notifiable_type' => User::class,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.equipment'))
            ->assertOk()
            ->assertSee('Equipment Condition Reports')
            ->assertSee('1 pending equipment reports')
            ->assertSee('The casing is cracked.');

        $this->patch(route('admin.equipment-condition-reports.review', $report))
            ->assertRedirect();

        $this->assertDatabaseHas('equipment_condition_reports', [
            'id' => $report->id,
            'status' => 'reviewed',
            'reviewed_by' => $admin->id,
        ]);
        $this->assertSame('available', $equipment->fresh()->availability_status);
    }
}
