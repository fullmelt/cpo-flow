<?php

namespace App\Filament\Campos;

use App\Filament\Resources\Categorias\CategoriaResource;
use App\Filament\Resources\CentrosCusto\CentroCustoResource;
use App\Filament\Resources\ContasPagamento\ContaPagamentoResource;
use App\Filament\Resources\Fornecedores\FornecedorResource;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Illuminate\Support\Facades\Gate;

/**
 * Botão "+" ao lado do seletor de um cadastro (fornecedor, categoria, centro de
 * custo, conta de pagamento): abre o formulário do próprio cadastro num popup e,
 * ao salvar, já deixa o novo escolhido. Só aparece, e só funciona, para quem pode
 * criar o cadastro (CadastroPolicy).
 */
final class CadastroRapido
{
    public static function fornecedor(Select $campo): Select
    {
        return self::em($campo, FornecedorResource::class, 'Novo fornecedor');
    }

    public static function categoria(Select $campo): Select
    {
        return self::em($campo, CategoriaResource::class, 'Nova categoria');
    }

    public static function centroDeCusto(Select $campo): Select
    {
        return self::em($campo, CentroCustoResource::class, 'Novo centro de custo');
    }

    public static function contaDePagamento(Select $campo): Select
    {
        return self::em($campo, ContaPagamentoResource::class, 'Nova conta de pagamento');
    }

    /**
     * @param  class-string<resource>  $recurso
     */
    private static function em(Select $campo, string $recurso, string $titulo): Select
    {
        $modelo = $recurso::getModel();

        $campo
            // O modelo do cadastro, e não o do formulário de fora, para as regras como unique() olharem a tabela certa.
            ->createOptionForm(fn (Schema $schema): Schema => $recurso::form($schema->model($modelo)))
            ->createOptionModalHeading($titulo)
            ->createOptionAction(fn (Action $action): Action => $action
                ->tooltip($titulo)
                ->modalWidth(Width::Large)
                ->authorize(fn (): bool => Gate::allows('create', $modelo)));

        // Seletor com relationship() já sabe gravar; o de opções soltas grava aqui.
        if (! $campo->hasRelationship()) {
            $campo->createOptionUsing(function (array $data) use ($modelo): int {
                Gate::authorize('create', $modelo);

                return $modelo::create($data)->getKey();
            });
        }

        return $campo;
    }
}
