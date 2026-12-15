<?php

namespace App\Filament\Resources\DescubrimientoWebs\Tables;

use App\Filament\Resources\Convocatorias\ConvocatoriaResource;
use App\Filament\Resources\DescubrimientoWebs\DescubrimientoWebResource;
use App\Filament\Concerns\OrdenPorEtiqueta;
use App\Models\Convocatoria;
use App\Models\DescubrimientoWeb;
use App\Support\TipoOportunidad;
use Filament\Support\Colors\Color;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;

/**
 * Solo lectura: los estados e intentos de un descubrimiento los maneja
 * el extractor; editarlos a mano rompe el ciclo (solo el extractor los escribe).
 */
class DescubrimientoWebsTable
{
    private const ESTADOS = [
        'NUEVO' => 'Nuevo', 'REVISION' => 'En evaluación', 'APROBADO' => 'Aprobado',
        'EN_PROCESO' => 'Extrayendo', 'ERROR_TEMPORAL' => 'Reintentará', 'ERROR' => 'Error',
        'FUENTE_INACCESIBLE' => 'Sitio inaccesible', 'REVISION_FINAL' => 'Validando',
        'PROCESADO' => 'Convertido', 'DESCARTADO' => 'Descartado',
    ];

    private static function metodo(?string $metodo): string
    {
        return match (true) {
            $metodo === null => '',
            str_contains($metodo, 'GOOGLE') || str_contains($metodo, 'NOTICIA') => 'vía noticias',
            str_contains($metodo, 'SITEMAP') => 'vía sitemap',
            str_contains($metodo, 'WORDPRESS') => 'vía WordPress',
            default => 'vía ' . mb_strtolower(str_replace('_', ' ', $metodo)),
        };
    }

    /** Tipo de la convocatoria que generó o, si aún no hay, el estimado. */
    private static function queEs(DescubrimientoWeb $record): string
    {
        if ($record->convocatoria_id && $record->convocatoria) {
            return $record->convocatoria->tipo ?? 'FINANCIAMIENTO';
        }

        return TipoOportunidad::adivinar($record->titulo, $record->url_original) ?? 'SIN_PISTAS';
    }

    public static function configure(Table $table): Table
    {
        // Columnas técnicas ocultas por defecto; se pueden mostrar con
        // el selector de columnas.
        $oculta = fn (TextColumn $columna): TextColumn => $columna
            ->toggleable(isToggledHiddenByDefault: true);

        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('convocatoria:id,tipo'))
            ->defaultSort('id', 'desc')
            ->recordUrl(fn (DescubrimientoWeb $record): string => DescubrimientoWebResource::getUrl('view', ['record' => $record]))
            ->columns([
                TextColumn::make('titulo')
                    ->label('Descubrimiento')
                    ->state(fn (DescubrimientoWeb $record): string => $record->tituloLegible())
                    ->description(fn (DescubrimientoWeb $record): string => trim(($record->dominio ?: 'sin dominio') . ' · ' . self::metodo($record->metodo_descubrimiento), ' ·'))
                    ->searchable(['titulo', 'url_original', 'dominio'])
                    ->weight('semibold')
                    ->limit(90)
                    ->wrap()
                    ->tooltip(fn (DescubrimientoWeb $record): ?string => $record->url_original)
                    ->sortable()
                    ->grow(),

                TextColumn::make('que_es')
                    ->label('Qué es')
                    ->badge()
                    ->state(fn (DescubrimientoWeb $record): string => self::queEs($record))
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'NO_APLICA' => 'No es oportunidad',
                        'SIN_PISTAS' => 'Por confirmar',
                        default => implode(' ', array_reverse(array_slice(Convocatoria::TIPOS[$state] ?? [$state, ''], 0, 2))),
                    })
                    ->color(fn (string $state): array|string => match ($state) {
                        'BECA' => Color::Purple,
                        'PREMIO' => Color::Amber,
                        'CONCURSO' => Color::Pink,
                        'EVENTO' => Color::Cyan,
                        'FORMACION' => Color::Emerald,
                        'PROGRAMA' => Color::Indigo,
                        'FINANCIAMIENTO' => Color::Blue,
                        default => 'gray',
                    })
                    ->tooltip(fn (DescubrimientoWeb $record): string => $record->convocatoria_id
                        ? 'Tipo con el que quedó la convocatoria'
                        : 'Estimado por el título y la dirección; el motor lo confirma al convertirlo'),

