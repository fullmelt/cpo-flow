<?php

use App\Support\Perfis;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Importação de despesas por planilha: um registro por planilha importada
 * (só inclusão) e, na despesa, de qual planilha ela veio.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('planilhas_importadas', function (Blueprint $table) {
            $table->id();
            $table->string('nome_arquivo');
            $table->string('arquivo')->nullable();
            $table->unsignedInteger('linhas');
            $table->unsignedInteger('despesas_criadas');
            $table->unsignedInteger('despesas_pagas');
            $table->unsignedInteger('linhas_ignoradas');
            $table->json('cadastros_criados')->nullable();
            $table->json('ignoradas')->nullable();
            $table->foreignId('importado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });

        Schema::table('despesas', function (Blueprint $table) {
            $table->foreignId('planilha_importada_id')->nullable()->after('recorrencia_id')
                ->constrained('planilhas_importadas')->nullOnDelete();
        });

        Perfis::sincronizar();
    }

    public function down(): void
    {
        Schema::table('despesas', function (Blueprint $table) {
            $table->dropConstrainedForeignId('planilha_importada_id');
        });

        Schema::dropIfExists('planilhas_importadas');
    }
};
