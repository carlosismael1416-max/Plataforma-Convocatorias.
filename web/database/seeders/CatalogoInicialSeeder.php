<?php

namespace Database\Seeders;

use Illuminate\Support\Facades\DB;
use Illuminate\Database\Seeder;

/**
 * Catálogo inicial para que el motor funcione en una instalación nueva:
 *
 *  - Categorías (áreas temáticas). El extractor asigna la categoría por la
 *    raíz del nombre (investig, infraestruct, beca, concurso, premio,
 *    evento, formacion): no cambies esas palabras sin cambiar
 *    extractor/app/enriquecer_convocatoria.py (RAIZ_CATEGORIA_POR_TIPO).
 *  - Organismos. El enriquecimiento los asocia por el dominio de sitio_web.
 *  - Fuentes oficiales, verificadas el 4-dic-2026 con la vista previa del
 *    motor. Se descartaron por no servir: anuies.mx/convocatorias (404),
 *    AMC (lo más reciente es de 2024), gob.mx/sep e IMJUVE (portales de
 *    gob.mx que no se pueden leer), InnovaTecNM, Bécalos y Space Apps (no
 *    responden), Talent Land y Santander X (sin listado de convocatorias) y
 *    las vistas Becas y Convocatorias_Externas del TecNM (vacías). Los
 *    concursos y retos para estudiantes llegan por el descubridor (Google
 *    News, solo dominios .mx).
 *
 * Se puede ejecutar varias veces: no duplica ni sobrescribe lo que el
 * administrador haya editado.
 */
class CatalogoInicialSeeder extends Seeder
{
    public const CATEGORIAS = [
        ['investigación', 'Financiamiento de proyectos de investigación científica, humanística y tecnológica.'],
        ['infraestructura educativa', 'Obra y equipamiento de planteles (FAM y programas similares).'],
        ['becas y apoyos personales', 'Becas, estancias pagadas y apoyos económicos a estudiantes, docentes o investigadores.'],
        ['concursos, retos y hackatones', 'Concursos, olimpiadas, retos de innovación y hackatones, sobre todo para estudiantes.'],
        ['premios y reconocimientos', 'Premios, distinciones y reconocimientos a trayectorias o trabajos.'],
        ['eventos académicos', 'Congresos, foros, ferias y encuentros con convocatoria para participar.'],
        ['formación', 'Cursos, talleres, diplomados, veranos científicos y estancias de formación.'],
    ];

    public const ORGANISMOS = [
        ['https://secihti.mx', 'Secretaría de Ciencia, Humanidades, Tecnología e Innovación (SECIHTI)', 'Dependencia federal de ciencia y tecnología (antes CONAHCYT).', 'FEDERAL'],
        // Sin él, el enriquecimiento confundía la fuente de Yucatán con SECIHTI
        // por compartir «Secretaría» y «Ciencia».
        ['https://ciencia.yucatan.gob.mx', 'Secretaría de Ciencia de Yucatán', 'Dependencia del Gobierno del Estado de Yucatán para ciencia, tecnología e innovación.', 'ESTATAL'],
        ['https://dgesui.ses.sep.gob.mx', 'Secretaría de Educación Pública (SEP) - DGESUI', 'Dirección General de Educación Superior Universitaria e Intercultural; publica el FAM.', 'FEDERAL'],
        ['https://www.tecnm.mx', 'Tecnológico Nacional de México (TecNM)', 'Sistema al que pertenece el ITSVA; publica convocatorias para institutos, docentes y estudiantes.', 'FEDERAL'],
        ['https://www.comexus.org.mx', 'Comisión México-Estados Unidos para el Intercambio Educativo y Cultural (COMEXUS)', 'Administra las becas Fulbright-García Robles.', 'INTERNACIONAL'],
    ];

    /** [nombre, url, selector_config, requiere_javascript] — todas activas. */
    public const FUENTES = [
        // El spider tiene reglas propias para SECIHTI.
        ['SECIHTI', 'https://www.secihti.mx/convocatorias/', null, false],
        // Programa anual: se busca la convocatoria del año en curso.
        ['DGESUI - Fondo de Aportaciones Múltiples (FAM)', 'https://dgesui.ses.sep.gob.mx/programas/fondo-de-aportaciones-multiples', ['programa_anual' => 'FAM'], false],
        ['Secretaría de Ciencia de Yucatán (SECIHTI Yucatán)', 'https://ciencia.yucatan.gob.mx/convocatorias/', ['rutas' => ['/otras-convocatorias']], false],
        ['COMEXUS - Becas Fulbright para mexicanos', 'https://www.comexus.org.mx/becas_mexicanos_home.php', ['rutas' => ['/becas_para_mexicanos']], false],
        ['TecNM - Convocatorias', 'https://www.tecnm.mx/?vista=Convocatorias_Tecnm', null, false],
    ];

    public function run(): void
    {
        $ahora = now();

        foreach (self::CATEGORIAS as [$nombre, $descripcion]) {
            if (DB::table('categorias')->whereRaw('LOWER(TRIM(nombre)) = ?', [$nombre])->exists()) {
                continue;
            }

            DB::table('categorias')->insert([
                'nombre' => $nombre,
                'descripcion' => $descripcion,
                'estado' => true,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ]);
        }

        foreach (self::ORGANISMOS as [$sitio, $nombre, $descripcion, $tipo]) {
            if (DB::table('organismos')->where('sitio_web', $sitio)->exists()) {
                continue;
            }

            DB::table('organismos')->insert([
                'sitio_web' => $sitio,
                'nombre' => $nombre,
                'descripcion' => $descripcion,
                'tipo_organismo' => $tipo,
                'pais' => 'México',
                'estado' => true,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ]);
        }

        foreach (self::FUENTES as [$nombre, $url, $configuracion, $javascript]) {
            if (DB::table('fuentes')->where('url_base', $url)->exists()) {
                continue;
            }

            DB::table('fuentes')->insert([
                'nombre' => $nombre,
                'url_base' => $url,
                'tipo_fuente' => 'WEB',
                'selector_config' => $configuracion !== null ? json_encode($configuracion) : null,
                'requiere_javascript' => $javascript,
                'activa' => true,
                'frecuencia_scraping' => 1440,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ]);
        }
    }
}
