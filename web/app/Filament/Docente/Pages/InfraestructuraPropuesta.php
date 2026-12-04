<?php

namespace App\Filament\Docente\Pages;

use App\Filament\Concerns\RolDelPanel;
use App\Models\Evidencia;
use App\Models\Propuesta;
use App\Models\ProyectoInfraestructura;
use App\Models\User;
use App\Rules\LongitudTexto;
use App\Services\ExportadorFam;
use App\Services\RevisionPropuesta;
use App\Support\TextoEnriquecido;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\WithFileUploads;

/**
 * Propuesta de infraestructura como la pide el módulo FAM (equipo y obra)
 * del SISAD del TecNM:
 *
 *  - Etapa 1 «Registro de metas»: hasta 5 proyectos priorizados de obra o
 *    equipo, con su responsable, costo con IVA (sin decimales), criterios
 *    de la SES y matrícula; y el oficio de solicitud firmado (PDF < 8 MB).
 *  - Etapa 2 «Integración de proyecto»: número de oficio, introducción,
 *    diagnóstico, justificación, objetivos, especificaciones, conclusión y
 *    documentación soporte.
 *
 * Exporta el oficio y el proyecto en PDF, y un Excel con ambas etapas.
 */
class InfraestructuraPropuesta extends Page
{
    use RolDelPanel;
    use WithFileUploads;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'FAM: proyectos de infraestructura';

    protected string $view = 'filament.docente.pages.infraestructura-propuesta';

    protected ?string $heading = '';

    /** El SISAD admite el oficio en PDF de menos de 8 MB. */
    public const OFICIO_MAX_KB = 8000;

    #[Locked]
    public int $propuestaId;

    /** Datos del plantel y del oficio. */
    public string $plantel = '';

    public string $director = '';

    public string $numeroOficio = '';

    /** Textos generales de la Etapa 2 (con formato). */
    public string $introduccionGeneral = '';

    public string $diagnostico = '';

    public string $objetivoGeneral = '';

    public string $conclusion = '';

    /** Proyecto que se edita (null = ninguno; 0 = nuevo). */
    public ?int $proyectoEditando = null;

    public array $proyecto = [];

    /** Proyecto al que se agrega un documento. */
    public ?int $laminaProyectoId = null;

    public string $laminaTipo = '';

    public string $laminaNombre = '';

    public $laminaArchivo = null;

    public $oficioArchivo = null;

    public static function canAccess(): bool
    {
        $usuario = auth()->user();

        return $usuario instanceof User
            && (bool) $usuario->estado
            && $usuario->tieneRol(static::rolDelPanel());
    }

    public function mount(): void
    {
        $id = request()->integer('propuesta');
        abort_if($id <= 0, 404, 'Propuesta no especificada.');

        $propuesta = Propuesta::query()->whereKey($id)->where('user_id', auth()->id())->firstOrFail();

        $this->propuestaId = $propuesta->id;
        $this->plantel = (string) ($propuesta->fam_plantel ?? '');
        $this->director = (string) ($propuesta->fam_director ?? '');
        $this->numeroOficio = (string) ($propuesta->fam_numero_oficio ?? '');
        $this->introduccionGeneral = (string) ($propuesta->fam_introduccion ?? '');
        $this->diagnostico = (string) ($propuesta->diagnostico ?? '');
        $this->objetivoGeneral = (string) ($propuesta->fam_objetivo_general ?? '');
        $this->conclusion = (string) ($propuesta->fam_conclusion ?? '');
    }

    public function usarFormatoInfraestructura(): void
    {
        $propuesta = $this->propuestaEditable();

        if (! $propuesta) {
            return;
        }

        $propuesta->tipo = 'INFRAESTRUCTURA';
        $this->marcarEdicion($propuesta);

        Notification::make()
            ->title('Propuesta FAM')
            ->body('Registra hasta 5 proyectos de obra o equipo como en el SISAD y sube el oficio de solicitud.')
            ->success()
            ->send();
    }

