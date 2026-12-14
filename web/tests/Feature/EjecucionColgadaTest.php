<?php

namespace Tests\Feature;

use App\Filament\Admin\Pages\MotorExtraccion;
use App\Models\AjusteSistema;
use App\Models\EjecucionScraping;
use App\Models\Fuente;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Una ejecución que quedó en EJECUTANDO porque se apagó WSL o el equipo
 * no debe bloquear para siempre el botón «Ejecutar ciclo».
 */
class EjecucionColgadaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs($this->usuarioConRol('ADMINISTRADOR'));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        AjusteSistema::query()->updateOrCreate(['clave' => 'motor_activo'], ['valor' => '1']);
        Fuente::query()->firstOrCreate(['url_base' => 'https://ejemplo.gob.mx/convocatorias'], [
            'nombre' => 'Fuente de prueba', 'activa' => true, 'requiere_javascript' => false,
        ]);
        Http::fake(['*/health' => Http::response(['status' => 'ok']), '*/scraping/ejecutar' => Http::response(['status' => 'accepted'], 202)]);
    }

    private function ejecucion(int $minutosAtras): EjecucionScraping
    {
        return EjecucionScraping::query()->create([
            'estado' => 'EJECUTANDO',
            'fecha_inicio' => now()->subMinutes($minutosAtras),
            'total_fuentes' => 1,
        ]);
    }

    public function test_una_ejecucion_colgada_no_bloquea_el_ciclo(): void
    {
        $this->ejecucion(60 * 24 * 30);

        Livewire::test(MotorExtraccion::class)->call('ejecutarCiclo');

        Http::assertSent(fn ($peticion) => str_ends_with($peticion->url(), '/scraping/ejecutar'));
    }

    public function test_una_ejecucion_reciente_si_bloquea(): void
    {
        $this->ejecucion(5);

        Livewire::test(MotorExtraccion::class)->call('ejecutarCiclo');

        Http::assertNotSent(fn ($peticion) => str_ends_with($peticion->url(), '/scraping/ejecutar'));
    }
}
