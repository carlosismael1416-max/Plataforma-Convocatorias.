<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Sección de concursos y retos para estudiantes del tablero docente. */
class ConcursosEstudiantesTest extends TestCase
{
    use RefreshDatabase;

    public function test_el_tablero_muestra_concursos_y_oculta_lo_que_no_aplica(): void
    {
        $this->convocatoria(['titulo' => 'ZZ Hackatón estatal de innovación', 'tipo' => 'CONCURSO', 'dirigido_a' => ['ESTUDIANTES'], 'fecha_cierre' => today()->addDays(10)]);
        $this->convocatoria(['titulo' => 'ZZ Resultados del concurso anterior', 'tipo' => 'NO_APLICA', 'fecha_cierre' => today()->addDays(10)]);

        $this->actingAs($this->usuarioConRol('DOCENTE'))
            ->get('/docente')
            ->assertOk()
            ->assertSee('Concursos y retos para estudiantes')
            ->assertSee('ZZ Hackatón estatal de innovación')
            ->assertDontSee('ZZ Resultados del concurso anterior');
    }

    public function test_el_buscador_toma_el_tipo_de_la_url(): void
    {
        $this->convocatoria(['titulo' => 'ZZ Reto de robótica', 'tipo' => 'CONCURSO', 'fecha_cierre' => today()->addDays(10)]);
        $this->convocatoria(['titulo' => 'ZZ Fondo de investigación', 'tipo' => 'FINANCIAMIENTO', 'fecha_cierre' => today()->addDays(10)]);

        $this->actingAs($this->usuarioConRol('DOCENTE'))
            ->get('/docente/buscar-convocatorias?tipo=CONCURSO')
            ->assertOk()
            ->assertSee('ZZ Reto de robótica')
            ->assertDontSee('ZZ Fondo de investigación');
    }
}
