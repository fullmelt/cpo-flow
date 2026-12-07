<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cadastros de apoio às despesas. Nada aqui é apagado: o que sai de uso é
 * desativado, para as despesas antigas continuarem apontando para ele.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fornecedores', function (Blueprint $table) {
            $table->id();
            $table->string('nome');
            $table->string('documento', 20)->nullable()->index();
            $table->string('email')->nullable();
            $table->string('telefone', 30)->nullable();
            $table->text('observacoes')->nullable();
            $table->boolean('ativo')->default(true);
            $table->timestamps();
        });

        Schema::create('categorias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('categoria_pai_id')->nullable()->constrained('categorias')->restrictOnDelete();
            $table->string('nome');
            $table->boolean('ativo')->default(true);
            $table->timestamps();
        });

        Schema::create('centros_custo', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 30)->nullable()->unique();
            $table->string('nome');
            $table->boolean('ativo')->default(true);
            $table->timestamps();
        });

        Schema::create('contas_pagamento', function (Blueprint $table) {
            $table->id();
            $table->string('nome');
            $table->string('tipo', 30);
            $table->text('observacoes')->nullable();
            $table->boolean('ativo')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contas_pagamento');
        Schema::dropIfExists('centros_custo');
        Schema::dropIfExists('categorias');
        Schema::dropIfExists('fornecedores');
    }
};
