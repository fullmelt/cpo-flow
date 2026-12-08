<?php

namespace App\Console\Commands;

use App\Exceptions\OperacaoInvalida;
use App\Faturas\ReceptorDeFaturas;
use App\Integracoes\FalhaNaIntegracao;
use Illuminate\Console\Command;

class BuscarFaturas extends Command
{
    protected $signature = 'cpo:buscar-faturas';

    protected $description = 'Traz os PDFs novos da pasta do Google Drive e manda ler cada fatura';

    public function handle(ReceptorDeFaturas $receptor): int
    {
        $retomadas = $receptor->retomarParadas();

        if ($retomadas > 0) {
            $this->info("Leituras retomadas: {$retomadas}.");
        }

        try {
            $resultado = $receptor->buscarNoDrive();
        } catch (OperacaoInvalida $aviso) {
            // Integração desligada não é erro: só não há o que buscar.
            $this->line($aviso->getMessage());

            return self::SUCCESS;
        } catch (FalhaNaIntegracao $falha) {
            $this->error($falha->getMessage());

            return self::FAILURE;
        }

        $this->info(ReceptorDeFaturas::descrever($resultado));

        foreach ($resultado['erros'] as $erro) {
            $this->warn($erro);
        }

        return self::SUCCESS;
    }
}
