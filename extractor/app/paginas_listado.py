"""
Páginas de listado (categorías, etiquetas, archivos, paginación) que no
son una convocatoria. Ocurre cuando un sitio retira una convocatoria y
redirige su dirección a la categoría (SECIHTI lo hace): la página trae
títulos y fechas de varias convocatorias y parecía una más.
"""

from __future__ import annotations

import re
from urllib.parse import urlparse

# Segmentos de ruta de WordPress y de otros gestores para listados.
_SEGMENTOS_LISTADO = re.compile(
    r"/(convocatoria_categoria|category|categoria|categorias|tag|tags|etiqueta|etiquetas|"
    r"author|autor|archivo|archivos|archive|archives)(/|$)",
    re.IGNORECASE,
)

# .../page/2 al final de la ruta.
_PAGINACION = re.compile(r"/page/\d+/?$", re.IGNORECASE)

# Título que WordPress pone a los archivos de categoría: «X archivos»,
# «X Archives», «Archivo de X».
_TITULO_ARCHIVO = re.compile(r"(\s(archivos|archives)\s*$)|(^\s*archivos?\s+de\s)", re.IGNORECASE)


def es_pagina_de_listado(url: str | None, titulo: str | None = None) -> bool:
    ruta = urlparse(url or "").path or ""

    if _SEGMENTOS_LISTADO.search(ruta) or _PAGINACION.search(ruta):
        return True

    return bool(titulo and _TITULO_ARCHIVO.search(titulo))
