<?php

namespace Database\Factories;

use App\Enums\SituacaoFatura;
use App\Models\FaturaRecebida;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<FaturaRecebida>
 */
class FaturaRecebidaFactory extends Factory
{
    public function definition(): array
    {
        return [
            'origem' => FaturaRecebida::ORIGEM_DRIVE,
            'arquivo_id' => Str::random(28),
            'nome_arquivo' => 'fatura-'.fake()->numerify('####').'.pdf',
            'situacao' => SituacaoFatura::Recebida,
        ];
    }

    /**
     * Lida e esperando alguém conferir.
     */
    public function paraConferir(): static
    {
        return $this->state(fn () => [
            'situacao' => SituacaoFatura::ParaConferir,
            'motivo' => 'Nenhuma despesa aguardando valor.',
        ])->afterMaking(fn (FaturaRecebida $fatura) => $fatura->forceFill([
            'fornecedor_nome' => 'Operadora Exemplo S.A.',
            'fornecedor_documento' => '11222333000181',
            'valor_centavos' => 48790,
            'vencimento' => '2026-12-15',
            'competencia' => '2026-11-01',
            'numero_documento' => 'FAT-123',
            'lida_em' => now(),
        ]));
    }
}
