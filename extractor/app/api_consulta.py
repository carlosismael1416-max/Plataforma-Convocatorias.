"""
API de consulta de Proyec Radar (solo lectura).

Expone las convocatorias publicadas para otros sistemas (una app móvil,
otro sistema del Tec, reportes). No reemplaza a la web: Laravel sigue
leyendo PostgreSQL directamente. Rutas bajo /api/v1:

    GET /api/v1/convocatorias        vigentes (o ?estado=historial|todas),
                                     búsqueda ?q=, filtros ?categoria_id=,
                                     ?organismo_id=, paginación ?pagina=&por_pagina=
    GET /api/v1/convocatorias/{id}   detalle con requisitos y archivos
    GET /api/v1/categorias
    GET /api/v1/organismos
    GET /api/v1/fuentes

Seguridad:
- Token obligatorio en el encabezado «Authorization: Bearer <token>»
  (variable API_CONSULTA_TOKEN). Sin token configurado, la API responde
  503: está apagada.
- Se conecta con su propio usuario de PostgreSQL (API_DB_USERNAME /
  API_DB_PASSWORD), que en el servidor solo tiene permiso de lectura sobre
  estas tablas (servidor/permisos_postgresql.sql). Además, cada conexión
  se abre en modo de solo lectura.
- Usa la misma regla de visibilidad que la web (app/reglas_visibilidad.py):
  nunca muestra pendientes, rechazadas ni NO_APLICA.
"""

from __future__ import annotations

import os
import re
import secrets
import unicodedata
from contextlib import contextmanager
from datetime import date, datetime
from decimal import Decimal

import psycopg
from fastapi import APIRouter, Depends, Header, HTTPException, Query
from psycopg.rows import dict_row

from app import reglas_visibilidad

router = APIRouter(prefix="/api/v1", tags=["Consulta (solo lectura)"])

POR_PAGINA_MAXIMO = 50


# ---------------------------------------------------------------- seguridad


def verificar_token(authorization: str | None = Header(default=None)) -> None:
    esperado = os.getenv("API_CONSULTA_TOKEN", "").strip()

    if not esperado:
        raise HTTPException(status_code=503, detail="La API de consulta no está habilitada.")

    recibido = ""
    if authorization and authorization.lower().startswith("bearer "):
        recibido = authorization[7:].strip()

    if not recibido or not secrets.compare_digest(recibido.encode(), esperado.encode()):
        raise HTTPException(
            status_code=401,
            detail="Token inválido o ausente.",
            headers={"WWW-Authenticate": "Bearer"},
        )


@contextmanager
def conexion_lectura():
    """Conexión de solo lectura con el usuario de la API (o el general si no hay uno propio)."""
    try:
        conexion = psycopg.connect(
            host=os.getenv("DB_HOST", "127.0.0.1"),
            port=int(os.getenv("DB_PORT", "5432")),
            dbname=os.environ["DB_DATABASE"],
            user=os.getenv("API_DB_USERNAME") or os.environ["DB_USERNAME"],
            password=os.getenv("API_DB_PASSWORD") or os.environ["DB_PASSWORD"],
            row_factory=dict_row,
            connect_timeout=5,
        )
    except (psycopg.Error, KeyError):
        raise HTTPException(status_code=503, detail="No se pudo consultar la base de datos.")

    conexion.read_only = True
    try:
        yield conexion
    finally:
        conexion.close()


# ---------------------------------------------------------------- utilidades


def _json(valor):
    if isinstance(valor, (date, datetime)):
        return valor.isoformat()
    if isinstance(valor, Decimal):
        return float(valor)
    return valor


def _fila(fila: dict) -> dict:
    return {clave: _json(valor) for clave, valor in fila.items()}


def sin_acentos(texto: str) -> str:
    """Mismo criterio que Str::ascii + lower en la web."""
    normal = unicodedata.normalize("NFKD", texto)
    return "".join(c for c in normal if not unicodedata.combining(c)).lower().strip()


def filtro_busqueda(q: str) -> tuple[str, list]:
    """Igual que Convocatoria::scopeBuscarTexto: texto completo en español + coincidencia parcial."""
    texto = sin_acentos(q)
    palabras = [p for p in re.split(r"[^a-z0-9]+", texto) if len(p) >= 2]
    patron = "%" + texto.replace("\\", "\\\\").replace("%", "\\%").replace("_", "\\_") + "%"

    partes, parametros = [], []
    if palabras:
        partes.append("c.busqueda @@ to_tsquery('spanish', %s)")
        parametros.append(" & ".join(f"{p}:*" for p in palabras))
    partes += [
        "itsva_sin_acentos(c.titulo) ILIKE %s",
        "itsva_sin_acentos(o.nombre) ILIKE %s",
        "itsva_sin_acentos(cat.nombre) ILIKE %s",
    ]
    parametros += [patron, patron, patron]
    return "(" + " OR ".join(partes) + ")", parametros


COLUMNAS_LISTA = """
    c.id, c.titulo, c.tipo, c.estado, c.modalidad, c.ubicacion,
    c.fecha_publicacion, c.fecha_inicio, c.fecha_cierre,
    c.monto_minimo, c.monto_maximo, c.moneda, c.url_original,
    cat.id AS categoria_id, cat.nombre AS categoria,
    o.id AS organismo_id, o.nombre AS organismo
"""

