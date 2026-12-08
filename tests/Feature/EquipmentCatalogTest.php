<?php

namespace Tests\Feature;

use App\Models\Equipment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EquipmentCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_equipment_page_shows_public_empty_state_without_records(): void
    {
        $this->get('/equipment')
            ->assertOk()
            ->assertSee('School Equipment Catalog')
            ->assertSee('No Equipment Available Yet');
    }

    public function test_equipment_page_filters_public_records_and_shows_details(): void
    {
        $projector = Equipment::factory()->create([
            'name' => 'LCD Projector',
            'category' => 'Audio-Visual',
            'availability_status' => 'available',
            'quantity' => 4,
        ]);

        Equipment::factory()->create([
            'name' => 'Private Speaker',
            'is_public' => false,
        ]);

        $this->get('/equipment?q=LCD&category=Audio-Visual&status=available')
            ->assertOk()
            ->assertSee('LCD Projector')
            ->assertDontSee('Private Speaker');

        $this->get(route('equipment.show', $projector))
            ->assertOk()
            ->assertSee('LCD Projector')
            ->assertSee('Available quantity');
    }

    public function test_private_equipment_details_return_not_found(): void
    {
        $equipment = Equipment::factory()->create(['is_public' => false]);

        $this->get(route('equipment.show', $equipment))->assertNotFound();
    }
}
