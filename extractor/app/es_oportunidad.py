"""
¿Lo que encontró el extractor es una oportunidad que le interese a ITSVA?

Filtro de entrada a la tabla de convocatorias. Cuando una fuente apunta a la
portada de un organismo (p. ej. gob.mx/amexcid), el listado genérico recoge
también los enlaces del menú: «Blog», «Prensa», «Agenda», «Álbum de fotos»,
«Sitio de Agencia Mexicana…». Sin este filtro entraban como convocatorias de
financiamiento (el tipo por omisión) y llenaban la lista de cosas que no se
pueden aprobar.

Solo pasa lo que dice ser una oportunidad: convocatoria, beca, programa o
apoyo, premio, concurso, hackatón o reto, evento o actividad de formación.
Reglas puras sobre texto normalizado (sin acentos ni mayúsculas).
"""

from __future__ import annotations

import re

from app.tipo_convocatoria import normalizar, texto_de_ruta

# Secciones de un sitio que nunca son una oportunidad. Se comparan contra el
# título completo, así «Agenda» se descarta pero «Agenda 2030: convocatoria
# de proyectos» no.
_SECCIONES = (
    r"inicio|home|portada|blog|blogs?|prensa|sala de prensa|agenda|agenda de actividades"
    r"|album(es)? de fotos|fotos|fotografias|galerias?( de (fotos|imagenes))?|imagenes|videos?|multimedia"
    r"|noticias|ultimas noticias|comunicados?( de prensa)?|boletines|boletin|avisos?|aviso de privacidad"
    r"|contacto|contactanos|directorio|organigrama|transparencia|rendicion de cuentas"
    r"|acerca de|quienes somos|nosotros|mision y vision|historia|marco (juridico|normativo)|normatividad"
    r"|documentos|publicaciones|informes?|estadisticas|datos abiertos|mapa de(l)? sitio|preguntas frecuentes"
    r"|enlaces( de interes)?|ligas de interes|redes sociales|facebook|twitter|x|instagram|youtube|linkedin"
    r"|acciones y programas|programas|tramites|servicios|eventos|actividades|convocatorias|ver todas?"
    r"|leer mas|ver mas|mas informacion|descargar|english|espanol|buscar|iniciar sesion|registrate"
)
_SECCION = re.compile(rf"^(?:{_SECCIONES})$")

# «Sitio de Agencia Mexicana…», «Página de la Secretaría…», «Portal del
# Conacyt»: el enlace a la portada de un organismo, no una convocatoria.
_SITIO_DE = re.compile(r"^(sitio|pagina|portal|micrositio|web)( web)? (oficial )?(de|del)\b")

# Palabras que dicen que se trata de una oportunidad. Basta una en el
# título o en la dirección.
_OPORTUNIDAD = re.compile(
    r"\bconvoca|\bbecas?\b|\bbecari|\bprogramas?\b|\bapoyos?\b|\bfondos?\b|\bfinanciamiento\b"
    r"|\bestimulos?\b|\bsubsidios?\b|\bpremios?\b|\breconocimientos?\b|\bdistincion\b|\bpresea\b"
    r"|\bconcursos?\b|\bcertamen\b|\bolimpiadas?\b|\btorneos?\b|\bcopa\b|\bhackath?on|\bhackaton"
    r"|\b(data|idea)th?on|\bretos?\b|\bdesafios?\b|\bcompetencia\b|\bchallenge\b"
    r"|\bcongresos?\b|\bferias?\b|\bforos?\b|\bsimposios?\b|\bseminarios?\b|\bcoloquios?\b"
    r"|\bencuentros?\b|\bjornadas?\b|\bexpociencias?\b|\bsemana (nacional |estatal )?de (la )?ciencia\b"
    r"|\bcursos?\b|\btalleres?\b|\bdiplomados?\b|\bverano de la\b|\bestancias?\b|\bescuela de verano\b"
    r"|\bcapacitacion\b|\bmovilidad\b|\bintercambio\b|\bpostula|\binscripcion|\bregistro de (proyectos|propuestas)\b"
    r"|\bproyectos? de (investigacion|innovacion|desarrollo)\b|\binnovatecnm\b|\bfellowships?\b"
    r"|\bscholarships?\b|\bgrants?\b|\bawards?\b|\bcompetition\b|\bcall for\b"
    # Capítulos y modalidades de una convocatoria marco de SECIHTI
    # («Capítulo Ciencia Básica y de Frontera 2026»).
    r"|\bcapitulos?\b|\bmodalidad(es)?\b|\bciencia basica\b|\bciencia de frontera\b"
)

# En la descripción hacen falta señales más fuertes que en el título (un
# texto largo menciona «programas» o «apoyos» casi siempre).
_OPORTUNIDAD_CUERPO = re.compile(
    r"\bconvocatoria\b|\bconvoca a\b|\bbases de (la convocatoria|participacion)\b"
    r"|\bfecha (limite|de cierre)\b|\brequisitos (de|para) (participacion|participar)\b"
    r"|\bpodran participar\b|\bregistro de (proyectos|propuestas|participantes)\b"
)


def motivo_no_oportunidad(
    titulo: str | None,
    url: str | None = None,
    descripcion: str | None = None,
) -> str | None:
    """
    None si parece una oportunidad; si no, el motivo en palabras para el
    registro del ciclo («sección del sitio: blog»).
    """
    titulo_n = normalizar(titulo).strip(" .:-–—|»«\"'")
    ruta = texto_de_ruta(url)

    if not titulo_n:
        return "sin título"

    if _SECCION.match(titulo_n):
        return f"sección del sitio: {titulo_n}"

    if _SITIO_DE.match(titulo_n) and not _OPORTUNIDAD.search(titulo_n):
        return "enlace a la portada de un organismo"

    if _OPORTUNIDAD.search(f"{titulo_n} {ruta}"):
        return None

    if _OPORTUNIDAD_CUERPO.search(normalizar((descripcion or "")[:4000])):
        return None

    return "el título, la dirección y el texto no mencionan una convocatoria, beca, programa, concurso o actividad"


def es_oportunidad(titulo: str | None, url: str | None = None, descripcion: str | None = None) -> bool:
    return motivo_no_oportunidad(titulo, url, descripcion) is None
