<?php

namespace Database\Factories;

use App\Enums\Shift;
use App\Models\Import;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Import>
 */
class ImportFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'user_name' => fake()->name(),
            'shift' => Shift::Faturamento,
            'filename' => 'cielo.xlsx',
        ];
    }
}