                TextColumn::make('estado')
                    ->label('Estado')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => self::ESTADOS[$state] ?? (string) $state)
                    ->sortable(query: OrdenPorEtiqueta::de('estado', self::ESTADOS))
                    ->color(fn (?string $state): string => match ($state) {
                        'PROCESADO', 'APROBADO' => 'success',
                        'NUEVO', 'REVISION', 'REVISION_FINAL', 'EN_PROCESO', 'ERROR_TEMPORAL' => 'warning',
                        'ERROR', 'FUENTE_INACCESIBLE' => 'danger',
                        default => 'gray',
                    })
                    ->description(fn (DescubrimientoWeb $record): ?string => match ($record->decision_objetivo) {
                        'ACEPTAR' => 'Clasificador: aceptar',
                        'REVISION' => 'Clasificador: dudoso',
                        'DESCARTAR' => 'Clasificador: descartar',
                        default => null,
                    }),

                TextColumn::make('evaluacion_score')
                    ->label('Evaluación')
                    ->formatStateUsing(fn ($state): string => "{$state} / 100")
                    ->color(fn ($state): string => (int) $state >= 80 ? 'success' : 'warning')
                    ->weight('bold')
                    ->placeholder('Sin evaluar')
                    ->description('se aprueba con 80')
                    ->sortable(),

                TextColumn::make('convocatoria_id')
                    ->label('Convocatoria')
                    ->formatStateUsing(fn ($state): string => "#{$state} · ver →")
                    ->url(fn (DescubrimientoWeb $record): ?string => $record->convocatoria_id
                        ? ConvocatoriaResource::getUrl('view', ['record' => $record->convocatoria_id])
                        : null)
                    ->color('primary')
                    ->placeholder('—'),

                TextColumn::make('updated_at')
                    ->label('Última revisión')
                    ->since()
                    ->description(fn (DescubrimientoWeb $record): ?string => $record->descubierto_en ? 'Hallado ' . $record->descubierto_en->format('d/m/Y') : null)
                    ->sortable(),

                $oculta(TextColumn::make('categoria_objetivo')->label('Categoría')),
                $oculta(TextColumn::make('estado_temporal')->label('Vigencia por título')),
                $oculta(TextColumn::make('intentos_procesamiento')->label('Intentos')->numeric()),
                $oculta(TextColumn::make('url_hash')->searchable()),
                $oculta(TextColumn::make('metodo_descubrimiento')->searchable()),
                $oculta(TextColumn::make('tipo')->searchable()),
                $oculta(TextColumn::make('puntaje')->numeric()->sortable()),
                $oculta(TextColumn::make('relevancia_tematica')->searchable()),
                $oculta(TextColumn::make('origen_anio')->searchable()),
                $oculta(TextColumn::make('puntaje_objetivo')->numeric()->sortable()),
                $oculta(TextColumn::make('estado_fuente')->searchable()),
                $oculta(TextColumn::make('fuente.id')->searchable()),
                $oculta(TextColumn::make('convocatoria.id')->searchable()),
                $oculta(TextColumn::make('descubierto_en')->dateTime()->sortable()),
                $oculta(TextColumn::make('ultimo_visto_en')->dateTime()->sortable()),
                $oculta(TextColumn::make('procesado_en')->dateTime()->sortable()),
                $oculta(TextColumn::make('created_at')->dateTime()->sortable()),
            ])
            ->groups([
                Group::make('estado')
                    ->label('Estado')
                    ->collapsible()
                    ->getTitleFromRecordUsing(fn (DescubrimientoWeb $record): string => self::ESTADOS[$record->estado] ?? (string) $record->estado)
                    ->orderQueryUsing(OrdenPorEtiqueta::de('estado', self::ESTADOS)),
                Group::make('dominio')
                    ->label('Sitio')
                    ->collapsible()
                    ->getTitleFromRecordUsing(fn (DescubrimientoWeb $record): string => $record->dominio ?: 'Sin dominio'),
            ])
            ->emptyStateIcon('heroicon-o-magnifying-glass-circle')
            ->emptyStateHeading('Todavía no hay descubrimientos')
            ->emptyStateDescription('Aparecen cuando el motor encuentra enlaces candidatos en noticias, mapas de sitio o portales. Si acabas de instalar la plataforma, espera al siguiente ciclo o lanza la descarga inicial.')
            ->recordActions([
                \Filament\Actions\Action::make('abrir_enlace')
                    ->label('Abrir enlace')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->iconButton()
                    ->color('gray')
                    ->tooltip('Abrir la página encontrada en otra pestaña')
                    ->url(fn (DescubrimientoWeb $record): ?string => $record->url_original ?: null, shouldOpenInNewTab: true)
                    ->visible(fn (DescubrimientoWeb $record): bool => filled($record->url_original)),
                \Filament\Actions\Action::make('ver')
                    ->label('Ver detalle')
                    ->icon('heroicon-o-eye')
                    ->iconButton()
                    ->tooltip('Ver la evaluación y el estado del descubrimiento')
                    ->url(fn (DescubrimientoWeb $record): string => DescubrimientoWebResource::getUrl('view', ['record' => $record])),
            ]);
    }
}
