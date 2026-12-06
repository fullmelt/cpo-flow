<?php

namespace App\Console\Commands;

use App\Support\Perfis;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('cpo:sincronizar-perfis')]
#[Description('Cria e ajusta os perfis e permissões definidos em App\Support\Perfis (roda a cada deploy)')]
class SincronizarPerfis extends Command
{
    public function handle(): int
    {
        Perfis::sincronizar();

        $this->components->info('Perfis e permissões sincronizados.');

        return self::SUCCESS;
    }
}
