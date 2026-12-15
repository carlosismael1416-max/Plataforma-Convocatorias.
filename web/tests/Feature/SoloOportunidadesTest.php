<?php

namespace Tests\Feature;

use App\Filament\Resources\Convocatorias\Pages\ListConvocatorias;
use App\Support\TipoOportunidad;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SoloOportunidadesTest extends TestCase
{
    use RefreshDatabase;

    private function comoAdmin(): void
    {
        $admin = $this->usuarioConRol('ADMINISTRADOR');
        $this->seed(\Database\Seeders\PermisoSeeder::class);
        $this->actingAs($admin->fresh());
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_la_lista_del_admin_oculta_lo_que_no_aplica(): void
    {
        $this->comoAdmin();
        $beca = $this->convocatoria(['titulo' => 'Becas de posgrado', 'tipo' => 'BECA', 'estado' => 'PENDIENTE_REVISION']);
        $blog = $this->convocatoria(['titulo' => 'Blog', 'tipo' => 'NO_APLICA', 'estado' => 'PENDIENTE_REVISION']);

        Livewire::test(ListConvocatorias::class)
            ->assertCanSeeTableRecords([$beca])
            ->assertCanNotSeeTableRecords([$blog])
            ->filterTable('tipo', 'NO_APLICA')
            ->assertCanSeeTableRecords([$blog])
            ->assertCanNotSeeTableRecords([$beca]);
    }

    public function test_etiqueta_de_descubrimiento(): void
    {
        $this->assertSame('NO_APLICA', TipoOportunidad::adivinar('Álbum de fotos', 'https://www.gob.mx/amexcid/archivo/galerias'));
        $this->assertSame('NO_APLICA', TipoOportunidad::adivinar('Sitio de Agencia Mexicana de Cooperación Internacional para el Desarrollo'));
        $this->assertSame('BECA', TipoOportunidad::adivinar('Programa de Becas Elisa Acuña'));
        $this->assertSame('PROGRAMA', TipoOportunidad::adivinar('Programa Delfín de movilidad'));
        $this->assertSame('CONCURSO', TipoOportunidad::adivinar('Hackatón estatal de innovación'));
        $this->assertSame('EVENTO', TipoOportunidad::adivinar('Congreso internacional de ingeniería'));
        $this->assertSame('FINANCIAMIENTO', TipoOportunidad::adivinar('Convocatoria de proyectos 2026'));
        $this->assertNull(TipoOportunidad::adivinar('Nota del día'));
    }
}
