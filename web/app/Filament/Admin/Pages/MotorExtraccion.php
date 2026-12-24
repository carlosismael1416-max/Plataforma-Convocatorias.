<?php

namespace App\Filament\Admin\Pages;

use App\Filament\Concerns\ControlaMotor;
use App\Models\BitacoraError;
use App\Services\CargaInicial;
use App\Services\InterruptorMotor;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Toggle;
use App\Models\EjecucionScraping;
use App\Models\Fuente;
use App\Models\User;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Http;

class MotorExtraccion extends Page
{
    use ControlaMotor;

    protected string $view =
        'filament.admin.pages.motor-extraccion';

    // La vista ya trae su encabezado.
    protected ?string $heading = '';

    protected static ?string $slug =
        'motor-extraccion';

    protected static ?string $navigationLabel =
        'Motor de Extracción';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-cpu-chip';

    protected static ?int $navigationSort =
        5;

    public ?int $fuente = null;

    /** Descubrimientos es una pestaña de esta página: también la marca en el menú. */
    public static function getNavigationItemActiveRoutePattern(): string|array
    {
        return [static::getRouteName(), 'filament.admin.resources.descubrimiento-webs.*'];
    }

    public static function canAccess(): bool
    {
        $usuario = auth()->user();

        return $usuario instanceof User
            && (bool) $usuario->estado
            && $usuario->tieneRol(
                'ADMINISTRADOR'
            );
    }

    public function mount(): void
    {
        $fuente =
            request()->query(
                'fuente'
            );

        if (
            is_numeric($fuente)
            && Fuente::query()
                ->whereKey(
                    (int) $fuente
                )
                ->exists()
        ) {
            $this->fuente =
                (int) $fuente;
        }
    }

    /**
     * «Actualizar estado»: vuelve a leer el interruptor, la API y las
     * ejecuciones (la página se redibuja) y dice cómo quedó todo.
     */
    public function actualizarEstado(): void
    {
        $motorActivo = \App\Services\InterruptorMotor::activo();

        try {
            $api = Http::timeout(2)
                ->get(rtrim((string) config('services.extractor.url', 'http://127.0.0.1:8001'), '/') . '/health')
                ->json('status') === 'ok';
        } catch (\Throwable) {
            $api = false;
        }

        $activa = EjecucionScraping::query()->enCurso()->latest('id')->first();
        $ultima = EjecucionScraping::query()->latest('id')->first();

        $partes = [
            $motorActivo ? 'Motor encendido' : 'Motor apagado: no se busca ni se extrae',
            $api ? 'API del extractor en línea' : 'API del extractor sin respuesta',
            $activa
                ? 'Hay una ejecución en curso (#' . $activa->id . ')'
                : ($ultima ? 'Última ejecución: #' . $ultima->id . ', ' . mb_strtolower(str_replace('_', ' ', (string) $ultima->estado)) : 'Sin ejecuciones registradas'),
        ];

        Notification::make()
            ->title('Estado actualizado')
            ->body(implode(' · ', $partes) . '.')
            ->{$motorActivo && $api ? 'success' : 'warning'}()
            ->send();
    }

    /** URL de la API del extractor (FastAPI en 127.0.0.1:8001). */
    private function apiExtractor(): string
    {
        return rtrim((string) config('services.extractor.url', 'http://127.0.0.1:8001'), '/');
    }

    /**
     * Estado del ciclo completo (GET /ciclo/estado): si hay uno en curso,
     * en qué fase va y el resumen del último. Null si la API no responde.
     *
     * @return array<string, mixed>|null
     */
    private function estadoCiclo(): ?array
    {
        try {
            $respuesta = Http::acceptJson()->timeout(2)->get($this->apiExtractor() . '/ciclo/estado');
        } catch (\Throwable) {
            return null;
        }

        return $respuesta->successful() && is_array($respuesta->json()) ? $respuesta->json() : null;
    }

    /** Texto de un «detail» de FastAPI, que puede ser texto o una lista de errores. */
    private static function detalleApi(\Illuminate\Http\Client\Response $respuesta): string
    {
        $detalle = $respuesta->json('detail');

        if (is_array($detalle)) {
            $detalle = collect($detalle)
                ->map(fn ($e) => is_array($e) ? ($e['msg'] ?? json_encode($e)) : (string) $e)
                ->implode(' ');
        }

        return is_string($detalle) && trim($detalle) !== ''
            ? $detalle
            : 'El motor respondió con HTTP ' . $respuesta->status() . '.';
    }

