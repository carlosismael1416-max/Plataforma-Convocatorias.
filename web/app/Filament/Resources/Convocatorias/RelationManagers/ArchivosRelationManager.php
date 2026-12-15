<?php

namespace App\Filament\Resources\Convocatorias\RelationManagers;

use App\Models\ConvocatoriaArchivo;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Documentos de la convocatoria: en vez de la dirección recortada y el
 * formato técnico (application/pdf), un botón que abre el documento en
 * otra pestaña. Toda la fila también lo abre.
 */
class ArchivosRelationManager extends RelationManager
{
    protected static string $relationship = 'archivos';

    protected static ?string $title = 'Documentos de la convocatoria';

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('nombre')
            ->columns([
                TextColumn::make('nombre')
                    ->label('Documento')
                    ->placeholder('Documento')
                    ->weight('semibold')
                    ->description(fn (ConvocatoriaArchivo $record): ?string => $record->sitio())
                    ->searchable()
                    ->sortable()
                    ->wrap()
                    ->grow(),

                TextColumn::make('tipo_archivo')
                    ->label('Tipo')
                    ->badge()
                    ->formatStateUsing(fn ($state, ConvocatoriaArchivo $record): string => $record->tipoTexto())
                    ->color(fn ($state, ConvocatoriaArchivo $record): string => $record->tipoColor())
                    ->sortable(),
            ])
            ->recordUrl(fn (ConvocatoriaArchivo $record): ?string => $record->enlace())
            ->openRecordUrlInNewTab()
            ->recordActions([
                Action::make('abrir')
                    ->label(fn (ConvocatoriaArchivo $record): string => $record->textoBoton())
                    ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                    ->color('primary')
                    ->button()
                    ->size('sm')
                    ->tooltip(fn (ConvocatoriaArchivo $record): string => filled($record->ruta_archivo)
                        ? 'Se abre en otra pestaña desde la plataforma'
                        : 'Se abre en otra pestaña desde la página oficial')
                    ->url(fn (ConvocatoriaArchivo $record): ?string => $record->enlace(), shouldOpenInNewTab: true)
                    ->visible(fn (ConvocatoriaArchivo $record): bool => $record->enlace() !== null),
            ])
            ->emptyStateHeading('Sin documentos adjuntos')
            ->emptyStateDescription('Aquí aparecen las bases, anexos y formatos que el motor encontró en la página oficial.');
    }
}
