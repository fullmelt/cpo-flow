<?php

namespace Database\Factories;

use App\Enums\TipoValorRecorrencia;
use App\Models\Categoria;
use App\Models\Recorrencia;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Recorrencia>
 */
class RecorrenciaFactory extends Factory
{
    public function definition(): array
    {
        return [
            'descricao' => fake()->words(2, true),
            'categoria_id' => Categoria::factory(),
            'tipo_valor' => TipoValorRecorrencia::Fixo,
            'valor_centavos' => fake()->numberBetween(10_000, 500_000),
            'dia_vencimento' => 10,
            'meses_apos_competencia' => 0,
            'inicio' => today()->startOfMonth(),
        ];
    }

    public function variavel(): static
    {
        return $this->state(fn () => ['tipo_valor' => TipoValorRecorrencia::Variavel]);
    }

    public function cloudTalk(): static
    {
        return $this->state(fn () => [
            'descricao' => 'CloudTalk',
            'tipo_valor' => TipoValorRecorrencia::Integracao,
            'integracao' => 'cloudtalk',
            'meses_apos_competencia' => 1,
        ]);
    }
}
