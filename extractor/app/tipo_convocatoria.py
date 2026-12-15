"""
Tipo de convocatoria y a quién va dirigida.

Desde el 18-oct-2026 la plataforma también publica becas, premios,
concursos, eventos y actividades de formación, marcados para que cada
usuario sepa qué es y a quién le sirve (la institución, docentes e
investigadores o estudiantes). Reglas puras sobre texto normalizado:
título y ruta de la URL deciden el tipo; objetivo y descripción ayudan
a saber a quién va dirigida.

Tipos:
    FINANCIAMIENTO  apoyo económico a proyectos (el caso original)
    BECA            becas y apoyos personales
    PREMIO          premios, reconocimientos, distinciones
    CONCURSO        concursos, olimpiadas, retos, hackatones
    EVENTO          congresos, ferias, foros, expociencias
    FORMACION       cursos, talleres, diplomados, veranos, estancias
    PROGRAMA        programas de movilidad, intercambio o vinculación que no
                    son una beca ni un fondo para proyectos (15-dic-2026)
    NO_APLICA       interno: resultados, vacantes, no elegibles (nunca
                    se publica ni se muestra en el historial)
"""

from __future__ import annotations

import re
import unicodedata
from urllib.parse import unquote, urlparse


AUDIENCIAS = ("INSTITUCION", "DOCENTES", "ESTUDIANTES")

# Orden = prioridad: el primero que aparezca en título o ruta decide.
# (Un «concurso para el premio…» es concurso; «beca de investigación»
# es beca.)
_PATRONES_TIPO = (
    ("BECA", r"\bbecas?\b|\bbecari[oa]s?\b|\bmanutencion\b"),
    ("CONCURSO", r"\bconcursos?\b|\bcopa\b|\btorneos?\b|\bolimpiadas?\b|\bhackath?on(es|s)?\b|\b(data|idea)th?on(es|s)?\b|\bretos?\b|\bdesafios?\b|\bchallenge\b|\bcertamen\b|\bcompetencia\b|\binnovatecnm\b"),
    ("PREMIO", r"\bpremios?\b|\breconocimientos?\b|\bdistincion\b|\bpresea\b|\bgalardon\b|\bmedalla\b"),
    ("EVENTO", r"\bcongresos?\b|\bferias?\b|\bforos?\b|\bsimposios?\b|\bseminarios?\b|\bencuentros?\b|\bjornadas?\b|\bexpociencias\b|\bcoloquios?\b|\bsemana (nacional |estatal )?de (la )?ciencia\b"),
    ("FORMACION", r"\bcursos?\b|\btalleres?\b|\bdiplomados?\b|\bverano de la (ciencia|investigacion)\b|\bformacion temprana\b|\bestancias?\b|\bescuela de verano\b|\bcapacitacion\b"),
    # Al final: «Programa de becas» es beca y «Programa de apoyo a
    # proyectos» es financiamiento (ver _NO_ES_PROGRAMA).
    ("PROGRAMA", r"\bprogramas?\b|\bmovilidad\b|\bintercambio\b"),
)

# Un «programa» que en realidad reparte dinero para proyectos sigue siendo
# financiamiento (el caso original de la plataforma).
_NO_ES_PROGRAMA = r"\bproyectos?\b|\bfondos?\b|\bfinanciamiento\b|\bapoyos? (economicos? )?(a|para) (la )?(investigacion|innovacion|proyectos)\b|\bestimulos?\b|\bsubsidios?\b"

_PATRONES_AUDIENCIA = (
    ("ESTUDIANTES", r"\bestudiantes?\b|\balumn[oa]s?\b|\bjovenes\b|\bbachillerato\b|\blicenciatura\b|\bpregrado\b|\bnivel (medio )?superior\b|\btesistas?\b|\btesis\b|\bposgrado\b|\bmaestria\b|\bdoctorado\b|\bverano de la (ciencia|investigacion)\b|\bformacion temprana\b|\bninas? y ninos\b|\bninez\b"),
    ("DOCENTES", r"\bdocentes?\b|\bprofesor(es|as)?\b|\binvestigador(es|as)?\b|\bpersonal academico\b|\bacademic[oa]s\b|\bcientific[oa]s\b|\bsnii?\b|\bsistema nacional de investigador"),
    ("INSTITUCION", r"\binstituciones?\b|\bies\b|\buniversidad(es)?\b|\btecnologicos?\b|\bcentros? (publicos? )?de investigacion\b|\bentidades?\b|\borganizaciones?\b|\bempresas?\b|\bdependencias?\b|\bgrupos? de investigacion\b|\bcuerpos? academicos?\b|\bredes? de investigacion\b|\brevistas?\b"),
)

# Nunca son convocatorias para participar: anuncios de resultados y
# vacantes o nombramientos.
_PATRONES_NO_APLICA = (
    (r"\bresultados?\b|\bganador(es|as)\b|\blista de (aceptad|seleccionad)|\bfallo\b|\bseleccionad[oa]s\b", "anuncio de resultados"),
    (r"\bvacantes?\b|\bplazas?\b|\bocupar el cargo\b|\bnombramiento\b|\btitular de la direccion\b|\bproceso de admision\b|\bservicio profesional de carrera\b", "vacante, plaza o admisión"),
)