    public function usarFormatoInvestigacion(): void
    {
        $propuesta = $this->propuestaEditable();

        if (! $propuesta) {
            return;
        }

        // Los proyectos y sus documentos se conservan por si vuelve a cambiar.
        $propuesta->tipo = 'INVESTIGACION';
        $this->marcarEdicion($propuesta);
    }

    public function guardarDatosFam(): void
    {
        $propuesta = $this->propuestaEditable();

        if (! $propuesta) {
            return;
        }

        $this->validate([
            'plantel' => ['nullable', 'string', 'max:200'],
            'director' => ['nullable', 'string', 'max:200'],
            'numeroOficio' => ['nullable', 'string', 'max:50'],
        ], [
            'numeroOficio.max' => 'El SISAD admite hasta 50 caracteres en el número de oficio.',
        ]);

        $propuesta->fill([
            'fam_plantel' => trim($this->plantel) ?: null,
            'fam_director' => trim($this->director) ?: null,
            'fam_numero_oficio' => trim($this->numeroOficio) ?: null,
        ]);
        $this->marcarEdicion($propuesta);

        Notification::make()->title('Datos del oficio guardados')->success()->send();
    }

    /** Introducción, diagnóstico, objetivo general y conclusión (Etapa 2). */
    public function guardarIntegracion(): void
    {
        $propuesta = $this->propuestaEditable();

        if (! $propuesta) {
            return;
        }

        $campos = [
            'introduccionGeneral' => 'fam_introduccion',
            'diagnostico' => 'diagnostico',
            'objetivoGeneral' => 'fam_objetivo_general',
            'conclusion' => 'fam_conclusion',
        ];

        $this->validate(collect($campos)->mapWithKeys(fn ($columna, $propiedad) => [
            $propiedad => ['nullable', 'string', 'max:400000', new LongitudTexto(Propuesta::LIMITES_FAM[$columna])],
        ])->all());

        foreach ($campos as $propiedad => $columna) {
            $html = TextoEnriquecido::sanear($this->{$propiedad});
            $propuesta->{$columna} = $html !== '' ? $html : null;
        }

        $this->marcarEdicion($propuesta);

        Notification::make()->title('Integración guardada')->success()->send();
    }

    public function nuevoProyecto(): void
    {
        $propuesta = $this->propuestaEditable();

        if (! $propuesta) {
            return;
        }

        if ($propuesta->proyectosInfraestructura()->count() >= ProyectoInfraestructura::MAXIMO_POR_PROPUESTA) {
            Notification::make()
                ->title('Máximo 5 proyectos')
                ->body('El SISAD admite hasta 5 proyectos de obra o equipo por plantel.')
                ->warning()
                ->send();

            return;
        }

        // El responsable y la matrícula (formato 911) suelen repetirse.
        $anterior = $propuesta->proyectosInfraestructura()->reorder('prioridad', 'desc')->first();

        $this->resetValidation();
        $this->proyectoEditando = 0;
        $this->proyecto = [
            'rubro' => 'OBRA',
            'tipo_proyecto' => 'OBRA_NUEVA',
            'criterios' => [],
            'objetivos_especificos' => ['', '', ''],
            ...($anterior ? $anterior->only(['responsable_nombre', 'responsable_cargo', 'responsable_telefono', 'responsable_correo', 'matricula']) : []),
        ];
    }

    public function editarProyecto(int $id): void
    {
        $proyecto = $this->proyectoDelUsuario($id);

        $this->resetValidation();
        $this->proyectoEditando = $proyecto->id;
        $this->proyecto = [
            ...$proyecto->only([
                'rubro', 'nombre', 'tipo_proyecto', 'responsable_nombre', 'responsable_cargo',
                'responsable_telefono', 'responsable_correo', 'tipo_obra', 'tipo_obra_otro', 'etapa_obra',
                'descripcion', 'uso', 'impacto', 'impacto_negativo', 'costo_total', 'matricula',
                'incremento_matricula', 'superficie_m2', 'introduccion', 'justificacion',
            ]),
            'criterios' => array_values((array) ($proyecto->criterios ?? [])),
            'objetivos_especificos' => array_pad(array_slice($proyecto->objetivosEspecificos(), 0, 3), 3, ''),
        ];
    }