    /**
     * «Ejecutar ciclo»: el ciclo completo, igual que el automático de cada
     * 6 horas pero leyendo TODAS las fuentes oficiales sin esperar su
     * frecuencia: búsqueda en internet, evaluación, publicación, fuentes,
     * seguimiento y revalidación (POST /ciclo/ejecutar).
     *
     * Si la página se abrió desde una fuente (?fuente=), solo extrae esa.
     */
    public function ejecutarCiclo(): void
    {
        if (! InterruptorMotor::activo()) {
            Notification::make()
                ->title('Motor apagado')
                ->body('Enciende el motor para ejecutar un ciclo.')
                ->warning()
                ->send();

            return;
        }

        if ($this->fuente) {
            $this->extraerFuente();

            return;
        }

        try {
            // Con datos explícitos: sin ellos Laravel manda «[]» (una lista) y la
            // API espera un objeto.
            $respuesta = Http::acceptJson()->timeout(10)->post($this->apiExtractor() . '/ciclo/ejecutar', [
                'cantidad_google' => 10,
                'max_publicaciones' => 10,
            ]);
        } catch (\Throwable $error) {
            report($error);

            Notification::make()
                ->title('Motor de extracción no disponible')
                ->body('Laravel no pudo comunicarse con FastAPI. Verifica que el servicio esté ejecutándose.')
                ->danger()
                ->send();

            return;
        }

        if ($respuesta->status() !== 202) {
            Notification::make()
                ->title($respuesta->status() === 409 ? 'El motor ya está trabajando' : 'No se pudo iniciar el ciclo')
                ->body(self::detalleApi($respuesta))
                ->warning()
                ->send();

            return;
        }

        // La barra de progreso aparece sin esperar su siguiente consulta.
        $this->dispatch('ciclo-iniciado');

        Notification::make()
            ->title('Ciclo completo iniciado')
            ->body('Buscando en internet y en las ' . $this->fuentesCompatibles()->count() . ' fuentes oficiales activas. Corre en segundo plano; el avance se ve en esta página.')
            ->success()
            ->send();
    }

    /** Fuentes que el ciclo lee (activas, sin JavaScript y configuradas a mano). */
    private function fuentesCompatibles()
    {
        return Fuente::query()
            ->where('activa', true)
            ->where('requiere_javascript', false)
            ->get()
            ->reject(fn (Fuente $f) => filter_var(data_get($f->selector_config, 'creada_automaticamente'), FILTER_VALIDATE_BOOLEAN)
                || data_get($f->selector_config, 'programa_anual') !== null);
    }

    /** Extracción de la fuente elegida (la página se abrió desde ella). */
    private function extraerFuente(): void
    {
        if (EjecucionScraping::query()->enCurso()->exists()) {
            Notification::make()
                ->title('El motor ya está trabajando')
                ->body('Espera a que termine la ejecución actual antes de iniciar otra.')
                ->warning()
                ->send();

            return;
        }

        $fuente = Fuente::query()->find($this->fuente);

        if (! $fuente || ! $fuente->activa) {
            Notification::make()->title('Fuente inactiva')->body('La fuente seleccionada no existe o está desactivada.')->warning()->send();

            return;
        }

        if ($fuente->requiere_javascript) {
            Notification::make()
                ->title('Fuente todavía no compatible')
                ->body('Esta fuente requiere JavaScript. Su motor de extracción se integrará posteriormente.')
                ->warning()
                ->send();

            return;
        }

        try {
            $respuesta = Http::acceptJson()->timeout(5)->post($this->apiExtractor() . '/scraping/ejecutar', [
                'fuente_id' => $fuente->id,
                // Las ya registradas se saltan sin contar: el límite es de nuevas.
                'limite' => 30,
                'guardar' => true,
            ]);
        } catch (\Throwable $error) {
            report($error);

            Notification::make()
                ->title('Motor de extracción no disponible')
                ->body('Laravel no pudo comunicarse con FastAPI. Verifica que el servicio esté ejecutándose.')
                ->danger()
                ->send();

            return;
        }

        if ($respuesta->status() !== 202) {
            Notification::make()->title('No se pudo iniciar la extracción')->body(self::detalleApi($respuesta))->danger()->send();

            return;
        }

        Notification::make()
            ->title('Extracción iniciada')
            ->body('Se inició la extracción de ' . $fuente->nombre . '. El proceso continuará en segundo plano.')
            ->success()
            ->send();
    }


