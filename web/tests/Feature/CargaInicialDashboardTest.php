<?php

namespace Tests\Feature;

use App\Filament\Admin\Dashboard;
use App\Models\AjusteSistema;
use App\Models\Fuente;
use App\Services\CargaInicial;
use Database\Seeders\PermisoSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/** Tarjeta opcional «Descarga inicial 2025-2026» del Dashboard del administrador. */
class CargaInicialDashboardTest extends TestCase
{
    use RefreshDatabase;

    private Fuente $secihti;

    private Fuente $comexus;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs($this->usuarioConRol('ADMINISTRADOR'));
        $this->seed(PermisoSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        AjusteSistema::query()->updateOrCreate(['clave' => 'motor_activo'], ['valor' => '1']);
        Http::fake([
            '*/health' => Http::response(['status' => 'ok']),
            '*/carga-inicial*' => Http::response(['status' => 'accepted'], 202),
        ]);

        $this->secihti = Fuente::query()->create(['nombre' => 'SECIHTI', 'url_base' => 'https://secihti.mx/convocatorias/', 'tipo_fuente' => 'WEB', 'activa' => true]);
        $this->comexus = Fuente::query()->create(['nombre' => 'COMEXUS', 'url_base' => 'https://comexus.org.mx/', 'tipo_fuente' => 'WEB', 'activa' => true]);
        // No se ofrecen: inactiva, con JavaScript, creada por el motor, programa anual.
        Fuente::query()->create(['nombre' => 'Inactiva', 'url_base' => 'https://a.mx/', 'tipo_fuente' => 'WEB', 'activa' => false]);
        Fuente::query()->create(['nombre' => 'Con JS', 'url_base' => 'https://b.mx/', 'tipo_fuente' => 'WEB', 'activa' => true, 'requiere_javascript' => true]);
        Fuente::query()->create(['nombre' => 'Automática', 'url_base' => 'https://c.mx/', 'tipo_fuente' => 'WEB', 'activa' => true, 'selector_config' => ['creada_automaticamente' => true]]);
        Fuente::query()->create(['nombre' => 'FAM', 'url_base' => 'https://d.mx/', 'tipo_fuente' => 'WEB', 'activa' => true, 'selector_config' => ['programa_anual' => 'FAM']]);
    }

    public function test_muestra_la_tarjeta_con_las_fuentes_que_se_pueden_leer(): void
    {
        $this->get('/admin')
            ->assertOk()
            ->assertSee('Descarga inicial de convocatorias 2025 – 2026')
            ->assertSee('SECIHTI')
            ->assertSee('COMEXUS')
            ->assertDontSee('Con JS')
            ->assertDontSee('Automática')
            ->assertSee('Omitir');
    }

    public function test_el_panel_lleva_la_marca_radarpro_y_los_logos_institucionales(): void
    {
        AjusteSistema::query()->create(['clave' => CargaInicial::CLAVE_COMPLETADA, 'valor' => '1']);

        $this->get('/admin')
            ->assertOk()
            ->assertSee('RadarPro')
            ->assertSee('images/radarpro-icono.png')
            ->assertSee('images/radarpro-nombre.png')
            ->assertSee('images/itsva-escudo.png')
            ->assertSee('images/tecnm-logo.png')
            ->assertSee('class="itsva-pie"', false);
    }

    public function test_lanza_solo_las_fuentes_marcadas(): void
    {
        Livewire::test(Dashboard::class)
            ->assertSet('cargaFuentes', [$this->comexus->id, $this->secihti->id]) // por nombre
            ->set('cargaFuentes', [(string) $this->comexus->id, '999999'])
            ->set('cargaNoticias', false)
            ->call('iniciarCargaSeleccionada');

        // La fuente inventada (999999) no se manda.
        Http::assertSent(fn ($peticion) => str_ends_with($peticion->url(), '/carga-inicial')
            && $peticion['fuentes'] === [$this->comexus->id]
            && $peticion['noticias'] === false);
    }

    public function test_puede_elegir_solo_un_anio(): void
    {
        Livewire::test(Dashboard::class)
            ->assertSet('cargaAnios', [2025, 2026])
            ->set('cargaAnios', ['2025'])
            ->call('iniciarCargaSeleccionada');

        Http::assertSent(fn ($peticion) => str_ends_with($peticion->url(), '/carga-inicial')
            && $peticion['anios'] === [2025]);
    }

    public function test_sin_anios_no_llama_al_extractor(): void
    {
        Livewire::test(Dashboard::class)
            ->set('cargaAnios', [])
            ->call('iniciarCargaSeleccionada')
            ->assertNotified('Elige al menos un año');

        Http::assertNotSent(fn ($peticion) => str_contains($peticion->url(), '/carga-inicial'));
    }

    public function test_sin_nada_marcado_no_llama_al_extractor(): void
    {
        Livewire::test(Dashboard::class)
            ->set('cargaFuentes', [])
            ->set('cargaNoticias', false)
            ->call('iniciarCargaSeleccionada');

        Http::assertNotSent(fn ($peticion) => str_contains($peticion->url(), '/carga-inicial'));
    }

    public function test_omitirla_la_oculta_para_siempre(): void
    {
        Livewire::test(Dashboard::class)->call('omitirCargaInicial');

        $this->assertSame(['completada' => true, 'omitida' => true], array_intersect_key(CargaInicial::estado(), ['completada' => 1, 'omitida' => 1]));
        $this->get('/admin')->assertOk()->assertDontSee('Descarga inicial de convocatorias 2025 – 2026');
        Http::assertNotSent(fn ($peticion) => str_contains($peticion->url(), '/carga-inicial'));
    }

    public function test_completada_no_se_muestra(): void
    {
        AjusteSistema::query()->create(['clave' => CargaInicial::CLAVE_COMPLETADA, 'valor' => '1']);

        $this->get('/admin')->assertOk()->assertDontSee('Descarga inicial de convocatorias 2025 – 2026');
    }

    public function test_una_repeticion_en_curso_se_ve_en_el_dashboard_y_al_terminar_se_quita(): void
    {
        AjusteSistema::query()->create(['clave' => CargaInicial::CLAVE_COMPLETADA, 'valor' => '1']);
        $enCurso = AjusteSistema::query()->create(['clave' => CargaInicial::CLAVE_EN_CURSO, 'valor' => now()->toIso8601String()]);

        $this->get('/admin')->assertOk()->assertSee('Descarga inicial de convocatorias 2025 – 2026')->assertSee('En curso desde');

        $enCurso->delete(); // el extractor borra la clave al terminar

        $this->get('/admin')->assertOk()->assertDontSee('Descarga inicial de convocatorias 2025 – 2026');
    }

    public function test_en_curso_muestra_el_avance_sin_formulario(): void
    {
        AjusteSistema::query()->create(['clave' => CargaInicial::CLAVE_EN_CURSO, 'valor' => now()->toIso8601String()]);

        $this->get('/admin')->assertOk()->assertSee('En curso desde')->assertDontSee('Iniciar descarga');
    }

    public function test_un_docente_no_puede_omitirla(): void
    {
        $this->actingAs($this->usuarioConRol('DOCENTE'));

        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        CargaInicial::omitir(auth()->user());
    }
}
