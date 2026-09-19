<?php

namespace Database\Factories;

use App\Models\CalendarEvent;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CalendarEvent> */
class CalendarEventFactory extends Factory
{
    protected $model = CalendarEvent::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'title' => fake()->sentence(3), 'type' => 'holiday', 'start_date' => now()->addWeek()->toDateString(), 'end_date' => now()->addWeek()->toDateString(), 'affects_training' => true, 'notes' => null];
    }
}
