<?php

namespace Database\Factories;

use App\Models\Categoria;
use App\Models\Despesa;
use App\Models\Fornecedor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Despesa>
 */
class DespesaFactory extends Factory
{
    public function definition(): array
    {
        $vencimento = fake()->dateTimeBetween('+1 day', '+30 days');

        return [
            'descricao' => fake()->sentence(3),
            'fornecedor_id' => Fornecedor::factory(),
            'categoria_id' => Categoria::factory(),
            'valor_centavos' => fake()->numberBetween(1_000, 500_000),
            'vencimento' => $vencimento,
            'competencia' => $vencimento,
        ];
    }

    public function semValor(): static
    {
        return $this->state(fn () => ['valor_centavos' => null]);
    }

    public function vencida(int $dias = 5): static
    {
        return $this->state(fn () => [
            'vencimento' => today()->subDays($dias),
            'competencia' => today()->subDays($dias),
        ]);
    }
}
