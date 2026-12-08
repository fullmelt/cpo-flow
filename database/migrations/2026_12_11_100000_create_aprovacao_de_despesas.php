<?php

use App\Support\Perfis;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Perfis editáveis na tela (descrição de cada perfil), configurações gerais
 * (regras de aprovação) e a aprovação das despesas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->string('descricao')->nullable()->after('name');
        });

        Schema::create('configuracoes', function (Blueprint $table) {
            $table->id();
            $table->string('chave', 60)->unique();
            $table->json('valor')->nullable();
            $table->timestamps();
        });

        Schema::table('despesas', function (Blueprint $table) {
            // Vazio: a despesa não precisa de aprovação.
            $table->string('aprovacao', 20)->nullable()->index()->after('situacao');
            $table->foreignId('aprovacao_por')->nullable()->after('aprovacao')->constrained('users')->nullOnDelete();
            $table->timestamp('aprovacao_em')->nullable()->after('aprovacao_por');
            $table->text('motivo_recusa')->nullable()->after('aprovacao_em');
        });

        // Preenche a descrição dos perfis que já existem e cria o Aprovador.
        Perfis::sincronizar();
    }

    public function down(): void
    {
        Schema::table('despesas', function (Blueprint $table) {
            $table->dropConstrainedForeignId('aprovacao_por');
            $table->dropIndex(['aprovacao']);
            $table->dropColumn(['aprovacao', 'aprovacao_em', 'motivo_recusa']);
        });

        Schema::dropIfExists('configuracoes');

        Schema::table('roles', function (Blueprint $table) {
            $table->dropColumn('descricao');
        });
    }
};
