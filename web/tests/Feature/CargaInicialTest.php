<?php

namespace Tests\Feature;

use App\Filament\Admin\Pages\MotorExtraccion;
use App\Models\AjusteSistema;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/** Carga inicial 2025-2026 desde el panel del motor. */
class CargaInicialTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs($this->usuarioConRol('ADMINISTRADOR'));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        AjusteSistema::query()->updateOrCreate(['clave' => 'motor_activo'], ['valor' => '1']);
        Http::fake(['*/health' => Http::response(['status' => 'ok']), '*/carga-inicial*' => Http::response(['status' => 'accepted'], 202)]);
    }

    public function test_muestra_el_estado_y_lanza_la_carga(): void
    {
        $this->get('/admin/motor-extraccion')->assertOk()->assertSee('Carga inicial de convocatorias 2025-2026')->assertSee('Iniciar carga inicial');

        Livewire::test(MotorExtraccion::class)->call('iniciarCargaInicial');

        Http::assertSent(fn ($peticion) => str_ends_with($peticion->url(), '/carga-inicial') && $peticion->method() === 'POST');
    }

    public function test_cuando_ya_se_hizo_ofrece_repetirla(): void
    {
        AjusteSistema::query()->create(['clave' => 'carga_inicial_2025_2026_completada', 'valor' => '1']);

        $this->get('/admin/motor-extraccion')->assertOk()->assertSee('Ya se hizo')->assertSee('Repetir carga');

        Livewire::test(MotorExtraccion::class)->call('iniciarCargaInicial', true);

        Http::assertSent(fn ($peticion) => str_contains($peticion->url(), '/carga-inicial?forzar=true'));
    }
}
