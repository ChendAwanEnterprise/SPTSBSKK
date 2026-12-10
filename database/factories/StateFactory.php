<?php

namespace Database\Factories;

use App\Models\State;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<State>
 */
class StateFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'XX-'.fake()->unique()->numerify('###'),
            'name' => 'Negeri '.fake()->unique()->lexify('??????'),
        ];
    }
}
