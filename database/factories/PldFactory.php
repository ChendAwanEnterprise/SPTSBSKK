<?php

namespace Database\Factories;

use App\Models\Pld;
use App\Models\School;
use App\Models\Sport;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Pld>
 */
class PldFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => null,
            'school_id' => School::factory(),
            'sport_id' => Sport::factory(),
            'is_active' => true,
        ];
    }
}
