<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\DescubrimientoWeb;
use App\Models\Organismo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LimpiezaYFormulariosTest extends TestCase
{
    use RefreshDatabase;

    private function comoAdmin(): void
    {
        $admin = $this->usuarioConRol('ADMINISTRADOR');
        $this->seed(\Database\Seeders\PermisoSeeder::class);
        $this->actingAs($admin->fresh());
    }

    private function descubrimiento(array $datos): DescubrimientoWeb
    {
        $url = 'https://ejemplo.mx/'.uniqid();

        return DescubrimientoWeb::query()->forceCreate($datos + [
            'titulo' => 'Nota',
            'url_original' => $url,
            'url_normalizada' => $url,
            'url_hash' => hash('sha256', $url),
            'descubierto_en' => now()->subDays(2),
        ]);
    }

    public function test_formularios_de_organismo_y_categoria(): void
    {
        $this->comoAdmin();
        $organismo = Organismo::query()->create(['nombre' => 'COMEXUS', 'tipo_organismo' => 'INTERNACIONAL', 'sitio_web' => 'https://www.comexus.org.mx']);
        $categoria = Categoria::query()->create(['nombre' => 'becas y apoyos personales']);

        $this->get("/admin/organismos/{$organismo->id}/edit")
            ->assertOk()
            ->assertSee('Datos del organismo')
            ->assertSee('Convocatorias registradas');

        $this->get("/admin/categorias/{$categoria->id}/edit")
            ->assertOk()
            ->assertSee('Datos de la categoría')
            ->assertSee('Convocatorias en esta categoría');
    }

    public function test_fecha_de_borrado_solo_para_descartados_o_con_cero(): void
    {
        $descartado = $this->descubrimiento(['estado' => 'DESCARTADO']);
        $cero = $this->descubrimiento(['estado' => 'REVISION', 'evaluacion_score' => 0]);
        $bueno = $this->descubrimiento(['estado' => 'REVISION', 'evaluacion_score' => 85]);
        $enProceso = $this->descubrimiento(['estado' => 'EN_PROCESO', 'evaluacion_score' => 0]);

        $this->assertTrue($descartado->fechaBorrado()->isSameDay(now()->addDays(DescubrimientoWeb::DIAS_BORRADO - 2)));
        $this->assertNotNull($cero->fechaBorrado());
        $this->assertNull($bueno->fechaBorrado());
        $this->assertNull($enProceso->fechaBorrado());
    }

    public function test_el_detalle_explica_que_se_borrara(): void
    {
        $this->comoAdmin();
        $d = $this->descubrimiento(['estado' => 'DESCARTADO', 'error_ultimo' => 'Se revisó la página y no contiene una convocatoria para registrar.']);

        $this->get("/admin/descubrimiento-webs/{$d->id}")
            ->assertOk()
            ->assertSee('Descartado')
            ->assertSee('Se borrará solo el', false);
    }
}
