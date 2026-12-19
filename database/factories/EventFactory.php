<?php

namespace Database\Factories;

use App\Models\Event;
use Illuminate\Database\Eloquent\Factories\Factory;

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
        $date = fake()->dateTimeBetween('+2 days', '+45 days')->format('Y-m-d');

        return [
            'title' => fake()->sentence(4),
            'category' => fake()->randomElement(Event::CATEGORIES),
            'description' => fake()->paragraph(3),
            'image' => null,
            'date' => $date,
            'start_time' => '09:00:00',
            'end_time' => '12:00:00',
            'location' => 'NUM Campus - Room '.fake()->numberBetween(101, 410),
            'seats' => fake()->numberBetween(30, 150),
        ];
    }

    /**
     * Indicate that the event has already finished.
     */
    public function completed(): static
    {
        return $this->state(fn (array $attributes) => [
            'date' => now()->subDays(fake()->numberBetween(2, 20))->format('Y-m-d'),
            'start_time' => '08:00:00',
            'end_time' => '11:00:00',
        ]);
    }
}
