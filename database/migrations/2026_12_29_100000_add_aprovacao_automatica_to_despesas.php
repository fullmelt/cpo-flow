<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Aprovação automática (recorrência com valor perto do anterior) e o momento
 * em que a despesa entrou na fila, para medir quanto tempo a aprovação leva.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('despesas', function (Blueprint $table) {
            $table->boolean('aprovacao_automatica')->default(false)->after('aprovacao_em');
            $table->timestamp('aprovacao_pedida_em')->nullable()->after('aprovacao_automatica');
        });

        // As que já esperam: a última alteração é a melhor estimativa de quando entraram na fila.
        DB::table('despesas')
            ->where('aprovacao', 'pendente')
            ->update(['aprovacao_pedida_em' => DB::raw('updated_at')]);
    }

    public function down(): void
    {
        Schema::table('despesas', function (Blueprint $table) {
            $table->dropColumn(['aprovacao_automatica', 'aprovacao_pedida_em']);
        });
    }
};