# Concursos de plazas del Servicio Profesional de Carrera (SEP y demás
# dependencias): sus PDF se titulan «CONVOCATORIA PÚBLICA Y ABIERTA
# 47/2026», sin nada que delate la vacante, y el texto de estos PDF sale
# con espacios rotos («Comité s Técnico s de Selección»). Marcas propias
# de la Ley del SPC, buscadas en objetivo y descripción.
_CUERPO_VACANTE_SPC = r"\btrabajaen\b|\bservicio\s?s? profesional de carrera\b|\bcomite\s?s? tecnico\s?s? de seleccion\b"

# Programas que excluyen a quienes tienen nacionalidad mexicana (caso
# real: «Apoyo Complementario SECIHTI-OEA», solo para extranjeros).
_EXCLUYE_MEXICANOS = r"\b(con excepcion|a excepcion|excepto|salvo)( de)? (los |las )?(estudiantes |personas |ciudadan[oa]s )?(de nacionalidad )?mexican[oa]s\b|\bno (podran participar|son elegibles) (los |las )?(estudiantes |personas )?mexican[oa]s\b"


# El ITSVA es un Instituto Tecnológico Superior descentralizado (estatal)
# del TecNM. Algunas convocatorias del TecNM son solo para los Institutos
# Tecnológicos Federales (caso real: «Licencia Beca Comisión 2026»).
_SOLO_FEDERALES = r"\b(institutos? tecnologicos? federales|its? federales)\b"


def normalizar(valor: str | None) -> str:
    valor = unicodedata.normalize("NFKD", valor or "")
    valor = "".join(c for c in valor if not unicodedata.combining(c))
    return re.sub(r"\s+", " ", valor.casefold()).strip()


def texto_de_ruta(url: str | None) -> str:
    try:
        ruta = unquote(urlparse(url or "").path)
    except Exception:
        return ""
    return normalizar(re.sub(r"[/_\-.]+", " ", ruta))


def excluye_mexicanos(objetivo: str | None, descripcion: str | None) -> bool:
    texto = normalizar(f"{objetivo or ''} {(descripcion or '')[:3000]}")
    return re.search(_EXCLUYE_MEXICANOS, texto) is not None


def solo_tecnologicos_federales(objetivo: str | None, descripcion: str | None) -> bool:
    """
    Solo para los Tecnológicos Federales: los nombra y no menciona a los
    descentralizados («aplica para Federales y Descentralizados» sí es
    elegible).
    """
    texto = normalizar(f"{objetivo or ''} {(descripcion or '')[:3000]}")
    return re.search(_SOLO_FEDERALES, texto) is not None and "descentralizad" not in texto


NOMBRES_TIPO = {
    "FINANCIAMIENTO": "financiamiento",
    "BECA": "beca",
    "CONCURSO": "concurso o reto",
    "PREMIO": "premio",
    "EVENTO": "evento",
    "FORMACION": "formación",
    "PROGRAMA": "programa",
}

NOMBRES_AUDIENCIA = {
    "INSTITUCION": "la institución",
    "DOCENTES": "docentes e investigadores",
    "ESTUDIANTES": "estudiantes",
}


def _palabra(patron: str, texto: str) -> str | None:
    """La palabra que activó la regla, para explicarla."""
    encontrado = re.search(patron, texto)
    return encontrado.group(0) if encontrado else None


def motivo_no_aplica(titulo: str | None, url: str | None) -> str | None:
    texto = normalizar(f"{titulo or ''} {texto_de_ruta(url)}")
    for patron, motivo in _PATRONES_NO_APLICA:
        if re.search(patron, texto):
            return motivo
    return None


