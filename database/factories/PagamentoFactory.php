<?php

namespace Database\Factories;

use App\Models\Pagamento;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Use Despesa::registrarPagamento() nos testes de regra; esta factory é só
 * para montar cenários de tela.
 *
 * @extends Factory<Pagamento>
 */
class PagamentoFactory extends Factory
{
    public function definition(): array
    {
        return [
            'pago_em' => today(),
            'valor_centavos' => fake()->numberBetween(1_000, 500_000),
        ];
    }
}
