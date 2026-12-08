<?php

namespace Database\Factories;

use App\Models\Equipment;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Equipment>
 */
class EquipmentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->randomElement(['LCD Projector', 'Portable Speaker', 'Foldable Table']);

        return [
            'name' => $name,
            'slug' => Str::slug($name.'-'.fake()->unique()->randomNumber(5)),
            'description' => 'University equipment available for approved academic events and institutional activities.',
            'category' => 'Audio-Visual',
            'availability_status' => 'available',
            'quantity' => fake()->numberBetween(1, 10),
            'is_public' => true,
        ];
    }
}
