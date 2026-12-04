"""
Canales RSS y Atom de un portal institucional.

Muchos portales (WordPress, Joomla, Drupal, blogs de dependencias)
publican sus avisos en un canal RSS o Atom. Se busca primero el que
anuncia la portada (<link rel="alternate" type="application/rss+xml">)
y, si no hay, unas pocas rutas comunes. Solo se leen los canales del
mismo sitio, sin JavaScript ni evasión de protecciones, y el XML se lee
con defusedxml.

Devuelve las entradas cuyo título o enlace parecen una convocatoria,
concurso, reto, beca o premio; el clasificador del descubridor decide
después si sirven.
"""

from __future__ import annotations

import re
from urllib.parse import urljoin, urlparse

from defusedxml import ElementTree as ET
from selectolax.parser import HTMLParser

from app.seguridad_red import SesionSegura


USER_AGENT = "ITSVA-Convocatorias/1.0"

TIPOS_FEED = ("application/rss+xml", "application/atom+xml", "application/feed+json")

RUTAS_COMUNES = ("/feed/", "/rss.xml", "/atom.xml", "/index.php?format=feed&type=rss")

MAX_BYTES = 2_000_000

PALABRAS = re.compile(
    r"convoc|concurso|reto|hackat|desafio|desafío|beca|premio|olimpiada|fondo|financiamiento",
    re.IGNORECASE,
)


def _mismo_sitio(url: str, base: str) -> bool:
    a = (urlparse(url).hostname or "").removeprefix("www.")
    b = (urlparse(base).hostname or "").removeprefix("www.")
    return bool(a) and a == b


def _descargar(sesion: SesionSegura, url: str) -> bytes | None:
    try:
        respuesta = sesion.get(url, timeout=15, stream=True)
    except Exception:
        return None

    if respuesta.status_code != 200:
        respuesta.close()
        return None

    contenido = b""
    for bloque in respuesta.iter_content(65536):
        contenido += bloque
        if len(contenido) > MAX_BYTES:
            break
    respuesta.close()

    return contenido


def canales_anunciados(html: str, base_url: str) -> list[str]:
    """Canales que la portada declara en <link rel="alternate">."""
    canales = []
    for nodo in HTMLParser(html).css('link[rel="alternate"]'):
        tipo = (nodo.attributes.get("type") or "").lower()
        href = nodo.attributes.get("href") or ""
        if tipo in TIPOS_FEED and href and "comments" not in href:
            url = urljoin(base_url, href)
            if _mismo_sitio(url, base_url) and url not in canales:
                canales.append(url)
    return canales[:4]


def _texto(elemento, *nombres: str) -> str:
    for nombre in nombres:
        hijo = elemento.find(nombre)
        if hijo is not None:
            if hijo.text and hijo.text.strip():
                return hijo.text.strip()
            href = hijo.attrib.get("href")
            if href:
                return href.strip()
    return ""


def leer_entradas(xml: bytes) -> list[dict]:
    """Entradas (título, url, fecha) de un RSS 2.0 o Atom."""
    try:
        raiz = ET.fromstring(xml)
    except Exception:
        return []

    atom = "{http://www.w3.org/2005/Atom}"
    entradas = []

    for item in raiz.iter("item"):
        entradas.append({
            "titulo": _texto(item, "title"),
            "url": _texto(item, "link"),
            "fecha": _texto(item, "pubDate"),
        })

    for entrada in raiz.iter(f"{atom}entry"):
        enlace = ""
        for link in entrada.findall(f"{atom}link"):
            if link.attrib.get("rel", "alternate") == "alternate":
                enlace = link.attrib.get("href", "")
                break
        entradas.append({
            "titulo": _texto(entrada, f"{atom}title"),
            "url": enlace,
            "fecha": _texto(entrada, f"{atom}updated", f"{atom}published"),
        })

    return [e for e in entradas if e["url"]]


def buscar_feeds(url_base: str, max_entradas: int = 30) -> dict:
    """
    {"canales": [...], "resultados": [{"titulo","url","fecha"}], "error"}.
    Solo entradas del mismo sitio que mencionan una convocatoria.
    """
    sesion = SesionSegura()
    sesion.headers.update({"User-Agent": USER_AGENT})

    portada = _descargar(sesion, url_base)
    canales = canales_anunciados(portada.decode("utf-8", "ignore"), url_base) if portada else []

    if not canales:
        canales = [urljoin(url_base, ruta) for ruta in RUTAS_COMUNES]

    leidos = []
    resultados: dict[str, dict] = {}

    for canal in canales:
        xml = _descargar(sesion, canal)
        if not xml or b"<" not in xml[:200]:
            continue

        entradas = leer_entradas(xml)
        if not entradas:
            continue

        leidos.append(canal)
        for entrada in entradas:
            if not _mismo_sitio(entrada["url"], url_base):
                continue
            if not PALABRAS.search(f"{entrada['titulo']} {entrada['url']}"):
                continue
            resultados.setdefault(entrada["url"], entrada)

        if len(resultados) >= max_entradas:
            break

    return {
        "canales": leidos,
        "resultados": list(resultados.values())[:max_entradas],
        "error": None if leidos else "Sin canal RSS o Atom legible.",
    }
