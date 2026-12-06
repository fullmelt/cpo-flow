<?php

namespace App\Filament\Resources\Atividades\Schemas;

use App\Support\DescricaoAtividade;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Spatie\Activitylog\Models\Activity;

class AtividadeInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columnSpanFull()
                    ->columns(4)
                    ->components([
                        TextEntry::make('created_at')
                            ->label('Quando')
                            ->dateTime('d/m/Y H:i:s'),
                        TextEntry::make('causer.name')
                            ->label('Quem')
                            ->placeholder('Sistema'),
                        TextEntry::make('event')
                            ->label('Ação')
                            ->badge()
                            ->formatStateUsing(fn (?string $state): string => DescricaoAtividade::evento($state)),
                        TextEntry::make('registro')
                            ->label('Registro')
                            ->state(fn (Activity $record): string => DescricaoAtividade::tipo($record->subject_type).' #'.$record->subject_id),
                    ]),
                Section::make('Alterações')
                    ->columnSpanFull()
                    ->components([
                        RepeatableEntry::make('alteracoes')
                            ->hiddenLabel()
                            ->state(fn (Activity $record): array => DescricaoAtividade::alteracoes($record))
                            ->placeholder('Sem valores registrados.')
                            ->table([
                                TableColumn::make('Campo'),
                                TableColumn::make('Antes'),
                                TableColumn::make('Depois'),
                            ])
                            ->schema([
                                TextEntry::make('campo'),
                                TextEntry::make('antes'),
                                TextEntry::make('depois'),
                            ]),
                    ]),
            ]);
    }
}
