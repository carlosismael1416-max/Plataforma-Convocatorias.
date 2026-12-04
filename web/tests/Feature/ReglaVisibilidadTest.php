<?php

namespace Tests\Feature;

use App\Models\Convocatoria;
use App\Models\Notificacion;
use App\Models\UsuarioConvocatoria;
use App\Services\Avisos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

/**
 * La regla de qué convocatorias se ven está en un solo lugar por lenguaje:
 * App\Models\Convocatoria (visibles, historial, publicadas) y
 * extractor/app/reglas_visibilidad.py. Esta prueba ejecuta las dos sobre
 * las mismas convocatorias y exige que coincidan.
 */
class ReglaVisibilidadTest extends TestCase
{
    use RefreshDatabase;

    private const ESTADOS = ['PUBLICADA', 'ACTIVA', 'CERRADA', 'PENDIENTE_REVISION', 'DESCARTADA'];

    private const TIPOS = [null, 'FINANCIAMIENTO', 'CONCURSO', 'NO_APLICA'];

    private const CIERRES = [null, -5, 0, 5];

    private function todasLasCombinaciones(): void
    {
        foreach (self::ESTADOS as $estado) {
            foreach (self::TIPOS as $tipo) {
                foreach (self::CIERRES as $dias) {
                    $this->convocatoria()->forceFill([
                        'estado' => $estado,
                        'tipo' => $tipo,
                        'fecha_cierre' => $dias === null ? null : today()->addDays($dias),
                    ])->save();
                }
            }
        }
    }

    private function ids($consulta): array
    {
        return collect($consulta->pluck('id'))->map(fn ($id) => (int) $id)->sort()->values()->all();
    }

    public function test_laravel_y_el_extractor_usan_la_misma_regla(): void
    {
        $python = base_path('../extractor/.venv/bin/python');

        if (! is_executable($python)) {
            $this->markTestSkipped('No está el entorno de Python del extractor.');
        }

        $resultado = Process::path(base_path('../extractor'))->run([
            $python, '-c',
            'import json; from app import reglas_visibilidad as r; '
            . 'print(json.dumps({"visibles": r.visible(), "historial": r.en_historial(), "publicadas": r.publicada()}))',
        ]);

        $this->assertTrue($resultado->successful(), $resultado->errorOutput());
        $sqlPython = json_decode($resultado->output(), true);

        $this->todasLasCombinaciones();

        $laravel = [
            'visibles' => Convocatoria::query()->visibles(),
            'historial' => Convocatoria::query()->historial(),
            'publicadas' => Convocatoria::query()->publicadas(),
        ];

        foreach ($laravel as $regla => $consulta) {
            $this->assertSame(
                $this->ids($consulta),
                $this->ids(DB::table('convocatorias')->whereRaw($sqlPython[$regla])),
                "La regla «{$regla}» no coincide entre Laravel y el extractor."
            );
        }

        // Publicadas = vigentes + historial, sin repetir.
        $this->assertSame(
            $this->ids(Convocatoria::query()->publicadas()),
            collect($this->ids($laravel['visibles']))->merge($this->ids($laravel['historial']))->sort()->values()->all()
        );

        // Ninguna oculta (NO_APLICA) se cuela en ninguna regla.
        foreach ($laravel as $consulta) {
            $this->assertSame(0, (clone $consulta)->where('tipo', 'NO_APLICA')->count());
        }
    }

    public function test_el_detalle_no_abre_una_convocatoria_que_no_aplica(): void
    {
        $oculta = $this->convocatoria(['titulo' => 'Resultados de la convocatoria 2026']);
        $oculta->forceFill(['tipo' => 'NO_APLICA'])->save();
        $vigente = $this->convocatoria(['fecha_cierre' => today()->addDays(5)]);

        $docente = $this->usuarioConRol('DOCENTE');

        $this->actingAs($docente)->get("/docente/detalle-convocatoria/{$vigente->id}")->assertOk();
        $this->actingAs($docente)->get("/docente/detalle-convocatoria/{$oculta->id}")->assertNotFound();
    }

    public function test_no_avisa_del_cierre_de_una_convocatoria_que_no_aplica(): void
    {
        $docente = $this->usuarioConRol('DOCENTE');

        $oculta = $this->convocatoria(['titulo' => 'ZZ oculta', 'fecha_cierre' => today()->addDays(2)]);
        $oculta->forceFill(['tipo' => 'NO_APLICA'])->save();
        $vigente = $this->convocatoria(['titulo' => 'ZZ vigente', 'fecha_cierre' => today()->addDays(2)]);

        foreach ([$oculta, $vigente] as $convocatoria) {
            UsuarioConvocatoria::query()->create(['user_id' => $docente->id, 'convocatoria_id' => $convocatoria->id]);
        }

        Avisos::generarAvisosDeCierre($docente);

        $avisos = Notificacion::query()->where('user_id', $docente->id)->pluck('mensaje')->implode(' ');

        $this->assertStringContainsString('ZZ vigente', $avisos);
        $this->assertStringNotContainsString('ZZ oculta', $avisos);
    }
}
