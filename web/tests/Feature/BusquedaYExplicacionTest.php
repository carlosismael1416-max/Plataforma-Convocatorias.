<?php

namespace Tests\Feature;

use App\Models\Convocatoria;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BusquedaYExplicacionTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_busqueda_ignora_acentos_y_plurales(): void
    {
        $investigacion = $this->convocatoria(['titulo' => 'Fondo para proyectos de Investigación Científica 2026']);
        $beca = $this->convocatoria(['titulo' => 'Programa 2026', 'descripcion' => 'Otorga una beca de manutención a estudiantes.']);
        $otra = $this->convocatoria(['titulo' => 'Premio estatal de periodismo']);

        $ids = fn (string $texto) => Convocatoria::query()->buscarTexto($texto)->pluck('id')->sort()->values()->all();

        $this->assertSame([$investigacion->id], $ids('investigacion cientifica'));
        $this->assertSame([$beca->id], $ids('becas'));
        $this->assertSame([$beca->id], $ids('MANUTENCION'));
        $this->assertSame([$otra->id], $ids('perio'));
        $this->assertCount(3, $ids(''));
        $this->assertSame([], $ids('100%_'));
    }

    public function test_el_buscador_del_docente_usa_la_busqueda_sin_acentos(): void
    {
        $this->convocatoria(['titulo' => 'ZZ Convocatoria de Investigación', 'fecha_cierre' => today()->addDays(10)]);

        $this->actingAs($this->usuarioConRol('DOCENTE'))
            ->get('/docente/buscar-convocatorias?buscar=investigacion')
            ->assertOk();

        \Livewire\Livewire::actingAs($this->usuarioConRol('DOCENTE'));
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('docente'));

        \Livewire\Livewire::test(\App\Filament\Docente\Pages\BuscarConvocatorias::class)
            ->set('buscar', 'investigacion')
            ->assertSee('ZZ Convocatoria de Investigación');
    }

    public function test_el_administrador_ve_por_que_el_motor_la_clasifico_asi(): void
    {
        $convocatoria = $this->convocatoria(['titulo' => 'Hackathon estatal 2026', 'estado' => 'PENDIENTE_REVISION', 'origen' => 'SCRAPING']);
        $convocatoria->forceFill([
            'tipo' => 'CONCURSO',
            'clasificacion_motivo' => [
                'tipo' => 'Concurso o reto: el título o la dirección dicen «hackathon».',
                'categoria' => '«concursos, retos y hackatones»: corresponde a su tipo de convocatoria.',
            ],
        ])->save();

        $administrador = $this->usuarioConRol('ADMINISTRADOR');
        $this->seed(\Database\Seeders\PermisoSeeder::class);

        $this->actingAs($administrador)
            ->get("/admin/revisar-convocatoria/{$convocatoria->id}")
            ->assertOk()
            ->assertSee('¿Por qué el motor la clasificó así?')
            ->assertSee('el título o la dirección dicen «hackathon»', false)
            ->assertSee('corresponde a su tipo de convocatoria');
    }
}