    /**
     * Carga inicial de convocatorias (extractor/app/carga_inicial.py): es
     * opcional y no arranca sola. El botón abre una ventana para elegir los
     * años (2025, 2026 o los dos), las fuentes y si se buscan noticias.
     */
    public function cargaInicialAction(): Action
    {
        return Action::make('cargaInicial')
            ->label(fn (): string => CargaInicial::estado()['completada'] ? 'Repetir carga' : 'Iniciar carga inicial')
            ->modalHeading('Descarga inicial de convocatorias')
            ->modalDescription('Elige qué años y qué fuentes descargar. Corre en segundo plano y puede tardar varias horas; no duplica convocatorias.')
            ->modalSubmitActionLabel('Iniciar descarga')
            ->modalWidth('lg')
            ->schema([
                CheckboxList::make('anios')
                    ->label('Años')
                    ->options(array_combine(CargaInicial::ANIOS, array_map('strval', CargaInicial::ANIOS)))
                    ->default(CargaInicial::ANIOS)
                    ->columns(2)
                    ->required()
                    ->validationMessages(['required' => 'Elige al menos un año.']),
                CheckboxList::make('fuentes')
                    ->label('Fuentes oficiales')
                    ->options(fn (): array => CargaInicial::fuentesDisponibles()->pluck('nombre', 'id')->all())
                    ->default(fn (): array => CargaInicial::fuentesDisponibles()->pluck('id')->map(fn ($id) => (int) $id)->all())
                    ->bulkToggleable(),
                Toggle::make('noticias')
                    ->label('Buscar también en noticias de Google')
                    ->default(true),
            ])
            ->action(function (array $data): void {
                $this->iniciarCargaInicial(
                    array_map('intval', $data['anios'] ?? []),
                    array_map('intval', $data['fuentes'] ?? []),
                    (bool) ($data['noticias'] ?? false),
                );
            });
    }

    /**
     * @param  list<int>  $anios
     * @param  list<int>  $fuentes
     */
    public function iniciarCargaInicial(array $anios, array $fuentes, bool $noticias): void
    {
        if ($anios === []) {
            Notification::make()->title('Elige al menos un año')->warning()->send();

            return;
        }

        if ($fuentes === [] && ! $noticias) {
            Notification::make()->title('Elige qué descargar')->body('Marca al menos una fuente o las noticias.')->warning()->send();

            return;
        }

        if (! InterruptorMotor::activo()) {
            Notification::make()->title('Motor apagado')->body('Enciende el motor para hacer la carga inicial.')->warning()->send();

            return;
        }

        try {
            $respuesta = CargaInicial::iniciar($fuentes, $noticias, auth()->user(), $anios, forzar: true);
        } catch (\Illuminate\Auth\Access\AuthorizationException $error) {
            Notification::make()->title('Sin permiso')->body($error->getMessage())->danger()->send();

            return;
        } catch (\Throwable $error) {
            report($error);
            Notification::make()->title('Motor de extracción no disponible')->body('Verifica que la API del extractor esté en línea.')->danger()->send();

            return;
        }

        if ($respuesta->status() !== 202) {
            Notification::make()->title('No se pudo iniciar la carga')->body(CargaInicial::mensajeError($respuesta))->warning()->send();

            return;
        }

        Notification::make()
            ->title('Carga inicial en marcha')
            ->body('Descargando convocatorias de ' . CargaInicial::textoAnios(CargaInicial::aniosValidos($anios)) . '. Corre en segundo plano y puede tardar varias horas. Recibirás una notificación al terminar.')
            ->success()
            ->send();
    }

    public function getTitle(): string
    {
        return 'Motor de Extracción';
    }