UNIONES = """
    FROM convocatorias c
    LEFT JOIN categorias cat ON cat.id = c.categoria_id
    LEFT JOIN organismos o ON o.id = c.organismo_id
"""


# ---------------------------------------------------------------- rutas


@router.get("/convocatorias", dependencies=[Depends(verificar_token)])
def listar_convocatorias(
    q: str | None = Query(default=None, max_length=200, description="Texto a buscar (sin importar acentos)."),
    estado: str = Query(default="vigentes", pattern="^(vigentes|historial|todas)$"),
    categoria_id: int | None = Query(default=None, gt=0),
    organismo_id: int | None = Query(default=None, gt=0),
    pagina: int = Query(default=1, ge=1, le=1000),
    por_pagina: int = Query(default=20, ge=1, le=POR_PAGINA_MAXIMO),
):
    condiciones = [{
        "vigentes": reglas_visibilidad.visible("c"),
        "historial": reglas_visibilidad.en_historial("c"),
        "todas": reglas_visibilidad.publicada("c"),
    }[estado]]
    parametros: list = []

    if q and q.strip():
        sql_busqueda, parametros_busqueda = filtro_busqueda(q)
        condiciones.append(sql_busqueda)
        parametros += parametros_busqueda
    if categoria_id:
        condiciones.append("c.categoria_id = %s")
        parametros.append(categoria_id)
    if organismo_id:
        condiciones.append("c.organismo_id = %s")
        parametros.append(organismo_id)

    where = " AND ".join(f"({c})" for c in condiciones)
    # Vigentes: primero las que cierran antes. Historial: las más recientes.
    orden = (
        "c.fecha_cierre ASC NULLS LAST, c.id DESC" if estado == "vigentes"
        else "c.fecha_cierre DESC NULLS LAST, c.id DESC"
    )

    with conexion_lectura() as conexion, conexion.cursor() as cursor:
        cursor.execute(f"SELECT COUNT(*) AS total {UNIONES} WHERE {where}", parametros)
        total = cursor.fetchone()["total"]

        cursor.execute(
            f"SELECT {COLUMNAS_LISTA} {UNIONES} WHERE {where} ORDER BY {orden} LIMIT %s OFFSET %s",
            parametros + [por_pagina, (pagina - 1) * por_pagina],
        )
        datos = [_fila(f) for f in cursor.fetchall()]

    return {
        "datos": datos,
        "pagina": pagina,
        "por_pagina": por_pagina,
        "total": total,
        "paginas": (total + por_pagina - 1) // por_pagina,
    }


@router.get("/convocatorias/{convocatoria_id}", dependencies=[Depends(verificar_token)])
def detalle_convocatoria(convocatoria_id: int):
    with conexion_lectura() as conexion, conexion.cursor() as cursor:
        cursor.execute(
            f"""
            SELECT {COLUMNAS_LISTA}, c.descripcion, c.objetivo, c.dirigido_a,
                   ({reglas_visibilidad.visible("c")}) AS vigente
            {UNIONES}
            WHERE c.id = %s AND {reglas_visibilidad.publicada("c")}
            """,
            (convocatoria_id,),
        )
        fila = cursor.fetchone()
        if fila is None:
            raise HTTPException(status_code=404, detail="Convocatoria no encontrada.")

        cursor.execute(
            """
            SELECT titulo, descripcion, obligatorio, tipo_requisito
            FROM convocatoria_requisitos WHERE convocatoria_id = %s ORDER BY orden NULLS LAST, id
            """,
            (convocatoria_id,),
        )
        requisitos = [_fila(r) for r in cursor.fetchall()]

        # Solo la dirección pública del documento; la ruta interna del servidor no se expone.
        cursor.execute(
            """
            SELECT nombre, tipo_archivo, mime_type, url_archivo
            FROM convocatoria_archivos
            WHERE convocatoria_id = %s AND url_archivo IS NOT NULL
            ORDER BY id
            """,
            (convocatoria_id,),
        )
        archivos = [_fila(a) for a in cursor.fetchall()]

    return {**_fila(fila), "requisitos": requisitos, "archivos": archivos}


@router.get("/categorias", dependencies=[Depends(verificar_token)])
def listar_categorias():
    with conexion_lectura() as conexion, conexion.cursor() as cursor:
        cursor.execute("SELECT id, nombre, descripcion FROM categorias WHERE estado = TRUE ORDER BY nombre")
        return {"datos": [_fila(f) for f in cursor.fetchall()]}


@router.get("/organismos", dependencies=[Depends(verificar_token)])
def listar_organismos():
    with conexion_lectura() as conexion, conexion.cursor() as cursor:
        cursor.execute(
            "SELECT id, nombre, sitio_web, tipo_organismo, pais FROM organismos WHERE estado = TRUE ORDER BY nombre"
        )
        return {"datos": [_fila(f) for f in cursor.fetchall()]}


@router.get("/fuentes", dependencies=[Depends(verificar_token)])
def listar_fuentes():
    with conexion_lectura() as conexion, conexion.cursor() as cursor:
        cursor.execute("SELECT id, nombre, url_base FROM fuentes WHERE activa = TRUE ORDER BY nombre")
        return {"datos": [_fila(f) for f in cursor.fetchall()]}