    public function cancelarProyecto(): void
    {
        $this->proyectoEditando = null;
        $this->proyecto = [];
        $this->resetValidation();
    }

    public function guardarProyecto(): void
    {
        $propuesta = $this->propuestaEditable();

        if (! $propuesta || $this->proyectoEditando === null) {
            return;
        }

        // El SISAD pide montos sin signos, comas ni puntos: se quitan el
        // signo de pesos, las comas y los espacios; un punto es un decimal.
        if (isset($this->proyecto['costo_total']) && is_string($this->proyecto['costo_total'])) {
            $this->proyecto['costo_total'] = preg_replace('/[\s$,]/', '', $this->proyecto['costo_total']);
        }

        $limite = fn (string $campo) => ['nullable', 'string', 'max:' . ProyectoInfraestructura::LIMITES[$campo]];
        $entero = ['nullable', 'integer', 'min:0', 'max:10000000'];
        $esEquipo = ($this->proyecto['rubro'] ?? '') === 'EQUIPO';

        $datos = $this->validate([
            'proyecto.rubro' => ['required', Rule::in(array_keys(ProyectoInfraestructura::RUBROS))],
            'proyecto.nombre' => ['required', 'string', 'max:' . ProyectoInfraestructura::LIMITES['nombre']],
            'proyecto.tipo_proyecto' => ['required', Rule::in(array_keys(ProyectoInfraestructura::TIPOS))],
            'proyecto.responsable_nombre' => ['nullable', 'string', 'max:200'],
            'proyecto.responsable_cargo' => ['nullable', 'string', 'max:200'],
            'proyecto.responsable_telefono' => ['nullable', 'string', 'max:20', 'regex:/^[\d\s()+-]{10,20}$/'],
            'proyecto.responsable_correo' => ['nullable', 'email', 'max:150'],
            'proyecto.tipo_obra' => ['nullable', Rule::in(array_keys(ProyectoInfraestructura::TIPOS_OBRA))],
            'proyecto.tipo_obra_otro' => $limite('tipo_obra_otro'),
            'proyecto.etapa_obra' => ['nullable', Rule::in(array_keys(ProyectoInfraestructura::ETAPAS_OBRA))],
            'proyecto.descripcion' => $limite('descripcion'),
            'proyecto.uso' => $limite('uso'),
            'proyecto.impacto' => $limite('impacto'),
            'proyecto.impacto_negativo' => $limite('impacto_negativo'),
            'proyecto.costo_total' => [
                'nullable', 'integer', 'min:1', 'max:99999999999',
                ...($esEquipo ? ['min:' . ProyectoInfraestructura::minimoEquipoConIva()] : []),
            ],
            'proyecto.criterios' => ['array'],
            'proyecto.criterios.*' => [Rule::in(array_keys(ProyectoInfraestructura::CRITERIOS))],
            'proyecto.matricula' => $entero,
            'proyecto.incremento_matricula' => $entero,
            'proyecto.superficie_m2' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'proyecto.introduccion' => $limite('introduccion'),
            'proyecto.justificacion' => ['nullable', 'string', 'max:' . ProyectoInfraestructura::LIMITE_JUSTIFICACIONES],
            'proyecto.objetivos_especificos' => ['array', 'max:3'],
            'proyecto.objetivos_especificos.*' => ['nullable', 'string', 'max:' . ProyectoInfraestructura::LIMITE_OBJETIVOS],
        ], [
            'proyecto.nombre.required' => 'Escribe el nombre del proyecto (igual que en el oficio).',
            'proyecto.responsable_telefono.regex' => 'Escribe un teléfono celular de 10 dígitos.',
            'proyecto.costo_total.integer' => 'Escribe el costo en pesos, sin decimales.',
            'proyecto.costo_total.min' => $esEquipo
                ? 'Para equipamiento el mínimo es $1,000,000 antes de IVA ($' . number_format(ProyectoInfraestructura::minimoEquipoConIva()) . ' con IVA).'
                : 'Escribe el costo total con IVA.',
            'proyecto.*.max' => 'El texto pasa del límite del SISAD (:max caracteres).',
        ])['proyecto'];

        $datos = collect($datos)
            ->map(fn ($valor) => is_string($valor) ? (trim($valor) === '' ? null : trim($valor)) : $valor)
            ->all();

        $datos['criterios'] = array_values(array_unique((array) ($datos['criterios'] ?? [])));
        $datos['objetivos_especificos'] = array_values(array_filter(
            array_map(fn ($o) => trim((string) $o), (array) ($datos['objetivos_especificos'] ?? [])),
            fn ($o) => $o !== ''
        ));

        // Cada rubro guarda solo lo de su formulario.
        if ($datos['rubro'] === 'EQUIPO') {
            $datos = [...$datos, 'tipo_obra' => null, 'tipo_obra_otro' => null, 'etapa_obra' => null, 'uso' => null, 'superficie_m2' => null];
        } else {
            $datos['impacto'] = null;

            if (($datos['tipo_obra'] ?? null) !== 'OTROS') {
                $datos['tipo_obra_otro'] = null;
            }
        }

        $this->validarLimitesCompartidos($propuesta, $datos);

        DB::transaction(function () use ($propuesta, $datos): void {
            if ($this->proyectoEditando === 0) {
                // Bloquea la propuesta: dos altas a la vez no toman la misma prioridad.
                Propuesta::query()->whereKey($propuesta->id)->lockForUpdate()->first();

                if ($propuesta->proyectosInfraestructura()->count() >= ProyectoInfraestructura::MAXIMO_POR_PROPUESTA) {
                    throw ValidationException::withMessages(['proyecto.nombre' => 'El SISAD admite hasta 5 proyectos.']);
                }

                $prioridad = ((int) $propuesta->proyectosInfraestructura()->max('prioridad')) + 1;
                $propuesta->proyectosInfraestructura()->create([...$datos, 'prioridad' => $prioridad]);
            } else {
                $this->proyectoDelUsuario($this->proyectoEditando)->update($datos);
            }
        });

        $this->marcarEdicion($propuesta);
        $this->cancelarProyecto();

        Notification::make()->title('Proyecto guardado')->success()->send();
    }

