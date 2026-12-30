<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lembretes de aprovação: quando a pessoa recebeu o último (no máximo um por
 * dia) e quando os administradores foram avisados de uma despesa parada.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->date('lembrete_aprovacao_enviado_em')->nullable()->after('aviso_vencimento_enviado_em');
        });

        Schema::table('despesas', function (Blueprint $table) {
            $table->timestamp('aprovacao_escalada_em')->nullable()->after('aprovacao_pedida_em');
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('lembrete_aprovacao_enviado_em'));
        Schema::table('despesas', fn (Blueprint $table) => $table->dropColumn('aprovacao_escalada_em'));
    }
};
