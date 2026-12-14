"""
Estatus que el listado oficial le da a cada convocatoria («Abierta»,
«Concluida», «Permanente»…), por ejemplo la columna «Estatus» de
www.tecnm.mx/?vista=Convocatorias_Tecnm.

Sirve de contrapeso a la fecha leída del documento: si la fuente oficial
dice que sigue abierta, el motor no la cierra por fecha
(publicar_descubrimientos.cerrar_*_vencidas) y, si ya la había cerrado,
la reabre para volver a leer su fecha. Caso real: TecNM «Proyectos … 2027»
(PDF escaneado) se cerró con el 7-dic-2026 cuando cerraba el 31-ene-2027.
"""

from __future__ import annotations

from app.urls import hash_url

ABIERTA = "ABIERTA"

# Texto del listado -> valor guardado. Lo que no se reconoce se guarda tal
# cual (en mayúsculas) y no protege del cierre.
_ESTATUS = (
    ("abierta", ABIERTA),
    ("vigente", ABIERTA),
    ("permanente", "PERMANENTE"),
    ("concluida", "CONCLUIDA"),
    ("cerrada", "CONCLUIDA"),
    ("cancelada", "CANCELADA"),
)

# Estatus que impiden cerrar por fecha.
ESTATUS_ABIERTOS = (ABIERTA, "PERMANENTE")


def normalizar_estatus(texto: str | None) -> str | None:
    texto = " ".join((texto or "").split()).lower()
    if not texto:
        return None
    for clave, valor in _ESTATUS:
        if clave in texto:
            return valor
    return texto.upper()[:30]


def registrar(conexion, fuente_id: int, estatus_por_url: dict[str, str]) -> dict:
    """
    Guarda el estatus de cada convocatoria del listado (por url_hash) y
    reabre las que el motor cerró aunque la fuente las marca abiertas.
    Las convocatorias de la fuente que ya no aparecen en el listado
    pierden su estatus (vuelven a cerrarse por fecha como cualquier otra).
    """
    por_hash = {
        hash_url(url): estatus
        for url, texto in estatus_por_url.items()
        if (estatus := normalizar_estatus(texto))
    }

    resumen = {"actualizadas": 0, "reabiertas": [], "sin_estatus": 0}

    # Sin bloques leídos (página cambiada o caída) no se toca nada: si no,
    # se borraría el estatus de todas.
    if not por_hash:
        return resumen

    with conexion.cursor() as cursor:
        for clave, estatus in por_hash.items():
            cursor.execute(
                """
                UPDATE convocatorias
                SET estatus_fuente = %s,
                    estatus_fuente_visto_en = NOW()
                WHERE url_hash = %s
                """,
                (estatus, clave),
            )
            resumen["actualizadas"] += cursor.rowcount

        cursor.execute(
            """
            UPDATE convocatorias
            SET estatus_fuente = NULL,
                estatus_fuente_visto_en = NULL
            WHERE fuente_id = %s
              AND estatus_fuente IS NOT NULL
              AND NOT (url_hash = ANY(%s))
            """,
            (fuente_id, list(por_hash)),
        )
        resumen["sin_estatus"] = cursor.rowcount

        # Cerrada por una fecha que ya pasó, pero la fuente dice abierta:
        # la fecha se leyó mal. Se borra y vuelve a la cola como recién
        # llegada (updated_at = created_at) para que el siguiente ciclo la
        # enriquezca y valide de nuevo; se publica solo si encuentra una
        # fecha de cierre vigente.
        cursor.execute(
            """
            UPDATE convocatorias
            SET estado = 'PENDIENTE_REVISION',
                fecha_cierre = NULL,
                updated_at = created_at
            WHERE estado = 'CERRADA'
              AND origen = 'SCRAPING'
              AND estatus_fuente = ANY(%s)
              AND url_hash = ANY(%s)
              AND (fecha_cierre IS NULL OR fecha_cierre < CURRENT_DATE)
            RETURNING id
            """,
            (list(ESTATUS_ABIERTOS), list(por_hash)),
        )
        resumen["reabiertas"] = [fila[0] for fila in cursor.fetchall()]

    conexion.commit()
    return resumen
