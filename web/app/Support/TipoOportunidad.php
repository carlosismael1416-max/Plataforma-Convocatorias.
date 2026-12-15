<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Etiqueta «qué es» de un enlace que aún no es convocatoria (Descubrimiento).
 *
 * Solo para mostrar: el tipo que se guarda lo decide el extractor
 * (extractor/app/tipo_convocatoria.py y app/es_oportunidad.py). Estas reglas
 * son las mismas, resumidas, aplicadas al título y a la dirección.
 */
class TipoOportunidad
{
    /** Orden = prioridad, igual que en el extractor. */
    private const PATRONES = [
        'BECA' => '/\bbecas?\b|\bbecari[oa]s?\b|\bmanutencion\b|\bscholarships?\b|\bfellowships?\b/',
        'CONCURSO' => '/\bconcursos?\b|\btorneos?\b|\bolimpiadas?\b|\bhackath?on|\bhackaton|\b(data|idea)th?on|\bretos?\b|\bdesafios?\b|\bchallenge\b|\bcertamen\b|\bcompetencia\b/',
        'PREMIO' => '/\bpremios?\b|\breconocimientos?\b|\bdistincion\b|\bpresea\b|\bawards?\b/',
        'EVENTO' => '/\bcongresos?\b|\bferias?\b|\bforos?\b|\bsimposios?\b|\bseminarios?\b|\bencuentros?\b|\bjornadas?\b|\bexpociencias?\b|\bcoloquios?\b/',
        'FORMACION' => '/\bcursos?\b|\btalleres?\b|\bdiplomados?\b|\bverano de la\b|\bestancias?\b|\bescuela de verano\b|\bcapacitacion\b/',
        'PROGRAMA' => '/\bprogramas?\b|\bmovilidad\b|\bintercambio\b/',
        'FINANCIAMIENTO' => '/\bconvoca|\bfondos?\b|\bfinanciamiento\b|\bapoyos?\b|\bestimulos?\b|\bsubsidios?\b|\bgrants?\b|\bcapitulos?\b|\bmodalidad(es)?\b|\bproyectos? de (investigacion|innovacion|desarrollo)\b/',
    ];

    private const NO_ES_PROGRAMA = '/\bproyectos?\b|\bfondos?\b|\bfinanciamiento\b|\bestimulos?\b|\bsubsidios?\b/';

    private const SECCIONES = '/^(inicio|home|portada|blogs?|prensa|sala de prensa|agenda|album(es)? de fotos|fotos|galerias?|videos?|multimedia|noticias|comunicados?|boletin(es)?|avisos?|aviso de privacidad|contacto|directorio|organigrama|transparencia|acerca de|quienes somos|documentos|publicaciones|informes?|mapa del? sitio|preguntas frecuentes|enlaces|redes sociales|acciones y programas|programas|tramites|servicios|eventos|actividades|convocatorias)$|^(sitio|pagina|portal|micrositio)( web)? (oficial )?(de|del)\b/';

    /**
     * Clave de Convocatoria::TIPOS, 'NO_APLICA' si es una sección del sitio,
     * o null si el título no da pistas.
     */
    public static function adivinar(?string $titulo, ?string $url = null): ?string
    {
        $tituloN = self::normalizar($titulo);
        $ruta = self::normalizar(str_replace(['/', '-', '_', '.'], ' ', rawurldecode((string) parse_url((string) $url, PHP_URL_PATH))));

        if ($tituloN !== '' && preg_match(self::SECCIONES, trim($tituloN, " .:-|\"'"))) {
            return 'NO_APLICA';
        }

        $texto = trim("{$tituloN} {$ruta}");

        foreach (self::PATRONES as $tipo => $patron) {
            if (! preg_match($patron, $texto)) {
                continue;
            }

            if ($tipo === 'PROGRAMA' && preg_match(self::NO_ES_PROGRAMA, $texto)) {
                continue;
            }

            return $tipo;
        }

        return null;
    }

    private static function normalizar(?string $valor): string
    {
        return preg_replace('/\s+/', ' ', Str::lower(Str::ascii((string) $valor))) ?? '';
    }
}
