import os
import re

from datetime import date
from pathlib import Path
from urllib.parse import unquote, urldefrag, urlparse

import psycopg
from dotenv import load_dotenv

from app.duplicados import buscar_misma
from app.urls import hash_url
from app.es_oportunidad import motivo_no_oportunidad


BASE_DIR = Path(__file__).resolve().parent.parent

load_dotenv(BASE_DIR / ".env")


def conectar():
    return psycopg.connect(
        host=os.getenv("DB_HOST", "127.0.0.1"),
        port=int(os.getenv("DB_PORT", "5432")),
        dbname=os.environ["DB_DATABASE"],
        user=os.environ["DB_USERNAME"],
        password=os.environ["DB_PASSWORD"],
    )


def normalizar_url(url):
    if not url:
        return None

    url, _ = urldefrag(url)

    return url.strip().rstrip("/")


def obtener_fecha_cierre(resultado):
    """
    Obtiene únicamente una fecha de cierre que el
    resolvedor haya marcado como utilizable.

    Nunca convierte CIERRE_PROCESO en fecha_cierre.
    """

    candidato = resultado.get(
        "fecha_cierre_candidata"
    )

    if not candidato:
        return None

    if not candidato.get("utilizable"):
        return None

    return candidato.get("fecha")


# El historial empieza en 2025: lo anterior no le sirve a nadie y solo
# llena la base (listados de SECIHTI y TecNM traen convocatorias desde 2019).
ANIO_MINIMO = int(os.getenv("ANIO_MINIMO_CONVOCATORIAS", "2025"))


def es_anterior_al_historial(titulo, url, fecha_cierre, anio_minimo=None):
    """
    ¿Es de antes de 2025? Por la fecha de cierre si la tiene; si no, por los
    años que mencionan el título y la URL (todos anteriores al mínimo). Sin
    fecha ni años, se conserva.
    """
    anio_minimo = anio_minimo or ANIO_MINIMO

    if fecha_cierre:
        try:
            return date.fromisoformat(str(fecha_cierre)[:10]).year < anio_minimo
        except ValueError:
            pass

    # Las carpetas de fecha (/uploads/2024/11/) son de cuándo se subió el
    # archivo, no de la convocatoria.
    ruta = re.sub(r"/20[0-9]{2}/[01][0-9](?=/)", "/", unquote(url or ""))
    anios = [int(a) for a in re.findall(r"(?<!\d)(20[0-9]{2})(?!\d)", f"{titulo or ''} {ruta}")]

    return bool(anios) and max(anios) < anio_minimo


def anio_maximo_configurado():
    """Último año aceptado; solo lo fija la carga inicial cuando se pide «solo 2025»."""
    valor = os.getenv("ANIO_MAXIMO_CONVOCATORIAS", "").strip()
    return int(valor) if valor.isdigit() else None


def es_posterior_al_rango(titulo, url, fecha_cierre, anio_maximo=None):
    """
    ¿Es de después del último año pedido? Misma lógica que
    es_anterior_al_historial, al revés. Sin año máximo, nunca.
    """
    anio_maximo = anio_maximo or anio_maximo_configurado()

    if not anio_maximo:
        return False

    if fecha_cierre:
        try:
            return date.fromisoformat(str(fecha_cierre)[:10]).year > anio_maximo
        except ValueError:
            pass

    ruta = re.sub(r"/20[0-9]{2}/[01][0-9](?=/)", "/", unquote(url or ""))
    anios = [int(a) for a in re.findall(r"(?<!\d)(20[0-9]{2})(?!\d)", f"{titulo or ''} {ruta}")]

    return bool(anios) and min(anios) > anio_maximo


def buscar_convocatoria(
    cursor,
    url_original,
    url_hash,
):
    cursor.execute(
        """
        SELECT
            id,
            titulo,
            fecha_cierre,
            fuente_id
        FROM convocatorias
        WHERE url_hash = %s
           OR RTRIM(url_original, '/') = %s
        ORDER BY id
        LIMIT 1
        """,
        (
            url_hash,
            url_original,
        ),
    )

    return cursor.fetchone()


TIPOS_DOCUMENTO = {
    ".pdf": ("PDF", "application/pdf"),
    ".xlsx": ("EXCEL", "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"),
    ".xls": ("EXCEL", "application/vnd.ms-excel"),
    ".docx": ("WORD", "application/vnd.openxmlformats-officedocument.wordprocessingml.document"),
    ".doc": ("WORD", "application/msword"),
}


def tipo_de_documento(url):
    """Tipo por la extensión; sin extensión de documento es un enlace a
    otra página de la misma convocatoria."""
    ruta = urlparse(url).path.lower()
    return next(
        (tipo for extension, tipo in TIPOS_DOCUMENTO.items() if ruta.endswith(extension)),
        ("ENLACE", "text/html"),
    )


def guardar_documentos(
    cursor,
    convocatoria_id,
    documentos,
):
    insertados = 0
    existentes = 0

    for documento in documentos:
        url_archivo = documento.get("url")

        if not url_archivo:
            continue

        nombre = (
            documento.get("nombre")
            or "Documento PDF"
        )

        cursor.execute(
            """
            SELECT id
            FROM convocatoria_archivos
            WHERE convocatoria_id = %s
              AND url_archivo IN (%s, %s)
            LIMIT 1
            """,
            (
                convocatoria_id,
                url_archivo,
                # «Convocatoria%20X.pdf» y «Convocatoria X.pdf» son el mismo.
                unquote(url_archivo),
            ),
        )

        if cursor.fetchone():
            existentes += 1
            continue

        tipo_archivo, mime_type = tipo_de_documento(url_archivo)

        cursor.execute(
            """
            INSERT INTO convocatoria_archivos (
                convocatoria_id,
                nombre,
                tipo_archivo,
                mime_type,
                url_archivo,
                created_at,
                updated_at
            )
            VALUES (
                %s,
                %s,
                %s,
                %s,
                %s,
                NOW(),
                NOW()
            )
            """,
            (
                convocatoria_id,
                nombre,
                tipo_archivo,
                mime_type,
                url_archivo,
            ),
        )

        insertados += 1

    return {
        "insertados": insertados,
        "existentes": existentes,
    }