    protected function getViewData(): array
    {
        $fuenteContexto =
            $this->fuente
                ? Fuente::query()
                    ->find(
                        $this->fuente
                    )
                : null;

        /*
        |--------------------------------------------------------------------------
        | ESTADÍSTICAS GENERALES
        |--------------------------------------------------------------------------
        */

        $totalEjecuciones =
            EjecucionScraping::query()
                ->count();

        $totalFuentes =
            Fuente::query()
                ->count();

        $fuentesActivas =
            Fuente::query()
                ->where(
                    'activa',
                    true
                )
                ->count();

        $totalDetectadas =
            (int)
            EjecucionScraping::query()
                ->sum(
                    'total_encontradas'
                );

        $erroresPendientes =
            BitacoraError::query()
                ->where(
                    function ($query) {
                        $query
                            ->where(
                                'resuelto',
                                false
                            )
                            ->orWhereNull(
                                'resuelto'
                            );
                    }
                )
                ->count();

        /*
        |--------------------------------------------------------------------------
        | EJECUCIONES
        |--------------------------------------------------------------------------
        */

        $baseEjecuciones =
            EjecucionScraping::query();

        if ($fuenteContexto) {
            $baseEjecuciones
                ->whereHas(
                    'ejecucionesFuentes',
                    fn ($query) =>
                        $query->where(
                            'fuente_id',
                            $fuenteContexto->id
                        )
                );
        }

        $ejecuciones =
            (clone $baseEjecuciones)
                ->orderByDesc(
                    'fecha_inicio'
                )
                ->orderByDesc(
                    'id'
                )
                ->limit(6)
                ->get();

        $ultimaEjecucion =
            (clone $baseEjecuciones)
                ->with([
                    'ejecucionesFuentes.fuente',
                ])
                ->orderByDesc(
                    'fecha_inicio'
                )
                ->orderByDesc(
                    'id'
                )
                ->first();

        /*
        |--------------------------------------------------------------------------
        | EJECUCIÓN ACTIVA
        |--------------------------------------------------------------------------
        */

        $ejecucionActiva =
            EjecucionScraping::query()
                ->enCurso()
                ->orderByDesc(
                    'fecha_inicio'
                )
                ->first();

        /*
        |--------------------------------------------------------------------------
        | ALERTAS
        |--------------------------------------------------------------------------
        */

        $alertasQuery =
            BitacoraError::query()
                ->with([
                    'fuente',
                ])
                ->where(
                    function ($query) {
                        $query
                            ->where(
                                'resuelto',
                                false
                            )
                            ->orWhereNull(
                                'resuelto'
                            );
                    }
                );

        if ($fuenteContexto) {
            $alertasQuery
                ->where(
                    'fuente_id',
                    $fuenteContexto->id
                );
        }

        $alertas =
            $alertasQuery
                ->orderByDesc(
                    'created_at'
                )
                ->orderByDesc(
                    'id'
                )
                ->limit(5)
                ->get();

        /*
        |--------------------------------------------------------------------------
        | PROGRESO DE ÚLTIMA EJECUCIÓN
        |--------------------------------------------------------------------------
        */

        $porcentajeExito = 0;

        if (
            $ultimaEjecucion
            && (int)
                $ultimaEjecucion
                    ->total_fuentes
                > 0
        ) {
            $porcentajeExito =
                round(
                    (
                        (int)
                        $ultimaEjecucion
                            ->fuentes_exitosas

                        /

                        (int)
                        $ultimaEjecucion
                            ->total_fuentes
                    )
                    * 100,
                    1
                );
        }

        // Estado real de la API del extractor (FastAPI en 127.0.0.1:8001).
        try {
            $apiDisponible = Http::timeout(2)
                ->get(rtrim((string) config('services.extractor.url', 'http://127.0.0.1:8001'), '/') . '/health')
                ->json('status') === 'ok';
        } catch (\Throwable) {
            $apiDisponible = false;
        }

        return $this->datosInterruptor() + [
            'apiDisponible' => $apiDisponible,

            // Ciclo completo (botón «Ejecutar ciclo» o el automático).
            'ciclo' => $apiDisponible ? $this->estadoCiclo() : null,

            'cargaInicial' => \App\Services\CargaInicial::estado(),

            'fuenteContexto' =>
                $fuenteContexto,

            'totalEjecuciones' =>
                $totalEjecuciones,

            'totalFuentes' =>
                $totalFuentes,

            'fuentesActivas' =>
                $fuentesActivas,

            'totalDetectadas' =>
                $totalDetectadas,

            'erroresPendientes' =>
                $erroresPendientes,

            'ejecuciones' =>
                $ejecuciones,

            'ultimaEjecucion' =>
                $ultimaEjecucion,

            'ejecucionActiva' =>
                $ejecucionActiva,

            'alertas' =>
                $alertas,

            'porcentajeExito' =>
                $porcentajeExito,
        ];
    }
}
