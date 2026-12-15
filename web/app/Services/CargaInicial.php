<?php

namespace App\Services;

use App\Models\AjusteSistema;
use App\Models\Fuente;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;

/**
 * Carga inicial de convocatorias 2025-2026 (extractor/app/carga_inicial.py).
 *
 * Es opcional: no arranca sola. El Dashboard del administrador la ofrece
 * mientras la bandera `carga_inicial_2025_2026_completada` no esté en 1;
 * el administrador elige fuentes y la lanza, o la omite. Al terminar bien
 * (el extractor) o al omitirla (aquí), la bandera queda en 1 y la tarjeta
 * ya no vuelve a mostrarse.
 */
class CargaInicial
{
    public const CLAVE_COMPLETADA = 'carga_inicial_2025_2026_completada';

    public const CLAVE_EN_CURSO = 'carga_inicial_2025_2026_en_curso';

    public const CLAVE_OMITIDA = 'carga_inicial_2025_2026_omitida';

    /** Años que se pueden descargar (ANIOS_DISPONIBLES del extractor). */
    public const ANIOS = [2025, 2026];

    /** Igual que HORAS_EN_CURSO_MAXIMAS del extractor. */
    private const HORAS_EN_CURSO_MAXIMAS = 8;

    /** @return array{completada: bool, omitida: bool, en_curso: bool, desde: ?\Illuminate\Support\Carbon} */
    public static function estado(): array
    {
        $ajustes = AjusteSistema::query()
            ->whereIn('clave', [self::CLAVE_COMPLETADA, self::CLAVE_EN_CURSO, self::CLAVE_OMITIDA])
            ->get()
            ->keyBy('clave');

        $enCurso = $ajustes->get(self::CLAVE_EN_CURSO);
        $vigente = $enCurso && $enCurso->updated_at?->gt(now()->subHours(self::HORAS_EN_CURSO_MAXIMAS));

        return [
            'completada' => $ajustes->get(self::CLAVE_COMPLETADA)?->valor === '1',
            'omitida' => $ajustes->get(self::CLAVE_OMITIDA)?->valor === '1',
            'en_curso' => (bool) $vigente,
            'desde' => $vigente ? $enCurso->updated_at : null,
        ];
    }

    /**
     * Fuentes que la carga puede leer: las mismas que el ciclo automático
     * (ejecutar_ciclo_automatico.fuentes_pendientes): activas, sin
     * JavaScript, configuradas a mano y que no son programas anuales.
     *
     * @return Collection<int, Fuente>
     */
    public static function fuentesDisponibles(): Collection
    {
        return Fuente::query()
            ->where('activa', true)
            ->where(fn ($q) => $q->where('requiere_javascript', false)->orWhereNull('requiere_javascript'))
            ->whereRaw("COALESCE(selector_config->>'creada_automaticamente', 'false') <> 'true'")
            ->whereRaw("selector_config->>'programa_anual' IS NULL")
            ->orderBy('nombre')
            ->get(['id', 'nombre', 'url_base']);
    }

    /**
     * Pide al extractor que la lance en segundo plano.
     *
     * @param  list<int>  $fuentes
     * @param  list<int>  $anios  2025, 2026 o los dos (vacío = los dos)
     * @param  bool  $forzar  repetirla aunque ya se haya hecho
     */
    public static function iniciar(array $fuentes, bool $noticias, User $usuario, array $anios = self::ANIOS, bool $forzar = false): Response
    {
        self::autorizar($usuario);

        $validas = self::fuentesDisponibles()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $fuentes = array_values(array_intersect(array_map('intval', $fuentes), $validas));
        $anios = self::aniosValidos($anios);

        // Siempre un objeto JSON: un cuerpo vacío viajaría como [] y FastAPI lo rechaza (422).
        $respuesta = Http::acceptJson()->timeout(5)->post(
            rtrim((string) config('services.extractor.url', 'http://127.0.0.1:8001'), '/') . '/carga-inicial' . ($forzar ? '?forzar=true' : ''),
            ['fuentes' => $fuentes, 'noticias' => $noticias, 'anios' => $anios],
        );

        if ($respuesta->status() === 202) {
            RegistroActividad::registrar(
                'MOTOR',
                'Inició la carga inicial ' . self::textoAnios($anios) . ' (' . count($fuentes) . ' fuente(s)' . ($noticias ? ' y noticias' : '') . ')',
                usuarioId: $usuario->id,
            );
        }

        return $respuesta;
    }

    /**
     * @param  array<int|string>  $anios
     * @return list<int>
     */
    public static function aniosValidos(array $anios): array
    {
        $anios = array_values(array_intersect(self::ANIOS, array_map('intval', $anios)));

        return $anios ?: self::ANIOS;
    }

    /** @param  list<int>  $anios  «2025 y 2026», «2026»… */
    public static function textoAnios(array $anios): string
    {
        return implode(' y ', $anios);
    }

    /** Texto del error del motor; FastAPI manda detail como texto o, si valida el cuerpo, como lista. */
    public static function mensajeError(Response $respuesta): string
    {
        $detalle = $respuesta->json('detail');

        if (is_array($detalle)) {
            $detalle = collect($detalle)->map(fn ($e) => is_array($e) ? ($e['msg'] ?? json_encode($e)) : (string) $e)->implode(' ');
        }

        return (string) ($detalle ?: 'HTTP ' . $respuesta->status());
    }

    /** El administrador decide no hacerla: la tarjeta desaparece. */
    public static function omitir(User $usuario): void
    {
        self::autorizar($usuario);

        if (self::estado()['en_curso']) {
            return;
        }

        foreach ([self::CLAVE_COMPLETADA, self::CLAVE_OMITIDA] as $clave) {
            AjusteSistema::query()->updateOrCreate(
                ['clave' => $clave],
                ['valor' => '1', 'actualizado_por' => $usuario->id],
            );
        }

        RegistroActividad::registrar('MOTOR', 'Omitió la carga inicial 2025-2026', usuarioId: $usuario->id);
    }

    private static function autorizar(User $usuario): void
    {
        if (
            ! $usuario->estado
            || ! $usuario->tieneRol('ADMINISTRADOR')
            || ! $usuario->tienePermiso('ejecutar_scraping')
        ) {
            throw new AuthorizationException('No tienes permiso para la carga inicial.');
        }
    }
}
