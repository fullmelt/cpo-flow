<?php

namespace Database\Factories;

use App\Models\Categoria;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Categoria>
 */
class CategoriaFactory extends Factory
{
    public function definition(): array
    {
        return [
            'nome' => fake()->randomElement(['Software', 'Telefonia', 'Aluguel', 'Marketing', 'Impostos', 'Serviços', 'Viagens', 'Energia']).' '.fake()->unique()->numberBetween(1, 99999),
            'ativo' => true,
        ];
    }
}
