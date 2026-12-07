<?php

namespace Database\Factories;

use App\Models\CentroCusto;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CentroCusto>
 */
class CentroCustoFactory extends Factory
{
    public function definition(): array
    {
        return [
            'codigo' => fake()->unique()->numerify('CC-###'),
            'nome' => fake()->randomElement(['Comercial', 'Administrativo', 'Tecnologia', 'Atendimento']),
            'ativo' => true,
        ];
    }
}
