<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Faturas em PDF que chegam de fora (pasta do Google Drive), o que foi lido de
 * cada uma e o destino: lançada numa despesa, para conferir ou descartada.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('faturas_recebidas', function (Blueprint $table) {
            $table->id();
            $table->string('origem', 30);
            // Identificador do arquivo na origem (ID do Drive): o mesmo arquivo não entra duas vezes.
            $table->string('arquivo_id', 120);
            $table->string('nome_arquivo');
            $table->string('caminho')->nullable();
            $table->char('hash', 64)->nullable()->index();
            $table->unsignedBigInteger('tamanho')->default(0);
            $table->string('situacao', 20)->index();
            // Por que foi para conferência, foi descartada ou falhou.
            $table->text('motivo')->nullable();

            // O que foi lido do documento.
            $table->string('fornecedor_nome')->nullable();
            $table->string('fornecedor_documento', 20)->nullable();
            $table->bigInteger('valor_centavos')->nullable();
            $table->date('vencimento')->nullable();
            $table->date('competencia')->nullable();
            $table->string('numero_documento', 60)->nullable();
            $table->string('linha_digitavel', 60)->nullable();
            $table->string('observacao', 500)->nullable();
            $table->timestamp('lida_em')->nullable();

            $table->foreignId('fornecedor_id')->nullable()->constrained('fornecedores')->nullOnDelete();
            $table->foreignId('despesa_id')->nullable()->constrained('despesas')->restrictOnDelete();
            // Quem conferiu. Nulo com situação "lançada" quer dizer que o sistema lançou sozinho.
            $table->foreignId('resolvida_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolvida_em')->nullable();
            $table->timestamps();

            $table->unique(['origem', 'arquivo_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('faturas_recebidas');
    }
};
