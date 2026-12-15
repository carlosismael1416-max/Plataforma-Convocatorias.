<?php

namespace Tests\Feature;

use App\Filament\Admin\Pages\MotorExtraccion;
use App\Models\AjusteSistema;
use Database\Seeders\PermisoSeeder;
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
        $this->seed(PermisoSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        AjusteSistema::query()->updateOrCreate(['clave' => 'motor_activo'], ['valor' => '1']);
        Http::fake(['*/health' => Http::response(['status' => 'ok']), '*/carga-inicial*' => Http::response(['status' => 'accepted'], 202)]);
    }

    public function test_muestra_el_estado_y_la_ventana_lanza_los_dos_anios_por_omision(): void
    {
        $this->get('/admin/motor-extraccion')->assertOk()->assertSee('Carga inicial de convocatorias 2025 – 2026')->assertSee('Iniciar carga inicial');

        Livewire::test(MotorExtraccion::class)
            ->callAction('cargaInicial')
            ->assertHasNoActionErrors()
            ->assertNotified('Carga inicial en marcha');

        Http::assertSent(fn ($peticion) => str_contains($peticion->url(), '/carga-inicial')
            && $peticion->method() === 'POST'
            && str_starts_with($peticion->body(), '{')
            && $peticion['anios'] === [2025, 2026]
            && $peticion['noticias'] === true);
    }

    public function test_la_ventana_permite_elegir_solo_un_anio(): void
    {
        Livewire::test(MotorExtraccion::class)
            ->callAction('cargaInicial', data: ['anios' => [2026], 'fuentes' => [], 'noticias' => true])
            ->assertHasNoActionErrors();

        Http::assertSent(fn ($peticion) => str_contains($peticion->url(), '/carga-inicial?forzar=true')
            && $peticion['anios'] === [2026]
            && $peticion['fuentes'] === []);
    }

    public function test_exige_al_menos_un_anio(): void
    {
        Livewire::test(MotorExtraccion::class)
            ->callAction('cargaInicial', data: ['anios' => []])
            ->assertHasActionErrors(['anios' => 'required']);

        Http::assertNotSent(fn ($peticion) => str_contains($peticion->url(), '/carga-inicial'));
    }

    public function test_cuando_ya_se_hizo_ofrece_repetirla(): void
    {
        AjusteSistema::query()->create(['clave' => 'carga_inicial_2025_2026_completada', 'valor' => '1']);

        $this->get('/admin/motor-extraccion')->assertOk()->assertSee('Ya se hizo')->assertSee('Repetir carga');
    }

    public function test_un_error_de_validacion_del_motor_no_rompe_la_pagina(): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['*/carga-inicial*' => Http::response(['detail' => [['type' => 'model_attributes_type', 'msg' => 'Input should be a valid dictionary']]], 422)]);

        Livewire::test(MotorExtraccion::class)
            ->callAction('cargaInicial')
            ->assertNotified('No se pudo iniciar la carga');
    }
}