    public function moverProyecto(int $id, string $direccion): void
    {
        $propuesta = $this->propuestaEditable();

        if (! $propuesta) {
            return;
        }

        $proyecto = $this->proyectoDelUsuario($id);
        $vecino = $propuesta->proyectosInfraestructura()
            ->where('prioridad', $direccion === 'arriba' ? '<' : '>', $proyecto->prioridad)
            ->reorder('prioridad', $direccion === 'arriba' ? 'desc' : 'asc')
            ->first();

        if (! $vecino) {
            return;
        }

        // La prioridad es única por propuesta: se intercambia en tres pasos.
        DB::transaction(function () use ($proyecto, $vecino): void {
            [$a, $b] = [$proyecto->prioridad, $vecino->prioridad];
            $proyecto->update(['prioridad' => 0]);
            $vecino->update(['prioridad' => $a]);
            $proyecto->update(['prioridad' => $b]);
        });

        $this->marcarEdicion($propuesta);
    }

    public function eliminarProyecto(int $id): void
    {
        $propuesta = $this->propuestaEditable();

        if (! $propuesta) {
            return;
        }

        $proyecto = $this->proyectoDelUsuario($id);

        DB::transaction(function () use ($propuesta, $proyecto): void {
            foreach ($proyecto->laminas as $lamina) {
                if (filled($lamina->ruta_archivo)) {
                    Storage::disk('local')->delete($lamina->ruta_archivo);
                }
            }

            $proyecto->delete();

            // Prioridades seguidas (1, 2, 3…).
            foreach ($propuesta->proyectosInfraestructura()->get() as $i => $restante) {
                $restante->update(['prioridad' => $i + 1]);
            }
        });

        $this->marcarEdicion($propuesta);

        Notification::make()
            ->title('Proyecto eliminado')
            ->body('Sus conceptos de presupuesto y actividades del cronograma se conservan sin proyecto asignado.')
            ->success()
            ->send();
    }

