<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Aviso de vencimento por e-mail, escolhido por cada pessoa em Minha conta:
 * com quantos dias de antecedência (vazio = não recebe) e o dia do último envio,
 * para não mandar duas vezes no mesmo dia.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedTinyInteger('aviso_vencimento_dias')->nullable()->after('ativo');
            $table->date('aviso_vencimento_enviado_em')->nullable()->after('aviso_vencimento_dias');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['aviso_vencimento_dias', 'aviso_vencimento_enviado_em']);
        });
    }
};
