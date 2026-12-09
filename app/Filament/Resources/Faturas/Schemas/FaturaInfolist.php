<?php

namespace App\Filament\Resources\Faturas\Schemas;

use App\Enums\SituacaoFatura;
use App\Filament\Resources\Despesas\DespesaResource;
use App\Models\FaturaRecebida;
use App\Support\Dinheiro;
use App\Support\Documento;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;

class FaturaInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Fatura')
                    ->columns(3)
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('nome_arquivo')
                            ->label('Arquivo')
                            ->columnSpan(2),
                        TextEntry::make('situacao')
                            ->label('Situação')
                            ->badge()
                            ->formatStateUsing(fn (SituacaoFatura $state): string => $state->rotulo())
                            ->color(fn (SituacaoFatura $state): string => $state->cor()),
                        TextEntry::make('motivo')
                            ->label(fn (FaturaRecebida $record): string => match ($record->situacao) {
                                SituacaoFatura::Descartada => 'Motivo do descarte',
                                SituacaoFatura::Falha => 'O que deu errado',
                                default => 'Por que precisa de conferência',
                            })
                            ->visible(fn (FaturaRecebida $record): bool => filled($record->motivo))
                            ->columnSpanFull(),
                        TextEntry::make('despesa.descricao')
                            ->label('Despesa')
                            ->url(fn (FaturaRecebida $record): ?string => $record->despesa_id
                                ? DespesaResource::getUrl('view', ['record' => $record->despesa_id])
                                : null)
                            ->color('primary')
                            ->visible(fn (FaturaRecebida $record): bool => $record->despesa_id !== null),
                        TextEntry::make('created_at')
                            ->label('Recebida em')
                            ->dateTime('d/m/Y H:i'),
                        TextEntry::make('resolvida_em')
                            ->label(fn (FaturaRecebida $record): string => $record->situacao === SituacaoFatura::Descartada ? 'Descartada em' : 'Lançada em')
                            ->dateTime('d/m/Y H:i')
                            ->helperText(fn (FaturaRecebida $record): string => $record->resolvida_por === null
                                ? 'Pelo sistema'
                                : 'Por '.($record->resolvedor?->name ?? 'usuário removido'))
                            ->visible(fn (FaturaRecebida $record): bool => $record->resolvida_em !== null),
                    ]),
                Section::make('O que foi lido')
                    ->description(fn (FaturaRecebida $record): string => $record->situacao->pendente()
                        ? 'Lido automaticamente do PDF. Confira com o arquivo antes de lançar.'
                        : 'Lido automaticamente do PDF.')
                    ->columns(3)
                    ->columnSpanFull()
                    ->visible(fn (FaturaRecebida $record): bool => $record->lida_em !== null)
                    ->schema([
                        TextEntry::make('fornecedor_nome')
                            ->label('Emitida por')
                            ->helperText(fn (FaturaRecebida $record): ?string => $record->fornecedor_documento ? 'CNPJ/CPF '.Documento::formatar($record->fornecedor_documento) : null)
                            ->placeholder('Não lido'),
                        TextEntry::make('fornecedor.nome')
                            ->label('Fornecedor no cadastro')
                            ->placeholder('Não encontrado pelo CNPJ'),
                        TextEntry::make('valor_centavos')
                            ->label('Valor')
                            ->formatStateUsing(fn (?int $state): string => Dinheiro::formatar($state))
                            ->fontFamily(FontFamily::Mono)
                            ->weight('bold')
                            ->placeholder('Não lido'),
                        TextEntry::make('vencimento')
                            ->label('Vencimento')
                            ->date('d/m/Y')
                            ->placeholder('Não lido'),
                        TextEntry::make('competencia')
                            ->label('Mês de referência')
                            ->date('m/Y')
                            ->placeholder('Não lido'),
                        TextEntry::make('numero_documento')
                            ->label('Nº do documento')
                            ->placeholder('—'),
                        TextEntry::make('linha_digitavel')
                            ->label('Linha digitável')
                            ->copyable()
                            ->copyMessage('Copiada')
                            ->fontFamily('mono')
                            ->visible(fn (FaturaRecebida $record): bool => filled($record->linha_digitavel))
                            ->columnSpanFull(),
                        TextEntry::make('observacao')
                            ->label('Observação da leitura')
                            ->visible(fn (FaturaRecebida $record): bool => filled($record->observacao))
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