    public function abrirLamina(int $proyectoId, string $tipo = ''): void
    {
        $proyecto = $this->proyectoDelUsuario($proyectoId);

        $this->resetValidation();
        $this->laminaProyectoId = $proyecto->id;
        $this->laminaTipo = array_key_exists($tipo, ProyectoInfraestructura::LAMINAS) ? $tipo : '';
        $this->laminaNombre = match ($this->laminaTipo) {
            '' => '',
            // El SISAD pide nombrarlo «Prioridad N IT <plantel>».
            'ESPECIFICACIONES_PDF', 'ESPECIFICACIONES_EXCEL' => $proyecto->nombreEspecificaciones($this->plantel),
            default => ProyectoInfraestructura::LAMINAS[$this->laminaTipo],
        };
        $this->laminaArchivo = null;
    }

    public function cerrarLamina(): void
    {
        $this->laminaProyectoId = null;
        $this->laminaTipo = '';
        $this->laminaNombre = '';
        $this->laminaArchivo = null;
        $this->resetValidation();
    }

    public function guardarLamina(): void
    {
        $propuesta = $this->propuestaEditable();

        if (! $propuesta || ! $this->laminaProyectoId) {
            return;
        }

        $proyecto = $this->proyectoDelUsuario($this->laminaProyectoId);
        $extensiones = ProyectoInfraestructura::EXTENSIONES[$this->laminaTipo] ?? 'pdf,jpg,jpeg,png,webp,xlsx,xls,docx';

        $this->validate([
            'laminaTipo' => ['required', Rule::in(array_keys(ProyectoInfraestructura::LAMINAS))],
            'laminaNombre' => ['required', 'string', 'max:255'],
            'laminaArchivo' => ['required', 'file', 'max:15360', 'mimes:' . $extensiones],
        ], [
            'laminaTipo.required' => 'Elige qué documento es.',
            'laminaArchivo.required' => 'Adjunta el archivo.',
            'laminaArchivo.mimes' => 'Este documento debe ser: ' . str_replace(',', ', ', $extensiones) . '.',
            'laminaArchivo.max' => 'El archivo no debe pesar más de 15 MB.',
        ]);

        $ruta = $this->laminaArchivo->store('evidencias/propuestas/' . $propuesta->id . '/fam', 'local');

        try {
            Evidencia::create([
                'propuesta_id' => $propuesta->id,
                'proyecto_infraestructura_id' => $proyecto->id,
                'tipo_lamina' => $this->laminaTipo,
                'nombre' => trim($this->laminaNombre),
                'ruta_archivo' => $ruta,
            ]);
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($ruta);
            report($e);
            Notification::make()->title('No se pudo guardar el documento')->danger()->send();

            return;
        }

        $this->marcarEdicion($propuesta);
        $this->cerrarLamina();

        Notification::make()->title('Documento agregado')->success()->send();
    }

    public function eliminarLamina(int $id): void
    {
        $propuesta = $this->propuestaEditable();

        if (! $propuesta) {
            return;
        }

        $lamina = $this->laminaDelUsuario($id);

        if (filled($lamina->ruta_archivo)) {
            Storage::disk('local')->delete($lamina->ruta_archivo);
        }

        $lamina->delete();
        $this->marcarEdicion($propuesta);
    }

    public function descargarLamina(int $id): mixed
    {
        $lamina = $this->laminaDelUsuario($id);

        abort_if(blank($lamina->ruta_archivo) || ! Storage::disk('local')->exists($lamina->ruta_archivo), 404);

        $extension = pathinfo($lamina->ruta_archivo, PATHINFO_EXTENSION);

        return Storage::disk('local')->download(
            $lamina->ruta_archivo,
            (Str::slug($lamina->nombre) ?: 'documento') . ($extension !== '' ? '.' . $extension : '')
        );
    }

