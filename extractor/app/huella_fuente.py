"""
Huella del listado de una fuente oficial.

Leer una fuente cuesta dos procesos de Python, Scrapy y decenas de
peticiones. Si el listado tiene exactamente los mismos enlaces que la
última vez que se leyó completo, no puede haber convocatorias nuevas: el
ciclo se la salta y solo anota la revisión.

La huella es un SHA-256 de los enlaces del mismo sitio (dirección y
texto, ordenados) que hay en la página de la fuente (url_base), que es la
que lee el spider; selector_config.rutas solo filtra enlaces, no son
páginas aparte. No usa el HTML completo porque fechas, contadores de
visitas o tokens cambian en cada visita aunque no haya nada nuevo.

Por seguridad, cada fuente se lee completa al menos una vez cada
DIAS_LECTURA_COMPLETA días aunque su huella no cambie, y cualquier error
al calcularla hace que se lea normalmente.
"""

from __future__ import annotations

import hashlib
from urllib.parse import urljoin, urldefrag, urlparse

from selectolax.parser import HTMLParser

from app.seguridad_red import SesionSegura


USER_AGENT = "ITSVA-Convocatorias/1.0"
MAX_BYTES = 3_000_000
DIAS_LECTURA_COMPLETA = 7


def _host(url: str) -> str:
    return (urlparse(url).hostname or "").removeprefix("www.")


def enlaces_del_sitio(html: str, base_url: str) -> set[tuple[str, str]]:
    """{(url sin fragmento, texto)} de los enlaces del mismo sitio."""
    sitio = _host(base_url)
    arbol = HTMLParser(html)

    base = arbol.css_first("base[href]")
    if base is not None:
        base_url = urljoin(base_url, base.attributes.get("href") or "")

    enlaces = set()
    for nodo in arbol.css("a[href]"):
        href = (nodo.attributes.get("href") or "").strip()
        if not href or href.startswith(("javascript:", "mailto:", "tel:", "#")):
            continue

        url = urldefrag(urljoin(base_url, href))[0]
        if _host(url) != sitio:
            continue

        texto = " ".join(nodo.text(separator=" ").split())[:200]
        enlaces.add((url, texto))

    return enlaces


def _descargar(sesion: SesionSegura, url: str) -> str | None:
    respuesta = sesion.get(url, timeout=20, stream=True)
    try:
        if respuesta.status_code != 200:
            return None

        contenido = b""
        for bloque in respuesta.iter_content(65536):
            contenido += bloque
            if len(contenido) > MAX_BYTES:
                break

        return contenido.decode(respuesta.encoding or "utf-8", "ignore")
    finally:
        respuesta.close()


def calcular_huella(url_base: str, selector_config: dict | None = None) -> str | None:
    """SHA-256 de los enlaces del listado, o None si no se pudo leer."""
    sesion = SesionSegura()
    sesion.headers.update({"User-Agent": USER_AGENT})

    try:
        html = _descargar(sesion, url_base)
        if html is None:
            return None
        enlaces = enlaces_del_sitio(html, url_base)
    except Exception:
        return None

    if not enlaces:
        return None

    texto = "\n".join(f"{url}\t{titulo}" for url, titulo in sorted(enlaces))
    return hashlib.sha256(texto.encode("utf-8")).hexdigest()
