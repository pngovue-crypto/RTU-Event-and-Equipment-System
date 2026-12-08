<?php

namespace Tests\Feature;

use App\Models\Equipment;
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
            ->assertSee('Date Added')
            ->assertSee('Category')
            ->assertSee('Status')
            ->assertSee('Mobile Projector')
            ->assertSee('data-live-search', false)
            ->assertSee('Add Equipment')
            ->assertSee('data-equipment-modal', false);

        $this->from(route('staff.equipment'))
            ->post(route('staff.equipment.store'), [
                'name' => 'Document Camera',
                'description' => 'Portable document camera for classroom use.',
                'category' => 'Audio-Visual',
                'quantity' => 3,
                'condition' => 'Good',
                'availability_status' => 'available',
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
            ->assertSee('Under maintenance');
    }

    public function test_equipment_search_filters_records_and_uses_live_search_without_a_search_button(): void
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
            'available_quantity' => 2,
        ]);

        $this->actingAs($admin)
            ->get(route('staff.equipment', ['search' => 'Mobile']))
            ->assertOk()
            ->assertSee('Mobile Projector')
            ->assertDontSee('Desktop Printer')
            ->assertSee('data-live-search', false)
            ->assertDontSee('Search</button>', false)
            ->assertViewHas('equipmentStats', fn (array $stats): bool => $stats['total_items'] === 2
                && $stats['available_units'] === 3
                && $stats['maintenance_items'] === 1);
    }
}