    /** Oficio de solicitud firmado por la dirección (Etapa 1). */
    public function guardarOficio(): void
    {
        $propuesta = $this->propuestaEditable();

        if (! $propuesta) {
            return;
        }

        $this->validate([
            'oficioArchivo' => ['required', 'file', 'mimes:pdf', 'max:' . self::OFICIO_MAX_KB],
        ], [
            'oficioArchivo.required' => 'Adjunta el oficio firmado.',
            'oficioArchivo.mimes' => 'El SISAD pide el oficio en PDF.',
            'oficioArchivo.max' => 'El oficio debe pesar menos de 8 MB.',
        ]);

        $ruta = $this->oficioArchivo->store('evidencias/propuestas/' . $propuesta->id . '/fam', 'local');
        $anteriores = Evidencia::query()
            ->where('propuesta_id', $propuesta->id)
            ->where('tipo_lamina', Propuesta::OFICIO_SOLICITUD)
            ->whereNull('proyecto_infraestructura_id')
            ->get();

        try {
            Evidencia::create([
                'propuesta_id' => $propuesta->id,
                'tipo_lamina' => Propuesta::OFICIO_SOLICITUD,
                'nombre' => 'Oficio de solicitud FAM' . ($propuesta->fam_numero_oficio ? ' ' . $propuesta->fam_numero_oficio : ''),
                'ruta_archivo' => $ruta,
            ]);
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($ruta);
            report($e);
            Notification::make()->title('No se pudo guardar el oficio')->danger()->send();

            return;
        }

        // Solo vale el último oficio.
        foreach ($anteriores as $anterior) {
            if (filled($anterior->ruta_archivo)) {
                Storage::disk('local')->delete($anterior->ruta_archivo);
            }

            $anterior->delete();
        }

        $this->oficioArchivo = null;
        $this->marcarEdicion($propuesta);

        Notification::make()->title('Oficio cargado')->success()->send();
    }

    public function descargarOficioGenerado(): mixed
    {
        return ExportadorFam::oficioPdf($this->propuestaDelUsuario());
    }

    public function descargarProyectoPdf(): mixed
    {
        return ExportadorFam::proyectoPdf($this->propuestaDelUsuario());
    }

    public function descargarExcel(): mixed
    {
        return ExportadorFam::excel($this->propuestaDelUsuario());
    }

    protected function getViewData(): array
    {
        $propuesta = Propuesta::query()
            ->with([
                'convocatoria',
                'oficioSolicitud',
                'proyectosInfraestructura.itemsPresupuesto',
                'proyectosInfraestructura.laminas',
            ])
            ->whereKey($this->propuestaId)
            ->where('user_id', auth()->id())
            ->firstOrFail();

        $proyectos = $propuesta->proyectosInfraestructura;

        return [
            'propuesta' => $propuesta,
            'editable' => in_array($propuesta->estado, RevisionPropuesta::EDITABLES, true),
            'proyectos' => $proyectos,
            'rubros' => ProyectoInfraestructura::RUBROS,
            'tipos' => ProyectoInfraestructura::TIPOS,
            'tiposObra' => ProyectoInfraestructura::TIPOS_OBRA,
            'etapasObra' => ProyectoInfraestructura::ETAPAS_OBRA,
            'criterios' => ProyectoInfraestructura::CRITERIOS,
            'laminas' => ProyectoInfraestructura::LAMINAS,
            'requeridas' => ProyectoInfraestructura::LAMINAS_REQUERIDAS,
            'limites' => ProyectoInfraestructura::LIMITES,
            'limitesFam' => Propuesta::LIMITES_FAM,
            'maximo' => ProyectoInfraestructura::MAXIMO_POR_PROPUESTA,
            'minimoEquipo' => ProyectoInfraestructura::minimoEquipoConIva(),
            'costoM2' => ProyectoInfraestructura::COSTO_M2_REFERENCIA,
            'total' => $proyectos->sum(fn (ProyectoInfraestructura $p) => $p->montoSolicitado()),
            'faltantesGenerales' => $propuesta->faltantesFam(),
            'excesos' => RevisionPropuesta::excesosFam($proyectos),
            'usoJustificaciones' => $proyectos->sum(fn ($p) => mb_strlen((string) $p->justificacion)),
            'usoObjetivos' => $proyectos->sum(fn ($p) => mb_strlen(implode('', $p->objetivosEspecificos()))),
            'sinProyecto' => $propuesta->itemsPresupuesto()->whereNull('proyecto_infraestructura_id')->count(),
        ];
    }

