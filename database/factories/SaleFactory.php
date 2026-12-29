<?php

namespace Database\Factories;

use App\Models\Import;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Sale>
 */
class SaleFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tid' => strtoupper(fake()->unique()->bothify('TID##########??')),
            'sale_date' => '2026-12-15',
            'sale_time' => fake()->time('H:i'),
            'payment_method' => 'Crédito à vista',
            'installments' => null,
            'card_brand' => 'Visa',
            'gross_amount' => '100.00',
            'import_id' => Import::factory(),
        ];
    }

    /** Venda já lançada por esta pessoa, com o turno do perfil dela. */
    public function reconciledBy(User $user): static
    {
        return $this->state(fn () => [
            'reconciled_at' => now(),
            'reconciled_by_id' => $user->id,
            'reconciled_by_name' => $user->name,
            'reconciled_shift' => $user->role->shift(),
        ]);
    }
}
