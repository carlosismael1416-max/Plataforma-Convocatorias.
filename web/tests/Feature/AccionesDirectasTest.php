<?php

namespace Tests\Feature;

use App\Filament\Resources\Convocatorias\Pages\ViewConvocatoria;
use App\Filament\Resources\Convocatorias\RelationManagers\ArchivosRelationManager;
use App\Filament\Resources\DescubrimientoWebs\Pages\ListDescubrimientoWebs;
use App\Filament\Resources\Fuentes\Pages\ListFuentes;
use App\Models\ConvocatoriaArchivo;
use App\Models\DescubrimientoWeb;
use App\Models\Fuente;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** Botones que abren el documento o la página en un clic, en vez de URLs en texto. */
class AccionesDirectasTest extends TestCase
{
    use RefreshDatabase;

    private function comoAdmin(): void
    {
        $admin = $this->usuarioConRol('ADMINISTRADOR');
        $this->seed(\Database\Seeders\PermisoSeeder::class);
        $this->actingAs($admin->fresh());
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function archivo(array $datos): ConvocatoriaArchivo
    {
        $archivo = new ConvocatoriaArchivo;
        $archivo->forceFill($datos + ['nombre' => 'Bases', 'tipo_archivo' => 'PDF', 'mime_type' => 'application/pdf'])->save();

        return $archivo;
    }

    public function test_el_documento_externo_abre_la_pagina_oficial_y_el_local_la_ruta_protegida(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('convocatorias/1/bases.pdf', '%PDF-1.4 prueba');
        $convocatoria = $this->convocatoria();

        $externo = $this->archivo(['convocatoria_id' => $convocatoria->id, 'url_archivo' => 'https://www.yucatan.gob.mx/docs/bases.pdf']);
        $local = $this->archivo(['convocatoria_id' => $convocatoria->id, 'nombre' => 'Cartel', 'tipo_archivo' => 'IMAGEN', 'mime_type' => 'image/png', 'ruta_archivo' => 'convocatorias/1/bases.pdf', 'url_archivo' => 'http://viejo/ruta']);

        $this->assertSame('https://www.yucatan.gob.mx/docs/bases.pdf', $externo->enlace());
        $this->assertSame(route('convocatorias.archivo', $local), $local->enlace());
        $this->assertSame(['PDF', 'Abrir PDF', 'yucatan.gob.mx'], [$externo->tipoTexto(), $externo->textoBoton(), $externo->sitio()]);
        $this->assertSame(['Imagen', 'Ver imagen'], [$local->tipoTexto(), $local->textoBoton()]);

        $this->comoAdmin();

        Livewire::test(ArchivosRelationManager::class, ['ownerRecord' => $convocatoria, 'pageClass' => ViewConvocatoria::class])
            ->assertSuccessful()
            ->assertTableActionHasUrl('abrir', 'https://www.yucatan.gob.mx/docs/bases.pdf', record: $externo)
            ->assertTableActionHasUrl('abrir', route('convocatorias.archivo', $local), record: $local)
            ->assertDontSee('application/pdf')
            ->assertSee('Abrir PDF')
            ->assertSee('yucatan.gob.mx');

        // La ruta protegida entrega el archivo para verlo en el navegador.
        $this->get(route('convocatorias.archivo', $local))
            ->assertOk()
            ->assertHeader('Content-Disposition');
    }

    public function test_la_ruta_del_archivo_pide_sesion(): void
    {
        $archivo = $this->archivo(['convocatoria_id' => $this->convocatoria()->id, 'ruta_archivo' => 'convocatorias/x.pdf']);

        $this->get(route('convocatorias.archivo', $archivo))->assertRedirect();
    }

    public function test_fuentes_y_descubrimientos_tienen_boton_para_abrir_la_pagina(): void
    {
        $this->comoAdmin();
        $fuente = Fuente::query()->create(['nombre' => 'SECIHTI', 'url_base' => 'https://secihti.mx', 'tipo_fuente' => 'WEB', 'activa' => true]);

        Livewire::test(ListFuentes::class)
            ->assertTableActionHasUrl('visitar', 'https://secihti.mx', record: $fuente);

        $descubrimiento = DescubrimientoWeb::query()->forceCreate([
            'titulo' => 'Convocatoria de prueba',
            'url_original' => 'https://secihti.mx/convocatorias/prueba',
            'url_normalizada' => 'https://secihti.mx/convocatorias/prueba',
            'url_hash' => hash('sha256', 'https://secihti.mx/convocatorias/prueba'),
            'estado' => 'NUEVO',
        ]);

        Livewire::test(ListDescubrimientoWebs::class)
            ->assertTableActionHasUrl('abrir_enlace', 'https://secihti.mx/convocatorias/prueba', record: $descubrimiento);
    }
}
