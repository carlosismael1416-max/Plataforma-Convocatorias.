<?php

namespace App\Filament\Resources\Convocatorias\RelationManagers;

use App\Filament\Concerns\OrdenPorEtiqueta;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;

class RequisitosRelationManager extends RelationManager
{
    protected static string $relationship = 'requisitos';

    protected static ?string $title = 'Requisitos y disposiciones';

    private const CLASIFICACION = [
        'requisito' => 'Requisito',
        'restriccion' => 'Restricción',
        'causa_no_elegibilidad' => 'No elegibilidad',
        'criterio_prioridad' => 'Criterio de prioridad',
        'condicion_financiamiento' => 'Financiamiento',
        'documento' => 'Documento',
    ];

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('titulo')
            ->columns([
                TextColumn::make('orden')
                    ->label('N.º')
                    ->sortable(),

                TextColumn::make('titulo')
                    ->label('Requisito o documento')
                    ->searchable()
                    ->wrap(),

                TextColumn::make('descripcion')
                    ->label('Descripción')
                    ->wrap(),

                TextColumn::make('tipo_requisito')
                    ->label('Clasificación')
                    ->formatStateUsing(fn (?string $state): string => self::CLASIFICACION[$state] ?? ($state ?? 'Sin clasificar'))
                    ->sortable(query: OrdenPorEtiqueta::de('tipo_requisito', self::CLASIFICACION))
                    ->badge(),

                TextColumn::make('obligatorio')
                    ->label('Obligatorio')
                    ->formatStateUsing(
                        fn (bool $state): string =>
                            $state ? 'Sí' : 'No / Condicional'
                    )
                    ->badge()
                    ->sortable(),
            ])
            ->groups([
                Group::make('tipo_requisito')
                    ->label('Clasificación')
                    ->collapsible()
                    ->getTitleFromRecordUsing(fn ($record): string => self::CLASIFICACION[$record->tipo_requisito] ?? 'Sin clasificar')
                    ->orderQueryUsing(OrdenPorEtiqueta::de('tipo_requisito', self::CLASIFICACION)),
            ])
            ->emptyStateHeading('Sin requisitos registrados')
            ->emptyStateDescription('El motor los extrae de las bases. Si la convocatoria los trae y no aparecen, revisa el documento oficial y agrégalos al editarla.')
            ->defaultSort('orden', 'asc');
    }
}
