<?php

namespace Database\Factories;

use App\Enums\TipoContaPagamento;
use App\Models\ContaPagamento;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ContaPagamento>
 */
class ContaPagamentoFactory extends Factory
{
    public function definition(): array
    {
        return [
            'nome' => 'Conta '.fake()->numerify('####-#'),
            'tipo' => TipoContaPagamento::ContaBancaria,
            'ativo' => true,
        ];
    }
}
