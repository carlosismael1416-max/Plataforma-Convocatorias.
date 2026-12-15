<?php

namespace App\Filament\Resources\Convocatorias\Pages;

use App\Filament\Resources\Convocatorias\ConvocatoriaResource;
use App\Models\Convocatoria;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListConvocatorias extends ListRecords
{
    protected static string $resource =
        ConvocatoriaResource::class;

    protected string $view =
        'filament.admin.convocatorias.list-convocatorias';

    public function getTitle(): string
    {
        return 'Gestión de Convocatorias';
    }

    public function getSubheading(): ?string
    {
        return 'Supervisa las convocatorias del motor y las subidas a mano. Las que el validador no publicó puedes revisarlas y decidir tú.';
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label(
                    'Nueva convocatoria'
                ),
        ];
    }

    /**
     * Las tarjetas de arriba filtran la tabla (la tabla incluye todas las
     * convocatorias, en cualquier estado; no hace falta un historial aparte).
     */
    public function getTabs(): array
    {
        return [
            'todas' => Tab::make('Todas'),
            'no_publicadas' => Tab::make('No publicadas')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('estado', 'PENDIENTE_REVISION')),
            'descartadas' => Tab::make('Descartadas')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('estado', 'DESCARTADA')),
            'vigentes' => Tab::make('Vigentes')
                ->modifyQueryUsing(fn (Builder $query) => $query->visibles()),
            'cerradas' => Tab::make('Cerradas')
                ->modifyQueryUsing(fn (Builder $query) => $query->where(fn (Builder $c) => $c->historial()->orWhere('estado', 'ARCHIVADA'))),
        ];
    }

    protected function getViewData(): array
    {
        $total =
            Convocatoria::query()->noOcultas()
                ->count();

        $pendientes =
            Convocatoria::query()->noOcultas()
                ->where(
                    'estado',
                    'PENDIENTE_REVISION'
                )
                ->count();

        // Mismo criterio que el docente: publicadas y vigentes.
        $publicadasActivas =
            Convocatoria::query()->noOcultas()
                ->visibles()
                ->count();

        $cerradasArchivadas =
            Convocatoria::query()->noOcultas()
                ->where(fn ($q) => $q->historial()->orWhere('estado', 'ARCHIVADA'))
                ->count();

        $descartadas =
            Convocatoria::query()->noOcultas()
                ->where(
                    'estado',
                    'DESCARTADA'
                )
                ->count();

        $scraping =
            Convocatoria::query()->noOcultas()
                ->where(
                    'origen',
                    'SCRAPING'
                )
                ->count();

        $manuales =
            Convocatoria::query()->noOcultas()
                ->where(
                    'origen',
                    'MANUAL'
                )
                ->count();

        $noAplican = Convocatoria::query()->where('tipo', 'NO_APLICA')->count();

        return [
            'noAplican' =>
                $noAplican,

            'totalConvocatorias' =>
                $total,

            'pendientesRevision' =>
                $pendientes,

            'descartadas' =>
                $descartadas,

            'publicadasActivas' =>
                $publicadasActivas,

            'cerradasArchivadas' =>
                $cerradasArchivadas,

            'totalScraping' =>
                $scraping,

            'totalManuales' =>
                $manuales,
        ];
    }
}
