<?php

namespace Tests\Support;

use App\Faturas\FalhaNaLeitura;
use App\Faturas\LeitorDeFaturas;
use App\Faturas\LeituraDeFatura;

/**
 * Leitor de faturas para os testes: devolve a leitura combinada, sem chamar a API.
 */
final class LeitorFalso implements LeitorDeFaturas
{
    public int $chamadas = 0;

    public function __construct(private LeituraDeFatura|FalhaNaLeitura $resultado) {}

    /**
     * @param  array<string, mixed>  $dados  Mesmos campos que o modelo devolve.
     */
    public static function que(array $dados): self
    {
        return new self(LeituraDeFatura::deResposta($dados + [
            'eh_cobranca' => true,
            'fornecedor_nome' => 'Operadora Exemplo S.A.',
            'fornecedor_documento' => '11.222.333/0001-81',
            'valor_total' => '487.90',
            'vencimento' => '2026-12-15',
            'competencia' => '2026-11',
            'numero_documento' => 'FAT-123',
            'linha_digitavel' => null,
            'observacao' => null,
        ]));
    }

    public function ler(string $pdf, string $nomeDoArquivo): LeituraDeFatura
    {
        $this->chamadas++;

        return $this->resultado instanceof FalhaNaLeitura ? throw $this->resultado : $this->resultado;
    }
}
