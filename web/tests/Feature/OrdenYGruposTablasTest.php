<?php

namespace Tests\Feature;

use App\Filament\Admin\Pages\BitacoraErrores;
use App\Filament\Admin\Pages\GestionPropuestas;
use App\Filament\Resources\Convocatorias\Pages\ListConvocatorias;
use App\Filament\Resources\Fuentes\Pages\ListFuentes;
use App\Models\BitacoraError;
use App\Models\CategoriaGasto;
use App\Models\Fuente;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class OrdenYGruposTablasTest extends TestCase
{
    use RefreshDatabase;

    private function comoAdmin(): void
    {
        $admin = $this->usuarioConRol('ADMINISTRADOR');
        $this->seed(\Database\Seeders\PermisoSeeder::class);
        $this->actingAs($admin->fresh());
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_tipo_se_ordena_por_el_texto_visible(): void
    {
        $this->comoAdmin();
        $premio = $this->convocatoria(['titulo' => 'P', 'tipo' => 'PREMIO']);
        $beca = $this->convocatoria(['titulo' => 'B', 'tipo' => 'BECA']);
        $sinTipo = $this->convocatoria(['titulo' => 'F', 'tipo' => null]); // cuenta como Financiamiento
        $evento = $this->convocatoria(['titulo' => 'E', 'tipo' => 'EVENTO']);

        // Beca < Evento < Financiamiento < Premio / reconocimiento
        Livewire::test(ListConvocatorias::class)
            ->sortTable('tipo')
            ->assertCanSeeTableRecords([$beca, $evento, $sinTipo, $premio], inOrder: true)
            ->sortTable('tipo', 'desc')
            ->assertCanSeeTableRecords([$premio, $sinTipo, $evento, $beca], inOrder: true);
    }

    public function test_estado_se_ordena_por_el_texto_visible(): void
    {
        $this->comoAdmin();
        $publicada = $this->convocatoria(['titulo' => 'Pub', 'estado' => 'PUBLICADA']);
        $cerrada = $this->convocatoria(['titulo' => 'Cer', 'estado' => 'CERRADA']);
        $noPublicada = $this->convocatoria(['titulo' => 'NoP', 'estado' => 'PENDIENTE_REVISION']);

        // Cerrada < No publicada < Publicada
        Livewire::test(ListConvocatorias::class)
            ->sortTable('estado')
            ->assertCanSeeTableRecords([$cerrada, $noPublicada, $publicada], inOrder: true);
    }

    public function test_la_tabla_se_agrupa_por_tipo_estado_categoria_y_origen(): void
    {
        $this->comoAdmin();
        $this->convocatoria(['titulo' => 'Beca uno', 'tipo' => 'BECA']);
        $this->convocatoria(['titulo' => 'Sin tipo', 'tipo' => null, 'estado' => 'CERRADA']);

        $tabla = Livewire::test(ListConvocatorias::class);

        $tabla->set('tableGrouping', 'tipo')
            ->assertSuccessful()
            ->assertSee('Financiamiento')
            ->assertSee('Beca');

        $tabla->set('tableGrouping', 'estado')->assertSuccessful()->assertSee('Cerrada');
        $tabla->set('tableGrouping', 'categoria.nombre')->assertSuccessful()->assertSee('Sin categoría');
        $tabla->set('tableGrouping', 'origen')->assertSuccessful()->assertSee('Subida a mano');
    }

    public function test_partidas_se_agrupan_por_capitulo_y_tipo_de_gasto(): void
    {
        $this->comoAdmin();
        if (! CategoriaGasto::query()->where('clave', '1000')->exists()) {
            CategoriaGasto::query()->create(['clave' => '1000', 'nombre' => 'Servicios personales', 'tipo_gasto' => 'CORRIENTE']);
            CategoriaGasto::query()->create(['clave' => '5000', 'nombre' => 'Bienes muebles, inmuebles e intangibles', 'tipo_gasto' => 'CAPITAL']);
        }

        $tabla = Livewire::test(GestionPropuestas::class);
        $tabla->set('tableGrouping', 'capitulo')->assertSuccessful()->assertSee('1000 · Servicios personales');
        $tabla->set('tableGrouping', 'tipo_gasto')->assertSuccessful()->assertSee('Gasto de capital');
        $tabla->set('tableGrouping', 'nivel')->assertSuccessful()->assertSee('Capítulo');
        $tabla->set('tableGrouping', null)->sortTable('tipo_gasto')->assertSuccessful()
            ->sortTable('nivel')->assertSuccessful()
            ->sortTable('usos_count')->assertSuccessful();
    }

    public function test_fuentes_se_ordenan_y_agrupan_por_estado(): void
    {
        $this->comoAdmin();
        $activa = Fuente::query()->create(['nombre' => 'A', 'url_base' => 'https://a.gob.mx', 'tipo_fuente' => 'WEB', 'activa' => true]);
        $inactiva = Fuente::query()->create(['nombre' => 'B', 'url_base' => 'https://b.gob.mx', 'tipo_fuente' => 'WEB', 'activa' => false]);
        $omitida = Fuente::query()->create(['nombre' => 'C', 'url_base' => 'https://c.gob.mx', 'tipo_fuente' => 'WEB', 'activa' => true, 'requiere_javascript' => true]);

        Livewire::test(ListFuentes::class)
            ->sortTable('activa')
            ->assertCanSeeTableRecords([$activa, $inactiva, $omitida], inOrder: true)
            ->set('tableGrouping', 'activa')
            ->assertSuccessful()
            ->assertSee('Omitida');
    }

    public function test_bitacora_se_agrupa_por_origen_y_estado(): void
    {
        $this->comoAdmin();
        BitacoraError::query()->create(['tipo_error' => 'WEB', 'mensaje' => 'Fallo de la página']);
        BitacoraError::query()->create(['tipo_error' => 'FUENTE', 'mensaje' => 'Fallo de una fuente']);
        BitacoraError::query()->create(['tipo_error' => 'FUENTE', 'mensaje' => 'Otro fallo de fuente', 'resuelto' => true]);

        Livewire::test(BitacoraErrores::class)
            ->set('agrupar', 'origen')
            ->assertSuccessful()
            ->assertSeeInOrder(['Motor', '2 incidencias', 'Web', '1 incidencia'])
            ->set('agrupar', 'estado')
            ->assertSeeInOrder(['Pendientes', '2 incidencias', 'Resueltas', '1 incidencia'])
            ->set('agrupar', 'cualquier cosa')
            ->assertSet('agrupar', '');
    }
}
