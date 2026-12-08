<?php

namespace App\Console\Commands;

use App\Models\Recorrencia;
use Illuminate\Console\Command;

class GerarRecorrencias extends Command
{
    protected $signature = 'cpo:gerar-recorrencias';

    protected $description = 'Cria as despesas das recorrências ativas até o mês que vem (não duplica)';

    public function handle(): int
    {
        $total = 0;

        Recorrencia::query()->ativas()->each(function (Recorrencia $recorrencia) use (&$total) {
            $total += $recorrencia->gerarDespesas();
        });

        $this->info("Despesas criadas: {$total}.");

        return self::SUCCESS;
    }
}
