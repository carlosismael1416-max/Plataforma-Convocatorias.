<?php

namespace App\Filament\Resources\Categorias\Schemas;

use App\Models\Categoria;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class CategoriaForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(['default' => 1, 'xl' => 3])
            ->components([
                Section::make('Datos de la categoría')
                    ->description('Área temática con la que se agrupan las convocatorias en el buscador y en los reportes.')
                    ->icon(Heroicon::OutlinedTag)
                    ->columnSpan(['default' => 1, 'xl' => 2])
                    ->schema([
                        TextInput::make('nombre')
                            ->label('Nombre de la categoría')
                            ->placeholder('Ej. Becas y apoyos personales')
                            ->helperText('Corto y claro: es lo que ven docentes y directivos en los filtros.')
                            ->required()
                            ->unique(ignoreRecord: true)
                            ->maxLength(150),

                        Textarea::make('descripcion')
                            ->label('Descripción')
                            ->placeholder('Qué convocatorias entran aquí. Ej. «Becas, estancias pagadas y apoyos económicos a estudiantes, docentes o investigadores».')
                            ->rows(3)
                            ->autosize(),
                    ]),

                Section::make('Estado')
                    ->icon(Heroicon::OutlinedSignal)
                    ->columnSpan(1)
                    ->schema([
                        Toggle::make('estado')
                            ->label('Categoría activa')
                            ->helperText('Desactívala si ya no quieres usarla. Las convocatorias que ya la tienen no cambian.')
                            ->default(true),

                        TextEntry::make('convocatorias_registradas')
                            ->label('Convocatorias en esta categoría')
                            ->state(fn (?Categoria $record): int => $record?->convocatorias()->count() ?? 0)
                            ->badge()
                            ->color('primary')
                            ->visible(fn (?Categoria $record): bool => $record !== null),
                    ]),
            ]);
    }
}
