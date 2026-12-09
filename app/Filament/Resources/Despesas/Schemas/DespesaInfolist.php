<?php

namespace App\Filament\Resources\Despesas\Schemas;

use App\Enums\SituacaoAprovacao;
use App\Filament\Resources\Recorrencias\RecorrenciaResource;
use App\Models\Despesa;
use App\Support\Arquivos;
use App\Support\Dinheiro;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;
use Illuminate\Support\HtmlString;

class DespesaInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Despesa')
                    ->columns(3)
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('descricao')
                            ->label('Descrição')
                            ->columnSpan(2),
                        TextEntry::make('situacao')
                            ->label('Situação')
                            ->badge()
                            ->formatStateUsing(fn (Despesa $record): string => $record->exibicaoSituacao()['rotulo'])
                            ->color(fn (Despesa $record): string => $record->exibicaoSituacao()['cor']),
                        TextEntry::make('fornecedor.nome')
                            ->label('Fornecedor')
                            ->placeholder('—'),
                        TextEntry::make('categoria_id')
                            ->label('Categoria')
                            ->formatStateUsing(fn (Despesa $record): string => $record->categoria->nomeCompleto()),
                        TextEntry::make('centro_custo_id')
                            ->label('Centro de custo')
                            ->formatStateUsing(fn (Despesa $record): ?string => $record->centroCusto?->rotulo())
                            ->placeholder('—'),
                        TextEntry::make('valor_centavos')
                            ->label('Valor')
                            ->formatStateUsing(fn (?int $state): string => Dinheiro::formatar($state))
                            ->fontFamily(FontFamily::Mono)
                            ->placeholder('Aguardando valor')
                            ->weight('bold'),
                        TextEntry::make('vencimento')
                            ->label('Vencimento')
                            ->date('d/m/Y'),
                        TextEntry::make('competencia')
                            ->label('Competência')
                            ->date('m/Y'),
                        TextEntry::make('recorrencia.descricao')
                            ->label('Recorrência')
                            // A recorrência não tem página de visualização: o link só aparece para quem pode editá-la.
                            ->url(fn (Despesa $record): ?string => $record->recorrencia && auth()->user()?->can('update', $record->recorrencia)
                                ? RecorrenciaResource::getUrl('edit', ['record' => $record->recorrencia_id])
                                : null)
                            ->color(fn (Despesa $record): ?string => $record->recorrencia && auth()->user()?->can('update', $record->recorrencia) ? 'primary' : null)
                            ->placeholder('Lançada avulsa'),
                        TextEntry::make('numero_documento')
                            ->label('Nº do documento')
                            ->placeholder('—'),
                        TextEntry::make('criador.name')
                            ->label('Lançada por')
                            ->placeholder('—'),
                        TextEntry::make('created_at')
                            ->label('Lançada em')
                            ->dateTime('d/m/Y H:i'),
                        TextEntry::make('motivo_cancelamento')
                            ->label('Motivo do cancelamento')
                            ->visible(fn (Despesa $record): bool => filled($record->motivo_cancelamento))
                            ->columnSpanFull(),
                        TextEntry::make('observacoes')
                            ->label('Observações')
                            ->placeholder('—')
                            ->columnSpanFull(),
                        TextEntry::make('anexos')
                            ->label('Anexos')
                            ->formatStateUsing(fn (string $state, Despesa $record): HtmlString => self::link(
                                $state,
                                $record->nomes_anexos[$state] ?? basename($state),
                            ))
                            ->listWithLineBreaks()
                            ->placeholder('Nenhum anexo')
                            ->columnSpanFull(),
                    ]),
                Section::make('Aprovação')
                    ->columns(3)
                    ->columnSpanFull()
                    ->visible(fn (Despesa $record): bool => $record->aprovacao !== null)
                    ->schema([
                        TextEntry::make('aprovacao')
                            ->label('Situação')
                            ->badge()
                            ->formatStateUsing(fn (SituacaoAprovacao $state): string => $state->rotulo())
                            ->color(fn (SituacaoAprovacao $state): string => $state->cor()),
                        TextEntry::make('responsavelAprovacao.name')
                            ->label(fn (Despesa $record): string => $record->aprovacao === SituacaoAprovacao::Recusada ? 'Recusada por' : 'Aprovada por')
                            ->placeholder('—')
                            ->visible(fn (Despesa $record): bool => $record->aprovacao !== SituacaoAprovacao::Pendente),
                        TextEntry::make('aprovacao_em')
                            ->label('Em')
                            ->dateTime('d/m/Y H:i')
                            ->visible(fn (Despesa $record): bool => $record->aprovacao !== SituacaoAprovacao::Pendente),
                        TextEntry::make('aguardando')
                            ->hiddenLabel()
                            ->state('Só pode ser paga depois de aprovada. Quem lançou a despesa não pode aprová-la.')
                            ->visible(fn (Despesa $record): bool => $record->aprovacao === SituacaoAprovacao::Pendente)
                            ->columnSpan(2),
                        TextEntry::make('motivo_recusa')
                            ->label('Motivo da recusa')
                            ->visible(fn (Despesa $record): bool => filled($record->motivo_recusa))
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    private static function link(string $caminho, string $nome): HtmlString
    {
        return new HtmlString(sprintf(
            '<a href="%s" target="_blank" rel="noopener" class="text-primary-600 underline dark:text-primary-400">%s</a>',
            e(Arquivos::link($caminho)),
            e($nome),
        ));
    }
}
