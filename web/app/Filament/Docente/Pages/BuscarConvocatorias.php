<?php

namespace App\Filament\Docente\Pages;

use App\Filament\Concerns\GestionaMisConvocatorias;
use App\Filament\Concerns\RolDelPanel;
use App\Models\Categoria;
use App\Models\Convocatoria;
use App\Models\Organismo;
use App\Models\User;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Livewire\WithPagination;

class BuscarConvocatorias extends Page
{
    use GestionaMisConvocatorias;

    use RolDelPanel;

    use WithPagination;

    protected static string|BackedEnum|null $navigationIcon =
        Heroicon::OutlinedMagnifyingGlass;

    protected static ?string $navigationLabel =
        'Buscar convocatorias';

    protected static ?string $title =
        'Buscar convocatorias';

    protected static ?int $navigationSort = 1;

    protected string $view =
        'filament.docente.pages.buscar-convocatorias';

    // La vista ya trae su encabezado (título, descripción y acciones).
    protected ?string $heading = '';

    public string $buscar = '';

    public string $categoria = '';

    public string $tipo = '';

    public string $dirigido = '';

    public string $organismo = '';

    public string $estado = '';

    public string $cierre = '';

    public string $orden = 'cierre';

    public static function canAccess(): bool
    {
        $usuario = auth()->user();

        return $usuario instanceof User
            && (bool) $usuario->estado
            && $usuario->tieneRol(static::rolDelPanel());
    }

    /** El historial es una sección de esta página: también la marca en el menú. */
    public static function getNavigationItemActiveRoutePattern(): string|array
    {
        return [
            static::getRouteName(),
            str_replace('buscar-convocatorias', 'historial-convocatorias', static::getRouteName()),
        ];
    }

    public function mount(): void
    {
        /*
        |--------------------------------------------------------------------------
        | Búsqueda enviada desde el Dashboard mediante ?q=
        |--------------------------------------------------------------------------
        */

        $busquedaInicial = request()->query('q');

        if (is_string($busquedaInicial)) {
            $this->buscar = trim($busquedaInicial);
        }

        // Filtros desde los enlaces del tablero (?tipo=CONCURSO&dirigido=ESTUDIANTES).
        $tipo = request()->query('tipo');
        $dirigido = request()->query('dirigido');

        if (is_string($tipo) && isset(\App\Models\Convocatoria::TIPOS[$tipo])) {
            $this->tipo = $tipo;
        }

        if (is_string($dirigido) && isset(\App\Models\Convocatoria::AUDIENCIAS[$dirigido])) {
            $this->dirigido = $dirigido;
        }
    }

    public function updatedBuscar(): void
    {
        $this->resetPage();
    }

    public function updatedTipo(): void
    {
        $this->resetPage();
    }

    public function updatedDirigido(): void
    {
        $this->resetPage();
    }

    public function updatedCategoria(): void
    {
        $this->resetPage();
    }

    public function updatedOrganismo(): void
    {
        $this->resetPage();
    }

    public function updatedEstado(): void
    {
        $this->resetPage();
    }

    public function updatedCierre(): void
    {
        $this->resetPage();
    }

    public function updatedOrden(): void
    {
        $this->resetPage();
    }

    public function limpiarFiltros(): void
    {
        $this->buscar = '';
        $this->categoria = '';
        $this->tipo = '';
        $this->dirigido = '';
        $this->organismo = '';
        $this->estado = '';
        $this->cierre = '';
        $this->orden = 'cierre';

        $this->resetPage();
    }

    /** Compatibilidad con la vista anterior. */
    public function guardarConvocatoria(int $convocatoriaId): void
    {
        $this->guardarEnMis($convocatoriaId);
    }

    protected function getViewData(): array
    {
        $query = Convocatoria::query()
            ->with([
                'categoria',
                'organismo',
                'fuente',
            ])
            ->visibles();

        $this->aplicarBusqueda($query);

        $this->aplicarFiltros($query);

        $this->aplicarOrden($query);

        $totalResultados = (clone $query)->count();


        $mias = $this->idsDeMisConvocatorias();

        return [
            'convocatorias' => $query
                ->paginate(12),

            'totalResultados' => $totalResultados,

            'categorias' => Categoria::query()
                ->orderBy('nombre')
                ->get(),

            'organismos' => Organismo::query()
                ->orderBy('nombre')
                ->get(),

            'guardadasIds' => $mias['guardadas'],

            'favoritasIds' => $mias['favoritas'],
        ];
    }

    private function aplicarBusqueda(
        Builder $query
    ): void {
        // Sin acentos y en español: ver Convocatoria::scopeBuscarTexto.
        $query->buscarTexto($this->buscar);
    }

    private function aplicarFiltros(
        Builder $query
    ): void {
        $query->deTipo($this->tipo)->dirigidaA($this->dirigido);

        if ($this->categoria !== '') {
            $query->where(
                'categoria_id',
                (int) $this->categoria
            );
        }

        if ($this->organismo !== '') {
            $query->where(
                'organismo_id',
                (int) $this->organismo
            );
        }

        if (
            in_array(
                $this->estado,
                [
                    'PUBLICADA',
                    'ACTIVA',
                ],
                true
            )
        ) {
            $query->where(
                'estado',
                $this->estado
            );
        }

        match ($this->cierre) {
            '7' => $query
                ->whereNotNull('fecha_cierre')
                ->whereDate(
                    'fecha_cierre',
                    '>=',
                    today()
                )
                ->whereDate(
                    'fecha_cierre',
                    '<=',
                    today()->copy()->addDays(7)
                ),

            '30' => $query
                ->whereNotNull('fecha_cierre')
                ->whereDate(
                    'fecha_cierre',
                    '>=',
                    today()
                )
                ->whereDate(
                    'fecha_cierre',
                    '<=',
                    today()->copy()->addDays(30)
                ),

            '90' => $query
                ->whereNotNull('fecha_cierre')
                ->whereDate(
                    'fecha_cierre',
                    '>=',
                    today()
                )
                ->whereDate(
                    'fecha_cierre',
                    '<=',
                    today()->copy()->addDays(90)
                ),

            'sin_fecha' => $query
                ->whereNull('fecha_cierre'),

            default => null,
        };
    }

    private function aplicarOrden(
        Builder $query
    ): void {
        match ($this->orden) {
            'recientes' => $query
                ->orderByDesc('fecha_publicacion')
                ->orderByDesc('created_at'),

            'monto' => $query
                ->orderByDesc('monto_maximo')
                ->orderBy('titulo'),

            'titulo' => $query
                ->orderBy('titulo'),

            default => $query
                ->orderByRaw(
                    'fecha_cierre IS NULL, fecha_cierre ASC'
                )
                ->orderByDesc('created_at'),
        };
    }
}
