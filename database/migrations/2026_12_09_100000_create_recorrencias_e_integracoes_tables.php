<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 3: despesas recorrentes, integrações com sistemas de terceiros e o
 * histórico de importações de valor.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Modelo de despesa que se repete todo mês. Gera uma despesa por competência.
        Schema::create('recorrencias', function (Blueprint $table) {
            $table->id();
            $table->string('descricao');
            $table->foreignId('fornecedor_id')->nullable()->constrained('fornecedores')->restrictOnDelete();
            $table->foreignId('categoria_id')->constrained('categorias')->restrictOnDelete();
            $table->foreignId('centro_custo_id')->nullable()->constrained('centros_custo')->restrictOnDelete();
            $table->string('tipo_valor', 20);
            $table->bigInteger('valor_centavos')->nullable();
            $table->string('integracao', 40)->nullable();
            $table->unsignedTinyInteger('dia_vencimento');
            $table->unsignedTinyInteger('meses_apos_competencia')->default(0);
            $table->date('inicio');
            $table->date('fim')->nullable();
            $table->text('observacoes')->nullable();
            $table->boolean('ativa')->default(true);
            $table->foreignId('criado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('despesas', function (Blueprint $table) {
            $table->foreignId('recorrencia_id')->nullable()->after('id')->constrained('recorrencias')->restrictOnDelete();
            // Uma despesa por recorrência e competência: gerar de novo não duplica.
            $table->unique(['recorrencia_id', 'competencia']);
        });

        // Uma linha por conector (CloudTalk...). Credenciais criptografadas com a APP_KEY.
        Schema::create('integracoes', function (Blueprint $table) {
            $table->id();
            $table->string('chave', 40)->unique();
            $table->boolean('ativa')->default(false);
            $table->text('credenciais')->nullable();
            $table->json('configuracao')->nullable();
            $table->timestamps();
        });

        // Cada tentativa de buscar um valor numa integração, com sucesso ou falha. Só inclusão.
        Schema::create('importacoes', function (Blueprint $table) {
            $table->id();
            $table->string('integracao', 40)->index();
            $table->foreignId('despesa_id')->constrained('despesas')->restrictOnDelete();
            $table->date('competencia');
            $table->string('situacao', 20);
            $table->string('moeda', 3)->nullable();
            $table->bigInteger('valor_original_centavos')->nullable();
            $table->decimal('cotacao', 12, 4)->nullable();
            $table->date('data_cotacao')->nullable();
            $table->decimal('acrescimo_percentual', 6, 2)->nullable();
            $table->bigInteger('valor_centavos')->nullable();
            $table->json('detalhes')->nullable();
            $table->text('erro')->nullable();
            $table->foreignId('executado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('importacoes');
        Schema::dropIfExists('integracoes');

        Schema::table('despesas', function (Blueprint $table) {
            $table->dropUnique(['recorrencia_id', 'competencia']);
            $table->dropConstrainedForeignId('recorrencia_id');
        });

        Schema::dropIfExists('recorrencias');
    }
};
