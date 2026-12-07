<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Despesas e pagamentos. Valores em centavos (BIGINT). Nenhum dos dois é
 * apagado: despesa errada é cancelada, pagamento errado é estornado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('despesas', function (Blueprint $table) {
            $table->id();
            $table->string('descricao');
            $table->foreignId('fornecedor_id')->nullable()->constrained('fornecedores')->restrictOnDelete();
            $table->foreignId('categoria_id')->constrained('categorias')->restrictOnDelete();
            $table->foreignId('centro_custo_id')->nullable()->constrained('centros_custo')->restrictOnDelete();
            $table->bigInteger('valor_centavos')->nullable();
            $table->date('vencimento');
            $table->date('competencia');
            $table->string('numero_documento', 60)->nullable();
            $table->string('situacao', 20)->index();
            $table->text('observacoes')->nullable();
            $table->json('anexos')->nullable();
            $table->json('nomes_anexos')->nullable();
            $table->text('motivo_cancelamento')->nullable();
            $table->foreignId('criado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['situacao', 'vencimento']);
            $table->index('competencia');
        });

        Schema::create('pagamentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('despesa_id')->constrained('despesas')->restrictOnDelete();
            $table->date('pago_em');
            $table->bigInteger('valor_centavos');
            $table->foreignId('conta_pagamento_id')->nullable()->constrained('contas_pagamento')->restrictOnDelete();
            $table->string('comprovante')->nullable();
            $table->string('nome_comprovante')->nullable();
            $table->text('observacoes')->nullable();
            $table->foreignId('registrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('estornado_em')->nullable();
            $table->foreignId('estornado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->text('motivo_estorno')->nullable();
            $table->timestamps();

            $table->index(['despesa_id', 'estornado_em']);
            $table->index('pago_em');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pagamentos');
        Schema::dropIfExists('despesas');
    }
};
