<?php

use App\Support\Perfis;
use Illuminate\Database\Migrations\Migration;

/**
 * Cria os perfis e permissões na instalação. Depois disso, o deploy roda
 * `php artisan cpo:sincronizar-perfis`, que aplica qualquer mudança em App\Support\Perfis.
 */
return new class extends Migration
{
    public function up(): void
    {
        Perfis::sincronizar();
    }

    public function down(): void
    {
        // Os perfis saem junto com as tabelas de permissão.
    }
};
