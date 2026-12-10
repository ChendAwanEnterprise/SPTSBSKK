<?php

namespace Database\Factories;

use App\Models\District;
use App\Models\School;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<School>
 */
class SchoolFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->bothify('???####'),
            'name' => 'Sekolah Kebangsaan '.fake()->city(),
            'district_id' => District::factory(),
            'state_id' => fn (array $attributes) => District::query()->whereKey($attributes['district_id'])->value('state_id'),
            'level' => 'rendah',
            'type' => 'SK',
            'is_active' => true,
        ];
    }
}
