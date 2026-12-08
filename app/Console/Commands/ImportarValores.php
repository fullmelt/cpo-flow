<?php

namespace App\Console\Commands;

use App\Integracoes\ImportadorDeValor;
use Illuminate\Console\Command;

class ImportarValores extends Command
{
    protected $signature = 'cpo:importar-valores';

    protected $description = 'Busca nas integrações o valor das despesas aguardando valor de meses já encerrados';

    public function handle(ImportadorDeValor $importador): int
    {
        $resultado = $importador->importarPendentes();

        $this->info("Valores importados: {$resultado['importadas']}.");

        foreach ($resultado['falhas'] as $falha) {
            $this->warn($falha);
        }

        return self::SUCCESS;
    }
}
