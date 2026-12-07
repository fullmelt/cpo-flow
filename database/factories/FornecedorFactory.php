<?php

namespace Database\Factories;

use App\Models\Fornecedor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Fornecedor>
 */
class FornecedorFactory extends Factory
{
    public function definition(): array
    {
        return [
            'nome' => fake()->company(),
            'documento' => fake()->numerify('##.###.###/0001-##'),
            'email' => fake()->companyEmail(),
            'ativo' => true,
        ];
    }
}