def guardar_resultado_scrapy(
    resultado,
    fuente_id,
):
    """
    Guarda una convocatoria producida por Scrapy.

    Si ya existe:
        - no crea otra convocatoria;
        - comprueba y agrega PDFs faltantes.

    Si no existe:
        - crea la convocatoria;
        - usa fecha_cierre_candidata únicamente
          cuando utilizable=True;
        - guarda sus documentos PDF.

    Devuelve un resumen de la operación.
    """

    titulo = (
        resultado.get("titulo")
        or ""
    ).strip()

    if not titulo:
        return {
            "estado": "SIN_TITULO",
            "convocatoria_id": None,
        }

    url_original = normalizar_url(
        resultado.get("url_original")
    )

    if not url_original:
        return {
            "estado": "SIN_URL",
            "convocatoria_id": None,
        }

    url_hash = hash_url(
        url_original
    )

    fecha_cierre = obtener_fecha_cierre(
        resultado
    )

    documentos = resultado.get(
        "documentos",
        [],
    )

    if es_anterior_al_historial(titulo, url_original, fecha_cierre):
        return {
            "estado": "ANTERIOR_AL_HISTORIAL",
            "convocatoria_id": None,
        }

    if es_posterior_al_rango(titulo, url_original, fecha_cierre):
        # Carga inicial de «solo 2025»: lo de 2026 lo trae el ciclo normal.
        return {
            "estado": "FUERA_DEL_RANGO",
            "convocatoria_id": None,
        }

    with conectar() as conexion:
        with conexion.transaction():
            with conexion.cursor() as cursor:

                existente = buscar_convocatoria(
                    cursor,
                    url_original,
                    url_hash,
                )

                misma = None
                if not existente:
                    # El mismo enlace no está, pero puede ser la misma
                    # convocatoria publicada en otro sitio (micrositio,
                    # PDF de bases, página de la secretaría).
                    misma = buscar_misma(cursor, titulo, fecha_cierre)

                if misma:
                    convocatoria_id = misma[0]

                    archivos = guardar_documentos(
                        cursor,
                        convocatoria_id,
                        [
                            *documentos,
                            {"nombre": "Otra página de la convocatoria", "url": url_original},
                        ],
                    )

                    # Completar lo que falte; lo que ya tiene no se cambia.
                    cursor.execute(
                        """
                        UPDATE convocatorias
                        SET descripcion = COALESCE(NULLIF(descripcion, ''), %s),
                            fecha_cierre = COALESCE(fecha_cierre, %s),
                            updated_at = NOW()
                        WHERE id = %s
                        """,
                        (resultado.get("descripcion"), fecha_cierre, convocatoria_id),
                    )

                    return {
                        "estado": "MISMA_CONVOCATORIA",
                        "convocatoria_id": convocatoria_id,
                        "fecha_cierre_actual": misma[2] or fecha_cierre,
                        "archivos": archivos,
                    }

                if existente:
                    convocatoria_id = existente[0]

                    archivos = guardar_documentos(
                        cursor,
                        convocatoria_id,
                        documentos,
                    )

                    return {
                        "estado": "YA_EXISTE",
                        "convocatoria_id": (
                            convocatoria_id
                        ),
                        "fecha_cierre_actual": (
                            existente[2]
                        ),
                        "archivos": archivos,
                    }

                # Solo entra lo que es una oportunidad para ITSVA: los enlaces
                # del menú de un sitio («Blog», «Prensa», «Agenda») se omiten.
                motivo = motivo_no_oportunidad(
                    titulo,
                    url_original,
                    resultado.get("descripcion"),
                )

                if motivo:
                    return {
                        "estado": "NO_ES_OPORTUNIDAD",
                        "convocatoria_id": None,
                        "motivo": motivo,
                    }

                # Categoría o archivo del sitio (una convocatoria retirada que
                # redirige a su categoría): no es una convocatoria.
                from app.paginas_listado import es_pagina_de_listado

                if es_pagina_de_listado(url_original, titulo):
                    return {
                        "estado": "PAGINA_LISTADO",
                        "convocatoria_id": None,
                    }

                cursor.execute(
                    """
                    INSERT INTO convocatorias (
                        titulo,
                        descripcion,
                        fecha_cierre,
                        fuente_id,
                        url_original,
                        url_hash,
                        origen,
                        estado,
                        fecha_extraccion,
                        created_at,
                        updated_at
                    )
                    VALUES (
                        %s,
                        %s,
                        %s,
                        %s,
                        %s,
                        %s,
                        'SCRAPING',
                        'PENDIENTE_REVISION',
                        NOW(),
                        NOW(),
                        NOW()
                    )
                    RETURNING id
                    """,
                    (
                        titulo,
                        resultado.get(
                            "descripcion"
                        ),
                        fecha_cierre,
                        fuente_id,
                        url_original,
                        url_hash,
                    ),
                )

                convocatoria_id = (
                    cursor.fetchone()[0]
                )

                archivos = guardar_documentos(
                    cursor,
                    convocatoria_id,
                    documentos,
                )

                return {
                    "estado": "CREADA",
                    "convocatoria_id": (
                        convocatoria_id
                    ),
                    "fecha_cierre": fecha_cierre,
                    "archivos": archivos,
                }
