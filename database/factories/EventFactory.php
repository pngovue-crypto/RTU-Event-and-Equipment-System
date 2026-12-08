<?php

namespace Database\Factories;

use App\Models\Event;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Event>
 */
class EventFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $title = fake()->randomElement([
            'University Academic Forum',
            'Department Symposium',
            'Student Leadership Assembly',
        ]);

        return [
            'title' => $title,
            'slug' => Str::slug($title.'-'.fake()->unique()->randomNumber(5)),
            'description' => 'An approved university event for academic departments and institutional programs.',
            'category' => 'Academic',
            'organizing_department' => fake()->randomElement(['College of Engineering', 'College of Arts and Sciences']),
            'venue' => fake()->randomElement(['University Auditorium', 'Academic Hall']),
            'starts_at' => now()->addDays(7),
            'ends_at' => now()->addDays(7)->addHours(3),
            'miso_approved' => true,
            'is_published' => true,
            'approved_at' => now(),
        ];
    }
}
