<?php

namespace App\Filament\Resources\Convocatorias\Tables;

use App\Filament\Concerns\OrdenPorEtiqueta;
use App\Filament\Resources\Convocatorias\ConvocatoriaResource;
use App\Models\Convocatoria;
use Illuminate\Database\Eloquent\Builder;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Support\Colors\Color;
use Filament\Tables\Columns\Summarizers\Count;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;

class ConvocatoriasTable
{
    /** Texto de cada estado, tal como se lee en la tabla. */
    public const ESTADOS = [
        'PENDIENTE_REVISION' => 'No publicada',
        'PUBLICADA' => 'Publicada',
        'ACTIVA' => 'Activa',
        'CERRADA' => 'Cerrada',
        'DESCARTADA' => 'Descartada',
        'ARCHIVADA' => 'Archivada',
        'BORRADOR' => 'Borrador',
        'REQUIERE_CORRECCIONES' => 'Requiere correcciones',
    ];

    public const ORIGENES = [
        'SCRAPING' => 'Motor',
        'MANUAL' => 'Subida a mano',
        'PROGRAMA' => 'Programa anual',
    ];

    /** Texto de cada tipo, sin el emoji (para ordenar y para los grupos). */
    public static function tipos(): array
    {
        return collect(Convocatoria::TIPOS)->map(fn (array $t): string => $t[0])->all() + ['NO_APLICA' => 'No aplica'];
    }

    /** Publicada cuya fecha de cierre ya pasó (el ciclo la cerrará). */
    private static function vencida(Convocatoria $record): bool
    {
        return in_array($record->estado, Convocatoria::ESTADOS_VIGENTES, true)
            && $record->fecha_cierre !== null
            && $record->fecha_cierre->lt(today());
    }

