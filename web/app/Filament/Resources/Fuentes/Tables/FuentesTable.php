<?php

namespace App\Filament\Resources\Fuentes\Tables;

use App\Models\Fuente;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class FuentesTable
{
    /**
     * Estado visible: Activa, Inactiva u Omitida (activa pero requiere
     * JavaScript). Ya viene en orden alfabético.
     */
    private const ESTADO_SQL = "CASE WHEN NOT fuentes.activa THEN 'Inactiva' WHEN fuentes.requiere_javascript THEN 'Omitida' ELSE 'Activa' END";

    public const TIPOS = ['WEB' => 'Página web', 'API' => 'API', 'RSS' => 'RSS', 'OTRO' => 'Otro'];

    private static function estado(Fuente $record): string
    {
        return ! $record->activa ? 'Inactiva' : ($record->requiere_javascript ? 'Omitida' : 'Activa');
    }

    private static function ordenEstado(): \Closure
    {
        return fn (Builder $query, string $direction): Builder => $query->orderByRaw(self::ESTADO_SQL . ' ' . ($direction === 'desc' ? 'desc' : 'asc'));
    }

    public static function configure(
        Table $table
    ): Table {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->withCount('convocatorias'))
            ->columns([
                // Nombre con su dirección debajo; estado claro (si requiere
                // JavaScript el ciclo la omite). Antes eran 7 columnas.
                TextColumn::make('nombre')
                    ->label('Fuente')
                    ->description(fn (Fuente $record): string => $record->url_base)
                    ->weight('semibold')
                    ->searchable(['nombre', 'url_base'])
                    ->sortable()
                    ->wrap()
                    ->grow(),

                TextColumn::make('activa')
                    ->label('Estado')
                    ->badge()
                    ->formatStateUsing(fn ($state, Fuente $record): string => self::estado($record))
                    ->sortable(query: self::ordenEstado())
                    ->color(fn ($state, Fuente $record): string => ! $state ? 'gray' : ($record->requiere_javascript ? 'warning' : 'success'))
                    ->description(fn (Fuente $record): ?string => $record->requiere_javascript
                        ? 'Requiere JavaScript: el ciclo no la consulta'
                        : null),

                TextColumn::make('convocatorias_count')
                    ->label('Convocatorias')
                    ->badge()
                    ->color('info')
                    ->sortable(),

                TextColumn::make('frecuencia_scraping')
                    ->label('Frecuencia')
                    ->formatStateUsing(fn ($state): string => match (true) {
                        ! $state => '—',
                        (int) $state % 1440 === 0 => 'Cada ' . ((int) $state / 1440 === 1 ? 'día' : ((int) $state / 1440) . ' días'),
                        (int) $state % 60 === 0 => 'Cada ' . ((int) $state / 60) . ' h',
                        default => 'Cada ' . $state . ' min',
                    })
                    ->sortable(),

                TextColumn::make('ultima_ejecucion')
                    ->label('Última consulta')
                    ->since()
                    ->dateTimeTooltip('d/m/Y H:i')
                    ->placeholder('Nunca')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make(
                    'activa'
                )
                    ->label('Estado')
                    ->options([
                        '1' => 'Activa',
                        '0' => 'Inactiva',
                    ]),

                SelectFilter::make(
                    'tipo_fuente'
                )
                    ->label(
                        'Tipo de fuente'
                    )
                    ->options(self::TIPOS),
            ])

            ->groups([
                Group::make('activa')
                    ->label('Estado')
                    ->collapsible()
                    ->getKeyFromRecordUsing(fn (Fuente $record): string => self::estado($record))
                    ->getTitleFromRecordUsing(fn (Fuente $record): string => self::estado($record))
                    ->orderQueryUsing(self::ordenEstado())
                    ->scopeQueryByKeyUsing(fn (Builder $query, ?string $key): Builder => $query->whereRaw(self::ESTADO_SQL . ' = ?', [$key])),
                Group::make('tipo_fuente')
                    ->label('Tipo de fuente')
                    ->collapsible()
                    ->getTitleFromRecordUsing(fn (Fuente $record): string => self::TIPOS[$record->tipo_fuente] ?? (string) $record->tipo_fuente),
            ])

            ->emptyStateIcon('heroicon-o-globe-alt')
            ->emptyStateHeading('No hay fuentes con esos filtros')
            ->emptyStateDescription('Las fuentes son los portales oficiales que el motor revisa. Quita los filtros o agrega una con «Nueva fuente».')

            ->recordUrl(
                fn (
                    Fuente $record
                ): string =>
                    route(
                        'filament.admin.pages.gestionar-fuente',
                        [
                            'record' =>
                                $record->id,
                        ]
                    )
            )

            ->recordActions([
                \Filament\Actions\Action::make('visitar')
                    ->label('Visitar fuente')
                    ->icon('heroicon-o-globe-alt')
                    ->iconButton()
                    ->color('gray')
                    ->tooltip('Abrir el portal oficial en otra pestaña')
                    ->url(fn (Fuente $record): ?string => $record->url_base ?: null, shouldOpenInNewTab: true)
                    ->visible(fn (Fuente $record): bool => filled($record->url_base)),
                EditAction::make()->label('Editar')->iconButton()->tooltip('Editar'),
            ])

            ->defaultSort(
                'nombre'
            );
    }
}
