<?php

namespace App\Jobs;

use App\Enums\SituacaoFatura;
use App\Faturas\FalhaNaLeitura;
use App\Faturas\LeitorDeFaturas;
use App\Models\FaturaRecebida;
use App\Support\Arquivos;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Lê uma fatura recebida e decide o destino dela. Roda na fila (serviço "worker").
 */
class LerFatura implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** Segundos de espera antes de cada nova tentativa. */
    private const ESPERA = [60, 300];

    public function __construct(public FaturaRecebida $fatura) {}

    public function handle(LeitorDeFaturas $leitor): void
    {
        $fatura = $this->fatura->fresh();

        if ($fatura === null || $fatura->situacao !== SituacaoFatura::Recebida) {
            return;
        }

        try {
            $pdf = $fatura->caminho ? Arquivos::disco()->get($fatura->caminho) : null;

            if ($pdf === null) {
                throw new FalhaNaLeitura('O arquivo da fatura não foi encontrado. Coloque-o de novo na pasta.', definitiva: true);
            }

            $fatura->registrarLeitura($leitor->ler($pdf, $fatura->nome_arquivo));
        } catch (FalhaNaLeitura $falha) {
            // Na fila "sync" (testes, ambiente local) não existe nova tentativa.
            $ultima = $falha->definitiva
                || $this->job === null
                || $this->job->getConnectionName() === 'sync'
                || $this->attempts() >= $this->tries;

            if ($ultima) {
                $fatura->marcarFalha($falha->getMessage());

                return;
            }

            $this->release(self::ESPERA[$this->attempts() - 1] ?? 300);
        }
    }

    public function failed(?Throwable $erro): void
    {
        $this->fatura->fresh()?->marcarFalha('Erro inesperado na leitura. Use "Ler de novo"; se repetir, avise o suporte.');
    }
}
