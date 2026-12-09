<?php

namespace App\Filament\Resources\Despesas\RelationManagers;

use App\Enums\SituacaoImportacao;
use App\Models\Despesa;
use App\Models\Importacao;
use App\Support\Dinheiro;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Enums\FontFamily;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\On;

/**
 * Tentativas de buscar o valor desta despesa numa integração: valor original,
 * cotação usada e resultado. Só aparece em despesas que vêm de integração.
 */
class ImportacoesRelationManager extends RelationManager
{
    protected static string $relationship = 'importacoes';

    protected static ?string $title = 'Importações';

    protected static ?string $modelLabel = 'importação';

    protected static ?string $pluralModelLabel = 'importações';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof Despesa
            && $ownerRecord->integracaoDeOrigem() !== null
            && parent::canViewForRecord($ownerRecord, $pageClass);
    }

    #[On('importacoes-alteradas')]
    public function recarregar(): void {}

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('executor'))
            ->defaultSort('id', 'desc')
            ->paginated(false)
            ->emptyStateHeading('Nenhuma importação ainda')
            ->emptyStateDescription('O valor é buscado todo dia, de madrugada, depois que o mês termina.')
            ->columns([
                TextColumn::make('created_at')
                    ->label('Quando')
                    ->dateTime('d/m/Y H:i')
                    ->description(fn (Importacao $record): string => $record->executor?->name ?? 'Automática'),
                TextColumn::make('situacao')
                    ->label('Resultado')
                    ->badge()
                    ->formatStateUsing(fn (SituacaoImportacao $state): string => $state->rotulo())
                    ->color(fn (SituacaoImportacao $state): string => $state->cor()),
                TextColumn::make('valor_original_centavos')
                    ->label('Valor original')
                    ->formatStateUsing(fn (Importacao $record): string => $record->moeda.' '.Dinheiro::formatar($record->valor_original_centavos, false))
                    ->description(fn (Importacao $record): ?string => self::composicao($record))
                    ->placeholder('—'),
                TextColumn::make('cotacao')
                    ->label('Cotação')
                    ->formatStateUsing(fn (Importacao $record): string => 'R$ '.number_format((float) $record->cotacao, 4, ',', '.'))
                    ->description(fn (Importacao $record): ?string => $record->data_cotacao
                        ? 'PTAX '.$record->data_cotacao->format('d/m/Y').((float) $record->acrescimo_percentual > 0 ? ' + '.number_format((float) $record->acrescimo_percentual, 2, ',', '.').'%' : '')
                        : null)
                    ->placeholder('—'),
                TextColumn::make('valor_centavos')
                    ->label('Valor em reais')
                    ->money('BRL', divideBy: 100, locale: 'pt_BR')
                    ->fontFamily(FontFamily::Mono)
                    ->placeholder('—'),
                TextColumn::make('erro')
                    ->label('Erro')
                    ->wrap()
                    ->placeholder('—'),
            ]);
    }

    private static function composicao(Importacao $record): ?string
    {
        $detalhes = $record->detalhes ?? [];

        if (! isset($detalhes['licencas_centavos'], $detalhes['custo_ligacoes_centavos'])) {
            return null;
        }

        $ligacoes = (int) ($detalhes['ligacoes'] ?? 0);

        return sprintf(
            'Licenças %s + %d %s %s',
            Dinheiro::formatar((int) $detalhes['licencas_centavos'], false),
            $ligacoes,
            $ligacoes === 1 ? 'ligação' : 'ligações',
            Dinheiro::formatar((int) $detalhes['custo_ligacoes_centavos'], false),
        );
    }
}