def clasificar_tipo(
    titulo: str | None,
    url: str | None = None,
    objetivo: str | None = None,
    descripcion: str | None = None,
) -> dict:
    """
    Devuelve {"tipo", "dirigido_a" (lista), "motivo", "explicacion"}.
    NO_APLICA solo por resultados/vacantes; la elegibilidad geográfica la
    decide el validador. «explicacion» dice, en palabras, qué regla decidió
    el tipo y la audiencia (se guarda en convocatorias.clasificacion_motivo
    y el administrador la ve al revisar).
    """
    titulo_ruta = normalizar(f"{titulo or ''} {texto_de_ruta(url)}")
    cuerpo = normalizar(f"{objetivo or ''} {(descripcion or '')[:2000]}")

    motivo = motivo_no_aplica(titulo, url)
    if not motivo and re.search(_CUERPO_VACANTE_SPC, cuerpo):
        motivo = "vacante del Servicio Profesional de Carrera"
    if not motivo:
        # Enlaces del menú de un sitio («Blog», «Prensa», «Agenda») y lo
        # que no dice ser una oportunidad (app/es_oportunidad.py).
        from app.es_oportunidad import motivo_no_oportunidad

        no_oportunidad = motivo_no_oportunidad(titulo, url, f"{objetivo or ''} {descripcion or ''}")
        if no_oportunidad:
            motivo = f"no es una oportunidad ({no_oportunidad})"

    if motivo:
        return {
            "tipo": "NO_APLICA",
            "dirigido_a": [],
            "motivo": motivo,
            "explicacion": {"tipo": f"No se publica: {motivo}." if motivo.startswith("no es") else f"No se publica: el título o la dirección indican {motivo}."},
        }

    tipo = "FINANCIAMIENTO"
    explicacion_tipo = (
        "Financiamiento: es el tipo por omisión, porque ni el título ni la "
        "dirección mencionan beca, concurso, premio, evento, formación o programa."
    )
    for nombre, patron in _PATRONES_TIPO:
        palabra = _palabra(patron, titulo_ruta)
        if palabra and nombre == "PROGRAMA" and re.search(_NO_ES_PROGRAMA, titulo_ruta):
            continue
        if palabra:
            tipo = nombre
            explicacion_tipo = f"{NOMBRES_TIPO[nombre].capitalize()}: el título o la dirección dicen «{palabra}»."
            break

    # Sin pista en el título: una beca o apoyo personal a estudiantes se
    # reconoce por el objetivo («otorgar becas…», «apoyos a estudiantes»).
    if tipo == "FINANCIAMIENTO":
        palabra = _palabra(
            r"\b(otorgamiento|otorgar|otorga) de (una |las |los )?becas?\b"
            r"|\bapoyos? (economicos? |complementarios? )?(a|para) (estudiantes|alumn[oa]s|becari[oa]s)\b",
            cuerpo,
        )
        if palabra:
            tipo = "BECA"
            explicacion_tipo = f"Beca: el objetivo o la descripción dicen «{palabra}»."

    texto_audiencia = f"{titulo_ruta} {cuerpo}"
    pistas = {}
    for audiencia, patron in _PATRONES_AUDIENCIA:
        palabra = _palabra(patron, texto_audiencia)
        if palabra:
            pistas[audiencia] = palabra
    dirigido_a = list(pistas)

    # Una beca o un curso son personales: «instituciones» en su texto
    # suele ser dónde se estudia, no a quién se dirige.
    if tipo in ("BECA", "FORMACION") and dirigido_a != ["INSTITUCION"]:
        dirigido_a = [a for a in dirigido_a if a != "INSTITUCION"]

    por_omision = not dirigido_a
    if por_omision:
        dirigido_a = {
            "FINANCIAMIENTO": ["INSTITUCION", "DOCENTES"],
            "BECA": ["ESTUDIANTES"],
            "FORMACION": ["ESTUDIANTES"],
        }.get(tipo, [])

    # Orden estable para mostrar.
    dirigido_a = [a for a in AUDIENCIAS if a in dirigido_a]

    if not dirigido_a:
        explicacion_audiencia = "El texto no dice a quién va dirigida."
    elif por_omision:
        explicacion_audiencia = (
            "El texto no dice a quién va dirigida; por ser "
            f"{NOMBRES_TIPO[tipo]} se supone que a "
            + " y ".join(NOMBRES_AUDIENCIA[a] for a in dirigido_a)
            + "."
        )
    else:
        explicacion_audiencia = "; ".join(
            f"{NOMBRES_AUDIENCIA[a].capitalize()}: el texto dice «{pistas[a]}»" for a in dirigido_a
        ) + "."

    return {
        "tipo": tipo,
        "dirigido_a": dirigido_a,
        "motivo": None,
        "explicacion": {"tipo": explicacion_tipo, "dirigido_a": explicacion_audiencia},
    }


def clasificar_existente(fila: dict) -> tuple[str, list[str], str]:
    """
    Tipo, audiencia y motivo de una convocatoria ya guardada (también las
    que el ciclo cerró sin validar). Lo no elegible para ITSVA queda
    NO_APLICA; las subidas a mano nunca.
    """
    from app.descubrimiento.elegibilidad import evaluar_elegibilidad

    resultado = clasificar_tipo(fila["titulo"], fila["url_original"], fila["objetivo"], fila["descripcion"])
    tipo, dirigido, motivo = resultado["tipo"], resultado["dirigido_a"], resultado["motivo"] or ""

    if fila["origen"] == "MANUAL":
        return ("FINANCIAMIENTO" if tipo == "NO_APLICA" else tipo), dirigido, ""

    if tipo != "NO_APLICA":
        elegibilidad = evaluar_elegibilidad(fila["titulo"] or "", fila["url_original"] or "")
        if not elegibilidad["elegible"]:
            return "NO_APLICA", [], f"no elegible: {elegibilidad['motivo']}"
        if excluye_mexicanos(fila["objetivo"], fila["descripcion"]):
            return "NO_APLICA", [], "excluye a mexicanos"

    return tipo, dirigido, motivo
