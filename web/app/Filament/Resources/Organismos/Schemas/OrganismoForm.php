<?php

namespace App\Filament\Resources\Organismos\Schemas;

use App\Models\Organismo;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class OrganismoForm
{
    public const TIPOS = [
        'FEDERAL' => 'Federal',
        'ESTATAL' => 'Estatal',
        'MUNICIPAL' => 'Municipal',
        'UNIVERSIDAD' => 'Universidad',
        'EMPRESA' => 'Empresa',
        'INTERNACIONAL' => 'Internacional',
        'OTRO' => 'Otro',
    ];

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(['default' => 1, 'xl' => 3])
            ->components([
                Section::make('Datos del organismo')
                    ->description('Quién publica las convocatorias. Así aparece en las tarjetas, filtros y reportes.')
                    ->icon(Heroicon::OutlinedBuildingLibrary)
                    ->columnSpan(['default' => 1, 'xl' => 2])
                    ->columns(['default' => 1, 'md' => 2])
                    ->schema([
                        TextInput::make('nombre')
                            ->label('Nombre del organismo')
                            ->placeholder('Ej. Secretaría de Ciencia, Humanidades, Tecnología e Innovación (SECIHTI)')
                            ->helperText('Nombre completo y, entre paréntesis, sus siglas.')
                            ->required()
                            ->unique(ignoreRecord: true)
                            ->maxLength(255)
                            ->columnSpanFull(),

                        Select::make('tipo_organismo')
                            ->label('Tipo de organismo')
                            ->options(self::TIPOS)
                            ->native(false)
                            ->default('OTRO')
                            ->required(),

                        TextInput::make('pais')
                            ->label('País')
                            ->placeholder('Ej. México')
                            ->maxLength(100)
                            ->default('México'),

                        TextInput::make('sitio_web')
                            ->label('Sitio web')
                            ->placeholder('https://')
                            ->prefixIcon(Heroicon::OutlinedGlobeAlt)
                            ->url()
                            ->maxLength(2048)
                            ->suffixAction(
                                Action::make('abrir_sitio')
                                    ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                                    ->tooltip('Abrir el sitio en otra pestaña')
                                    ->url(fn (?string $state): ?string => filled($state) ? $state : null, shouldOpenInNewTab: true)
                                    ->visible(fn (?string $state): bool => filled($state)),
                            )
                            ->columnSpanFull(),

                        Textarea::make('descripcion')
                            ->label('Descripción')
                            ->placeholder('Qué hace y qué tipo de apoyos ofrece. Ej. «Administra las becas Fulbright-García Robles».')
                            ->rows(3)
                            ->autosize()
                            ->columnSpanFull(),
                    ]),

                Section::make('Estado')
                    ->icon(Heroicon::OutlinedSignal)
                    ->columnSpan(1)
                    ->schema([
                        Toggle::make('estado')
                            ->label('Organismo activo')
                            ->helperText('Desactívalo si ya no publica convocatorias. Las que ya tiene no cambian.')
                            ->default(true),

                        TextEntry::make('convocatorias_registradas')
                            ->label('Convocatorias registradas')
                            ->state(fn (?Organismo $record): int => $record?->convocatorias()->count() ?? 0)
                            ->badge()
                            ->color('primary')
                            ->visible(fn (?Organismo $record): bool => $record !== null),
                    ]),
            ]);
    }
}
