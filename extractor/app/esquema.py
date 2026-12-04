"""
¿Existe una columna? Para que el extractor siga funcionando si la web
todavía no ha corrido una migración nueva (se pregunta una vez por
proceso).
"""

from __future__ import annotations

_COLUMNAS: dict[tuple[str, str], bool] = {}


def tiene_columna(conexion, tabla: str, columna: str) -> bool:
    clave = (tabla, columna)

    if clave not in _COLUMNAS:
        cursor = conexion.cursor()
        cursor.execute(
            """
            SELECT EXISTS (
                SELECT 1 FROM information_schema.columns
                WHERE table_schema = current_schema()
                  AND table_name = %s
                  AND column_name = %s
            )
            """,
            (tabla, columna),
        )
        _COLUMNAS[clave] = bool(cursor.fetchone()[0])
        cursor.close()

    return _COLUMNAS[clave]