    public static function configure(
        Table $table
    ): Table {
        return $table
            // Lo que no aplica (secciones de un sitio, resultados, vacantes,
            // no elegibles) no se lista; se ve con el filtro Tipo → «No aplica».
            ->modifyQueryUsing(fn (Builder $query, $livewire) => ($livewire->tableFilters['tipo']['value'] ?? null) === 'NO_APLICA'
                ? $query
                : $query->noOcultas())
            ->columns([
                // Título con el organismo debajo: una sola columna ancha en vez
                // de dos angostas (antes la tabla obligaba a desplazarse).
                TextColumn::make('titulo')
                    ->label('Convocatoria')
                    ->description(fn (Convocatoria $record): string => $record->organismo?->nombre ?? 'Sin organismo')
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(
                        fn (Builder $q) => $q
                            ->where('titulo', 'ilike', "%{$search}%")
                            ->orWhereHas('organismo', fn (Builder $o) => $o->where('nombre', 'ilike', "%{$search}%"))
                    ))
                    ->sortable()
                    ->weight('semibold')
                    ->limit(95)
                    ->tooltip(fn (Convocatoria $record): ?string => mb_strlen($record->titulo) > 95 ? $record->titulo : null)
                    ->wrap()
                    ->grow(),

                TextColumn::make('tipo')
                    ->label('Tipo')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => $state === 'NO_APLICA'
                        ? 'No aplica'
                        : implode(' ', array_reverse(array_slice(Convocatoria::TIPOS[$state ?? 'FINANCIAMIENTO'] ?? [(string) $state, ''], 0, 2))))
                    ->color(fn (?string $state): array|string => match ($state) {
                        'BECA' => Color::Purple,
                        'PREMIO' => Color::Amber,
                        'CONCURSO' => Color::Pink,
                        'EVENTO' => Color::Cyan,
                        'FORMACION' => Color::Emerald,
                        'PROGRAMA' => Color::Indigo,
                        'NO_APLICA' => 'gray',
                        default => Color::Blue,
                    })
                    ->default('FINANCIAMIENTO')
                    ->description(fn (Convocatoria $record): ?string => ($a = $record->etiquetasDirigidoA()) ? implode(' · ', $a) : null)
                    ->sortable(query: OrdenPorEtiqueta::de('tipo', self::tipos(), 'FINANCIAMIENTO'))
                    ->toggleable(),

                TextColumn::make('estado')
                    ->label('Estado')
                    ->badge()
                    ->formatStateUsing(fn (string $state, Convocatoria $record): string => self::vencida($record)
                        ? 'Vencida'
                        : (self::ESTADOS[$state] ?? $state))
                    ->color(fn (string $state, Convocatoria $record): string => self::vencida($record)
                        ? 'gray'
                        : match ($state) {
                            'PUBLICADA', 'ACTIVA' => 'success',
                            'PENDIENTE_REVISION' => 'warning',
                            'REQUIERE_CORRECCIONES', 'DESCARTADA' => 'danger',
                            default => 'gray',
                        })
                    ->description(fn (Convocatoria $record): string => match ($record->origen) { 'MANUAL' => '✍ Subida a mano', 'PROGRAMA' => '📅 Programa anual', default => '🤖 Motor' })
                    ->sortable(query: OrdenPorEtiqueta::de('estado', self::ESTADOS))
                    // Solo al agrupar: cuántas convocatorias hay en cada grupo.
                    ->summarize(Count::make()
                        ->label('Convocatorias')
                        ->visible(fn ($livewire): bool => filled($livewire->getTableGrouping()))),

                TextColumn::make('fecha_cierre')
                    ->label('Cierre')
                    ->date('d/m/Y')
                    ->sortable()
                    ->placeholder('Sin fecha')
                    ->description(fn (Convocatoria $record): ?string => $record->fecha_cierre
                        ? ($record->fecha_cierre->isToday()
                            ? 'Cierra hoy'
                            : $record->fecha_cierre->locale('es')->diffForHumans(today(), ['syntax' => \Carbon\CarbonInterface::DIFF_RELATIVE_TO_NOW]))
                        : null)
                    ->color(fn (Convocatoria $record): ?string => $record->fecha_cierre && ! $record->fecha_cierre->isPast() && $record->fecha_cierre->diffInDays(today(), true) <= 7 ? 'warning' : null),

                TextColumn::make('categoria.nombre')
                    ->label('Categoría')
                    ->placeholder('Sin categoría')
                    ->badge()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('fuente.nombre')
                    ->label('Fuente')
                    ->placeholder('Registro manual')
                    ->limit(30)
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('fecha_extraccion')
                    ->label('Detectada')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('—')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('tipo')
                    ->label('Tipo')
                    ->options(collect(\App\Models\Convocatoria::TIPOS)->map(fn (array $t): string => $t[0])->all() + ['NO_APLICA' => 'No aplica (oculta)'])
                    ->query(fn ($query, array $data) => $data['value'] === 'NO_APLICA'
                        ? $query->where('tipo', 'NO_APLICA')
                        : $query->deTipo($data['value'] ?? null)),

                SelectFilter::make('estado')
                    ->label('Estado')
                    ->options(collect(self::ESTADOS)->sort()->all()),

                SelectFilter::make(
                    'categoria'
                )
                    ->label('Categoría')
                    ->relationship(
                        'categoria',
                        'nombre'
                    )
                    ->searchable()
                    ->preload(),

                SelectFilter::make(
                    'organismo'
                )
                    ->label('Organismo')
                    ->relationship(
                        'organismo',
                        'nombre'
                    )
                    ->searchable()
                    ->preload(),

                SelectFilter::make(
                    'fuente'
                )
                    ->label('Fuente')
                    ->relationship(
                        'fuente',
                        'nombre'
                    )
                    ->searchable()
                    ->preload(),

                SelectFilter::make(
                    'origen'
                )
                    ->label('Origen')
                    ->options(self::ORIGENES),
            ])

            // Separar la tabla por tipo, estado, categoría u origen
            // (botón «Agrupar» junto a los filtros; cada grupo se puede plegar).
            ->groups([
                Group::make('tipo')
                    ->label('Tipo')
                    ->collapsible()
                    ->getKeyFromRecordUsing(fn (Convocatoria $record): string => $record->tipo ?? 'FINANCIAMIENTO')
                    ->getTitleFromRecordUsing(fn (Convocatoria $record): string => self::tipos()[$record->tipo ?? 'FINANCIAMIENTO'] ?? (string) $record->tipo)
                    ->orderQueryUsing(OrdenPorEtiqueta::de('tipo', self::tipos(), 'FINANCIAMIENTO'))
                    ->scopeQueryByKeyUsing(fn (Builder $query, ?string $key): Builder => $key === 'FINANCIAMIENTO'
                        ? $query->deTipo('FINANCIAMIENTO')
                        : $query->where('tipo', $key)),

                Group::make('estado')
                    ->label('Estado')
                    ->collapsible()
                    ->getTitleFromRecordUsing(fn (Convocatoria $record): string => self::ESTADOS[$record->estado] ?? $record->estado)
                    ->orderQueryUsing(OrdenPorEtiqueta::de('estado', self::ESTADOS)),

                Group::make('categoria.nombre')
                    ->label('Categoría')
                    ->collapsible()
                    ->getTitleFromRecordUsing(fn (Convocatoria $record): string => $record->categoria?->nombre ?? 'Sin categoría'),

                Group::make('origen')
                    ->label('Origen')
                    ->collapsible()
                    ->getTitleFromRecordUsing(fn (Convocatoria $record): string => self::ORIGENES[$record->origen] ?? 'Motor')
                    ->orderQueryUsing(OrdenPorEtiqueta::de('origen', self::ORIGENES, 'SCRAPING')),
            ])

            ->emptyStateIcon('heroicon-o-magnifying-glass')
            ->emptyStateHeading('No hay convocatorias que mostrar')
            ->emptyStateDescription('Prueba con otra pestaña o quita los filtros. También puedes registrar una convocatoria a mano.')

            ->defaultSort(
                'created_at',
                'desc'
            )

            // Las no publicadas y descartadas abren la revisión manual.
            ->recordUrl(
                fn (Convocatoria $record): string => in_array($record->estado, \App\Services\RevisionConvocatoria::REVISABLES, true)
                    ? \App\Filament\Admin\Pages\RevisarConvocatoria::getUrl(['record' => $record->id])
                    : ConvocatoriaResource::getUrl('view', ['record' => $record])
            )

            ->recordActions([
                \Filament\Actions\Action::make('revisar')
                    ->label('Revisar y decidir')
                    ->icon('heroicon-o-clipboard-document-check')
                    ->iconButton()
                    ->tooltip('Revisar y decidir')
                    ->color('warning')
                    ->visible(fn (Convocatoria $record): bool => in_array($record->estado, \App\Services\RevisionConvocatoria::REVISABLES, true))
                    ->url(fn (Convocatoria $record): string => \App\Filament\Admin\Pages\RevisarConvocatoria::getUrl(['record' => $record->id])),

                \Filament\Actions\Action::make('sitio_oficial')
                    ->label('Sitio oficial')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->iconButton()
                    ->color('gray')
                    ->tooltip('Abrir la página oficial en otra pestaña')
                    ->url(fn (Convocatoria $record): ?string => $record->url_original ?: null, shouldOpenInNewTab: true)
                    ->visible(fn (Convocatoria $record): bool => filled($record->url_original)),

                EditAction::make()
                    ->label('Editar')
                    ->iconButton()
                    ->tooltip('Editar'),

                DeleteAction::make()
                    ->label('Eliminar')
                    ->iconButton()
                    ->tooltip('Eliminar')
                    ->requiresConfirmation()
                    ->modalHeading(
                        'Eliminar convocatoria'
                    )
                    ->modalDescription(
                        'Esta acción solamente está disponible para convocatorias sin información relacionada.'
                    )
                    ->successNotificationTitle(
                        'Convocatoria eliminada'
                    )
                    ->visible(
                        fn (
                            Convocatoria $record
                        ): bool =>
                            ConvocatoriaResource::canDelete(
                                $record
                            )
                    ),
            ]);
    }
}
