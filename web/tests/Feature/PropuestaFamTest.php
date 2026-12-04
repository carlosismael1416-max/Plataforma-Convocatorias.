<?php

namespace Tests\Feature;

use App\Filament\Docente\Pages\InfraestructuraPropuesta;
use App\Models\Evidencia;
use App\Models\Propuesta;
use App\Models\ProyectoInfraestructura;
use App\Models\User;
use App\Services\RevisionPropuesta;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** Propuesta de infraestructura según el módulo FAM del SISAD (etapas 1 y 2). */
class PropuestaFamTest extends TestCase
{
    use RefreshDatabase;

    private User $docente;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->docente = $this->usuarioConRol('DOCENTE');
        $this->actingAs($this->docente);
        Filament::setCurrentPanel(Filament::getPanel('docente'));
    }

    private function propuestaFam(array $datos = []): Propuesta
    {
        return Propuesta::create([
            'user_id' => $this->docente->id,
            'convocatoria_id' => $this->convocatoria(['fecha_cierre' => today()->addDays(20)])->id,
            'tipo' => 'INFRAESTRUCTURA',
            'titulo' => 'FAM 2027',
            'resumen' => 'Resumen del FAM',
            'estado' => 'EDITANDO',
            ...$datos,
        ]);
    }

    private function pagina(Propuesta $propuesta)
    {
        return Livewire::withQueryParams(['propuesta' => $propuesta->id])->test(InfraestructuraPropuesta::class);
    }

    private function proyectoCompleto(Propuesta $propuesta, int $prioridad, string $rubro = 'OBRA'): ProyectoInfraestructura
    {
        $proyecto = $propuesta->proyectosInfraestructura()->create([
            'prioridad' => $prioridad,
            'rubro' => $rubro,
            'nombre' => "Proyecto {$prioridad}",
            'tipo_proyecto' => $rubro === 'OBRA' ? 'OBRA_NUEVA' : 'EQUIPAMIENTO',
            'responsable_nombre' => 'Ana Pérez',
            'responsable_cargo' => 'Subdirección de Planeación',
            'responsable_telefono' => '9851234567',
            'responsable_correo' => 'ana@itsva.edu.mx',
            'tipo_obra' => $rubro === 'OBRA' ? 'BIBLIOTECA' : null,
            'etapa_obra' => $rubro === 'OBRA' ? 'PRIMERA_ETAPA' : null,
            'descripcion' => 'Descripción',
            'uso' => $rubro === 'OBRA' ? 'Uso' : null,
            'impacto' => $rubro === 'EQUIPO' ? 'Impacto' : null,
            'impacto_negativo' => 'Impacto negativo',
            'costo_total' => 2_000_000,
            'criterios' => ['ACADEMICA'],
            'matricula' => 1500,
            'incremento_matricula' => 120,
            'introduccion' => 'Introducción',
            'justificacion' => 'Justificación',
            'objetivos_especificos' => ['Objetivo 1', 'Objetivo 2'],
        ]);

        foreach (ProyectoInfraestructura::LAMINAS_REQUERIDAS[$rubro] as $tipo) {
            Evidencia::create(['propuesta_id' => $propuesta->id, 'proyecto_infraestructura_id' => $proyecto->id, 'tipo_lamina' => $tipo, 'nombre' => $tipo]);
        }

        return $proyecto;
    }

    public function test_registra_un_proyecto_de_obra_con_los_campos_del_sisad(): void
    {
        $propuesta = $this->propuestaFam();

        $this->pagina($propuesta)
            ->call('nuevoProyecto')
            ->set('proyecto.rubro', 'OBRA')
            ->set('proyecto.nombre', 'Construcción de biblioteca')
            ->set('proyecto.tipo_obra', 'BIBLIOTECA')
            ->set('proyecto.costo_total', '$10,000,000')
            ->set('proyecto.criterios', ['MATRICULA', 'ACADEMICA'])
            ->set('proyecto.objetivos_especificos', ['Uno', 'Dos', ''])
            ->call('guardarProyecto')
            ->assertHasNoErrors();

        $proyecto = $propuesta->proyectosInfraestructura()->first();
        $this->assertSame(1, $proyecto->prioridad);
        $this->assertSame(10_000_000, $proyecto->costo_total);
        $this->assertSame(['MATRICULA', 'ACADEMICA'], $proyecto->criterios);
        $this->assertSame(['Uno', 'Dos'], $proyecto->objetivos_especificos);
    }

    public function test_el_costo_va_sin_decimales_y_el_equipo_pide_un_millon_antes_de_iva(): void
    {
        $propuesta = $this->propuestaFam();

        $this->pagina($propuesta)
            ->call('nuevoProyecto')
            ->set('proyecto.nombre', 'Obra')
            ->set('proyecto.costo_total', '1500000.50')
            ->call('guardarProyecto')
            ->assertHasErrors(['proyecto.costo_total']);

        $this->pagina($propuesta)
            ->call('nuevoProyecto')
            ->set('proyecto.rubro', 'EQUIPO')
            ->set('proyecto.tipo_proyecto', 'EQUIPAMIENTO')
            ->set('proyecto.nombre', 'Equipo de laboratorio')
            ->set('proyecto.costo_total', '1100000')
            ->call('guardarProyecto')
            ->assertHasErrors(['proyecto.costo_total']);

        $this->pagina($propuesta)
            ->call('nuevoProyecto')
            ->set('proyecto.rubro', 'EQUIPO')
            ->set('proyecto.tipo_proyecto', 'EQUIPAMIENTO')
            ->set('proyecto.nombre', 'Equipo de laboratorio')
            ->set('proyecto.costo_total', '1160000')
            ->call('guardarProyecto')
            ->assertHasNoErrors();

        $this->assertSame(1, $propuesta->proyectosInfraestructura()->count());
    }

    public function test_respeta_los_limites_de_caracteres_y_el_maximo_de_cinco(): void
    {
        $propuesta = $this->propuestaFam();

        $this->pagina($propuesta)
            ->call('nuevoProyecto')
            ->set('proyecto.nombre', 'Obra')
            ->set('proyecto.descripcion', str_repeat('a', 1001))
            ->call('guardarProyecto')
            ->assertHasErrors(['proyecto.descripcion']);

        foreach (range(1, 5) as $prioridad) {
            $this->proyectoCompleto($propuesta, $prioridad);
        }

        $this->pagina($propuesta)->call('nuevoProyecto')->assertSet('proyectoEditando', null);
    }

    public function test_las_justificaciones_comparten_diez_mil_caracteres(): void
    {
        $propuesta = $this->propuestaFam();
        $this->proyectoCompleto($propuesta, 1)->update(['justificacion' => str_repeat('a', 9000)]);

        $this->pagina($propuesta)
            ->call('nuevoProyecto')
            ->set('proyecto.nombre', 'Segunda obra')
            ->set('proyecto.justificacion', str_repeat('b', 1500))
            ->call('guardarProyecto')
            ->assertHasErrors(['proyecto.justificacion']);
    }

    public function test_el_oficio_debe_ser_pdf_menor_a_ocho_megas_y_se_reemplaza(): void
    {
        $propuesta = $this->propuestaFam();

        $this->pagina($propuesta)
            ->set('oficioArchivo', UploadedFile::fake()->create('oficio.docx', 100))
            ->call('guardarOficio')
            ->assertHasErrors(['oficioArchivo']);

        $this->pagina($propuesta)
            ->set('oficioArchivo', UploadedFile::fake()->create('oficio.pdf', 9000, 'application/pdf'))
            ->call('guardarOficio')
            ->assertHasErrors(['oficioArchivo']);

        foreach ([1, 2] as $vez) {
            $this->pagina($propuesta)
                ->set('oficioArchivo', UploadedFile::fake()->create("oficio{$vez}.pdf", 200, 'application/pdf'))
                ->call('guardarOficio')
                ->assertHasNoErrors();
        }

        $this->assertSame(1, Evidencia::query()->where('tipo_lamina', Propuesta::OFICIO_SOLICITUD)->count());
        $this->assertCount(1, Storage::disk('local')->allFiles());
    }

    public function test_no_se_envia_hasta_completar_las_dos_etapas(): void
    {
        $propuesta = $this->propuestaFam();
        $this->proyectoCompleto($propuesta, 1, 'EQUIPO');

        $faltantes = RevisionPropuesta::faltantes($propuesta);
        $this->assertNotEmpty($faltantes);
        $this->assertStringContainsString('oficio de solicitud', implode(' ', $faltantes));

        $propuesta->update([
            'fam_plantel' => 'Superior de Valladolid',
            'fam_director' => 'Dirección',
            'fam_numero_oficio' => 'DG/123/2026',
            'fam_introduccion' => '<p>Introducción</p>',
            'diagnostico' => '<p>Diagnóstico</p>',
            'fam_objetivo_general' => '<p>Objetivo</p>',
            'fam_conclusion' => '<p>Conclusión</p>',
        ]);
        Evidencia::create(['propuesta_id' => $propuesta->id, 'tipo_lamina' => Propuesta::OFICIO_SOLICITUD, 'nombre' => 'Oficio']);

        $this->assertSame([], RevisionPropuesta::faltantes($propuesta->fresh()));

        $propuesta->proyectosInfraestructura()->first()->update(['objetivos_especificos' => ['Solo uno']]);
        $this->assertStringContainsString('2 o 3 objetivos', implode(' ', RevisionPropuesta::faltantes($propuesta->fresh())));
    }

    public function test_exporta_oficio_proyecto_y_excel(): void
    {
        $propuesta = $this->propuestaFam(['fam_plantel' => 'Superior de Valladolid', 'fam_numero_oficio' => 'DG/1/2026']);
        $this->proyectoCompleto($propuesta, 1);
        $this->proyectoCompleto($propuesta, 2, 'EQUIPO');

        foreach (['descargarOficioGenerado' => 'pdf', 'descargarProyectoPdf' => 'pdf', 'descargarExcel' => 'xlsx'] as $accion => $extension) {
            $this->pagina($propuesta)->call($accion)->assertFileDownloaded();
        }

        $this->get('/docente/infraestructura-propuesta?propuesta=' . $propuesta->id)
            ->assertOk()
            ->assertSee('Proyecto 1')
            ->assertSee('Etapa 2 · Integración del proyecto');

        $this->get('/docente/vista-previa-propuesta?propuesta=' . $propuesta->id)->assertOk()->assertSee('Resumen de necesidades');
        $this->get('/docente/editor-propuesta?propuesta=' . $propuesta->id)->assertOk()->assertSee('FAM (SISAD)');
    }

    public function test_no_se_edita_la_propuesta_fam_de_otra_persona(): void
    {
        $ajena = Propuesta::create([
            'user_id' => $this->usuarioConRol('DOCENTE')->id,
            'convocatoria_id' => $this->convocatoria()->id,
            'tipo' => 'INFRAESTRUCTURA',
            'titulo' => 'Ajena',
            'estado' => 'EDITANDO',
        ]);

        $this->get('/docente/infraestructura-propuesta?propuesta=' . $ajena->id)->assertNotFound();
    }
}
