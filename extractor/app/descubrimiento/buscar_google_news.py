from __future__ import annotations

import os
import time
from typing import Any
from urllib.parse import parse_qs, urlencode, urlparse
import xml.etree.ElementTree as ET

import requests


GOOGLE_NEWS_RSS = (
    "https://news.google.com/rss/search"
)


class GoogleNewsError(RuntimeError):
    pass


def _dominio(url: str) -> str:
    try:
        return (
            urlparse(url)
            .netloc
            .lower()
            .removeprefix("www.")
        )
    except Exception:
        return ""


# Reintentos ante límite de peticiones (429), errores del servidor (5xx)
# y fallos de red pasajeros (SSL EOF, DNS): antes una sola falla dejaba la
# consulta sin resultados en todo el ciclo.
REINTENTOS = 3
ESPERA_BASE_SEGUNDOS = 8
ESPERA_MAXIMA_SEGUNDOS = 60


def descargar_con_reintentos(url: str, headers: dict, nombre: str) -> requests.Response:
    ultimo_error = None

    for intento in range(1, REINTENTOS + 1):
        respuesta = None
        try:
            respuesta = requests.get(url, headers=headers, timeout=(5, 20))
        except requests.RequestException as error:
            ultimo_error = GoogleNewsError(f"No se pudo consultar {nombre}: {error}")
        else:
            if respuesta.status_code == 200:
                return respuesta

            ultimo_error = GoogleNewsError(f"{nombre} respondió HTTP {respuesta.status_code}.")

            if respuesta.status_code != 429 and respuesta.status_code < 500:
                raise ultimo_error

        if intento == REINTENTOS:
            break

        espera = ESPERA_BASE_SEGUNDOS * (2 ** (intento - 1))
        reintentar_tras = respuesta.headers.get("Retry-After") if respuesta is not None else None
        if reintentar_tras and reintentar_tras.isdigit():
            espera = int(reintentar_tras)
        espera = min(espera, ESPERA_MAXIMA_SEGUNDOS)

        print(f"  {ultimo_error} Reintento {intento}/{REINTENTOS - 1} en {espera} s.")
        time.sleep(espera)

    raise ultimo_error


def buscar_google_news(
    consulta: str,
    cantidad: int = 20,
) -> list[dict[str, Any]]:
    """
    Busca noticias/documentos mediante
    Google News RSS.

    No requiere API key.
    No modifica PostgreSQL.
    No abre navegador.
    """

    consulta = consulta.strip()

    if not consulta:
        raise ValueError(
            "La consulta no puede estar vacía."
        )

    if not 1 <= cantidad <= 100:
        raise ValueError(
            "cantidad debe estar entre 1 y 100."
        )

    parametros = {
        "q": consulta,
        "hl": "es-419",
        "gl": "MX",
        "ceid": "MX:es-419",
    }

    url = (
        GOOGLE_NEWS_RSS
        + "?"
        + urlencode(parametros)
    )

    headers = {
        "Accept": (
            "application/rss+xml,"
            "application/xml,text/xml"
        ),
        "User-Agent": (
            "ITSVA-Convocatorias/1.0"
        ),
    }

    respuesta = descargar_con_reintentos(url, headers, "Google News RSS")

    try:
        raiz = ET.fromstring(
            respuesta.content
        )
    except ET.ParseError as error:
        raise GoogleNewsError(
            "Google News no devolvió "
            "un RSS válido."
        ) from error

    resultados = []

    for item in raiz.findall(
        "./channel/item"
    ):
        titulo = (
            item.findtext("title")
            or ""
        ).strip()

        enlace = (
            item.findtext("link")
            or ""
        ).strip()

        fecha = (
            item.findtext("pubDate")
            or ""
        ).strip()

        guid = (
            item.findtext("guid")
            or ""
        ).strip()

        fuente_elemento = (
            item.find("source")
        )

        fuente_nombre = ""
        fuente_url = ""

        if fuente_elemento is not None:
            fuente_nombre = (
                fuente_elemento.text
                or ""
            ).strip()

            fuente_url = (
                fuente_elemento.attrib
                .get("url", "")
                .strip()
            )

        if not enlace:
            continue

        resultados.append({
            "titulo": titulo,
            "url_google": enlace,
            "guid": guid or None,
            "fecha_publicacion":
                fecha or None,
            "fuente_nombre":
                fuente_nombre or None,
            "fuente_url":
                fuente_url or None,
            "dominio":
                _dominio(fuente_url),
            "origen_descubrimiento":
                "GOOGLE_NEWS_RSS",
        })

        if len(resultados) >= cantidad:
            break

    return resultados


# =========================================================
# BING NOTICIAS (segundo buscador, opcional)
# =========================================================

BING_NEWS_RSS = "https://www.bing.com/news/search"


def bing_habilitado() -> bool:
    """
    Apagado por omisión: las condiciones del RSS de Bing limitan su uso
    a lectores personales y no comerciales. Se enciende con
    BUSCADOR_BING=1 en .env cuando la institución lo autorice.
    """
    return os.getenv("BUSCADOR_BING", "0").strip().lower() in {"1", "true", "si", "sí", "yes"}


def _enlace_real_bing(enlace: str) -> str:
    """Bing envuelve cada nota en apiclick.aspx?url=<dirección real>."""
    partes = urlparse(enlace)
    if partes.netloc.endswith("bing.com"):
        real = parse_qs(partes.query).get("url")
        if real and real[0].startswith(("http://", "https://")):
            return real[0]
    return enlace


def buscar_bing_news(
    consulta: str,
    cantidad: int = 20,
) -> list[dict[str, Any]]:
    """
    Mismo formato que buscar_google_news. «url_google» lleva la
    dirección real de la nota (no hay que decodificarla).
    """
    consulta = consulta.replace("when:60d", "").strip()

    if not consulta:
        raise ValueError("La consulta no puede estar vacía.")

    url = BING_NEWS_RSS + "?" + urlencode({
        "q": consulta,
        "format": "rss",
        "setmkt": "es-MX",
        "setlang": "es",
        # Más recientes primero.
        "qft": "sortbydate=\"1\"",
    })

    respuesta = descargar_con_reintentos(
        url,
        {"Accept": "application/rss+xml,application/xml,text/xml", "User-Agent": "ITSVA-Convocatorias/1.0"},
        "Bing Noticias",
    )

    try:
        raiz = ET.fromstring(respuesta.content)
    except ET.ParseError as error:
        raise GoogleNewsError("Bing Noticias no devolvió un RSS válido.") from error

    resultados = []

    for item in raiz.findall("./channel/item"):
        titulo = (item.findtext("title") or "").strip()
        enlace = _enlace_real_bing((item.findtext("link") or "").strip())

        if not titulo or not enlace:
            continue

        fuente_nombre = ""
        for hijo in item:
            if hijo.tag.endswith("Source"):
                fuente_nombre = (hijo.text or "").strip()

        resultados.append({
            "titulo": titulo,
            "url_google": enlace,
            "guid": None,
            "fecha_publicacion": (item.findtext("pubDate") or "").strip() or None,
            "fuente_nombre": fuente_nombre or None,
            "fuente_url": None,
            "dominio": _dominio(enlace),
            "origen_descubrimiento": "BING_NEWS_RSS",
        })

        if len(resultados) >= cantidad:
            break

    return resultados