    /**
     * Las justificaciones y los objetivos específicos comparten 10,000
     * caracteres entre todos los proyectos.
     */
    private function validarLimitesCompartidos(Propuesta $propuesta, array $datos): void
    {
        $otros = $propuesta->proyectosInfraestructura()
            ->when($this->proyectoEditando, fn ($q) => $q->whereKeyNot($this->proyectoEditando))
            ->get();

        $justificaciones = $otros->sum(fn ($p) => mb_strlen((string) $p->justificacion)) + mb_strlen((string) ($datos['justificacion'] ?? ''));
        $objetivos = $otros->sum(fn ($p) => mb_strlen(implode('', $p->objetivosEspecificos()))) + mb_strlen(implode('', $datos['objetivos_especificos']));

        $errores = [];

        if ($justificaciones > ProyectoInfraestructura::LIMITE_JUSTIFICACIONES) {
            $errores['proyecto.justificacion'] = 'Las justificaciones de todos los proyectos sumarían ' . number_format($justificaciones) . ' caracteres; el SISAD admite 10,000 en total.';
        }

        if ($objetivos > ProyectoInfraestructura::LIMITE_OBJETIVOS) {
            $errores['proyecto.objetivos_especificos'] = 'Los objetivos específicos de todos los proyectos sumarían ' . number_format($objetivos) . ' caracteres; el SISAD admite 10,000 en total.';
        }

        if ($errores !== []) {
            throw ValidationException::withMessages($errores);
        }
    }

    private function propuestaDelUsuario(): Propuesta
    {
        return Propuesta::query()->whereKey($this->propuestaId)->where('user_id', auth()->id())->firstOrFail();
    }

    private function propuestaEditable(): ?Propuesta
    {
        $propuesta = $this->propuestaDelUsuario();

        if (! in_array($propuesta->estado, RevisionPropuesta::EDITABLES, true)) {
            Notification::make()
                ->title('Propuesta de solo lectura')
                ->body('Esta propuesta ya no puede modificarse debido a su estado actual.')
                ->warning()
                ->send();

            return null;
        }

        return $propuesta;
    }

    private function proyectoDelUsuario(int $id): ProyectoInfraestructura
    {
        return ProyectoInfraestructura::query()
            ->whereKey($id)
            ->where('propuesta_id', $this->propuestaId)
            ->whereHas('propuesta', fn ($query) => $query->where('user_id', auth()->id()))
            ->firstOrFail();
    }

    /** Documento de un proyecto o el oficio de solicitud de la propuesta. */
    private function laminaDelUsuario(int $id): Evidencia
    {
        return Evidencia::query()
            ->whereKey($id)
            ->where('propuesta_id', $this->propuestaId)
            ->where(fn ($q) => $q
                ->whereNotNull('proyecto_infraestructura_id')
                ->orWhere('tipo_lamina', Propuesta::OFICIO_SOLICITUD))
            ->whereHas('propuesta', fn ($query) => $query->where('user_id', auth()->id()))
            ->firstOrFail();
    }

    private function marcarEdicion(Propuesta $propuesta): void
    {
        if (in_array($propuesta->estado, ['BORRADOR', 'GENERADA', 'LISTA'], true)) {
            $propuesta->estado = 'EDITANDO';
        }

        $propuesta->touch();
        $propuesta->save();
    }
}
