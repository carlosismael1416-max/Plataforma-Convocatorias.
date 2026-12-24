<?php

namespace App\Livewire;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Barra de progreso del ciclo de extracción (el del botón «Ejecutar ciclo» y
 * el automático de cada 6 horas). Lee GET /ciclo/estado de la API del motor:
 * cada 4 s mientras corre y cada 15 s si no, para notar cuando arranca.
 * Se usa en el Dashboard del administrador y en Motor de Extracción.
 */
class ProgresoCiclo extends Component
{
    /** Fases del ciclo (extractor/app/ejecutar_ciclo_automatico.py). */
    public const FASES = [
        1 => 'Búsqueda en internet',
        2 => 'Evaluación',
        3 => 'Extracción y publicación',
        4 => 'Fuentes oficiales',
        5 => 'Seguimiento',
        6 => 'Revalidación',
    ];

    /** ¿En la consulta anterior había un ciclo corriendo? */
    public bool $estabaEnCurso = false;

    /** Resumen del ciclo que terminó mientras la página estaba abierta. */
    public ?array $terminado = null;

    public function mount(): void
    {
        $usuario = auth()->user();

        abort_unless($usuario instanceof User && $usuario->tieneRol('ADMINISTRADOR'), 403);
    }

    /** El botón «Ejecutar ciclo» avisa para mostrar la barra sin esperar. */
    #[On('ciclo-iniciado')]
    public function cicloIniciado(): void
    {
        $this->terminado = null;
    }

    public function cerrar(): void
    {
        $this->terminado = null;
    }

    /** @return array<string, mixed>|null */
    private function estado(): ?array
    {
        try {
            $respuesta = Http::acceptJson()
                ->timeout(2)
                ->get(rtrim((string) config('services.extractor.url', 'http://127.0.0.1:8001'), '/') . '/ciclo/estado');
        } catch (\Throwable) {
            return null;
        }

        return $respuesta->successful() && is_array($respuesta->json()) ? $respuesta->json() : null;
    }

    /**
     * Porcentaje aproximado: cada fase vale lo mismo y, dentro de la fase,
     * cuenta el paso en curso (fuente 2 de 6, convocatoria 3 de 10…).
     */
    public static function porcentaje(?array $avance): int
    {
        $fase = (int) ($avance['fase'] ?? 0);

        if ($fase < 1) {
            return 2;
        }

        $paso = (int) ($avance['paso'] ?? 0);
        $pasos = (int) ($avance['pasos'] ?? 0);
        $dentro = $pasos > 0 ? max(0, $paso - 0.5) / $pasos : 0.1;

        return (int) min(99, max(2, round((($fase - 1) + $dentro) / count(self::FASES) * 100)));
    }

    public function render()
    {
        $estado = $this->estado();
        $enCurso = (bool) ($estado['en_curso'] ?? false);

        // Acaba de terminar: se muestra su resumen hasta que lo cierren.
        if (! $enCurso && $this->estabaEnCurso) {
            $this->terminado = $estado['ultimo'] ?? null;
        }

        $this->estabaEnCurso = $enCurso;

        $avance = $enCurso ? ($estado['avance'] ?? null) : null;
        $inicio = isset($avance['inicio']) ? Carbon::parse($avance['inicio']) : null;

        return view('livewire.progreso-ciclo', [
            'apiDisponible' => $estado !== null,
            'enCurso' => $enCurso,
            'avance' => $avance,
            'porcentaje' => self::porcentaje($avance),
            'fases' => self::FASES,
            'transcurrido' => $inicio ? $inicio->diffForHumans(now(), ['syntax' => Carbon::DIFF_ABSOLUTE, 'locale' => 'es']) : null,
            'inicio' => $inicio?->timezone('America/Merida')->format('H:i'),
        ]);
    }
}
