<?php

namespace App\Filament\Campos;

use App\Categorias\SugestorDeCategoria;
use App\Models\Categoria;
use Closure;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

/**
 * Campo de categoria que se preenche sozinho a partir da descrição (e do
 * fornecedor). Requer campos irmãos "descricao" e "fornecedor_id"; nesses,
 * use ->afterStateUpdated(CampoCategoria::sugerir()).
 */
final class CampoCategoria
{
    /** Explicação da sugestão em vigor; vazia quando a categoria foi escolhida pela pessoa. */
    public const SUGESTAO = 'sugestao_categoria';

    /**
     * O seletor de categoria. Ponha também CampoCategoria::marcador() no fim do mesmo formulário.
     *
     * @param  ?Closure  $opcoes  Opções do seletor; por padrão, as categorias ativas.
     */
    public static function make(?Closure $opcoes = null): Select
    {
        return CadastroRapido::categoria(Select::make('categoria_id')
            ->label('Categoria')
            ->options($opcoes ?? fn (): array => Categoria::opcoesParaSelecao())
            ->searchable()
            ->required()
            ->live()
            // Escolhida à mão (ou criada no "+"), deixa de ser sugestão e não é mais trocada.
            ->afterStateUpdated(fn (Set $set) => $set(self::SUGESTAO, null))
            ->helperText(fn (Get $get): ?string => $get(self::SUGESTAO)));
    }

    /**
     * Guarda a explicação da sugestão. Não é gravado.
     */
    public static function marcador(): Hidden
    {
        return Hidden::make(self::SUGESTAO)->dehydrated(false);
    }

    /**
     * Para o afterStateUpdated da descrição e do fornecedor.
     */
    public static function sugerir(): Closure
    {
        return function (Get $get, Set $set): void {
            // Não troca o que a pessoa escolheu.
            if (filled($get('categoria_id')) && blank($get(self::SUGESTAO))) {
                return;
            }

            $sugestao = app(SugestorDeCategoria::class)->sugerir($get('descricao'), self::fornecedor($get));

            $set('categoria_id', $sugestao?->categoriaId);
            $set(self::SUGESTAO, $sugestao?->explicacao());
        };
    }

    /**
     * Estado inicial do formulário com a categoria sugerida (para fillForm).
     *
     * @return array{categoria_id: ?int, sugestao_categoria: ?string}
     */
    public static function preencher(?string $descricao, ?int $fornecedorId): array
    {
        $sugestao = app(SugestorDeCategoria::class)->sugerir($descricao, $fornecedorId);

        return ['categoria_id' => $sugestao?->categoriaId, self::SUGESTAO => $sugestao?->explicacao()];
    }

    private static function fornecedor(Get $get): ?int
    {
        return filled($get('fornecedor_id')) ? (int) $get('fornecedor_id') : null;
    }
}
