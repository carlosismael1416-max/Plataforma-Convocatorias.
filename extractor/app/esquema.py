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


# ---------------------------------------------------------------------
# ¿La base está al día con las migraciones de la web?
# ---------------------------------------------------------------------
#
# La web (Laravel) crea y cambia las tablas con sus migraciones; el
# extractor solo las usa. Si en una computadora se actualiza el extractor
# pero no se corre `php artisan migrate`, el motor fallaría a media
# ejecución con un error técnico (p. ej. «column huella_listado does not
# exist»). Esta revisión lo detecta al arrancar y da la solución.
#
# Al agregar una migración que el extractor necesite, suma aquí sus
# columnas o tablas.

COLUMNAS_REQUERIDAS: dict[str, tuple[str, ...]] = {
    "convocatorias": (
        "tipo", "dirigido_a", "convocatoria_padre_id",   # 2026-10
        "clasificacion_motivo", "busqueda",              # 2026_12_04_100000
        "estatus_fuente", "estatus_fuente_visto_en",     # 2026_12_14_100000
    ),
    "fuentes": ("huella_listado", "huella_lectura_completa_en"),  # 2026_12_04_100000
    "ajustes_sistema": ("clave", "valor"),
    "descubrimientos_web": ("id",),
    "convocatoria_seguimientos": ("convocatoria_id",),
}


class BaseDesactualizada(RuntimeError):
    """La base no tiene las tablas o columnas que este extractor necesita."""


def faltantes(conexion) -> list[str]:
    """«tabla.columna» (o «tabla») que faltan en la base."""
    cursor = conexion.cursor()
    try:
        cursor.execute(
            """
            SELECT table_name, column_name
            FROM information_schema.columns
            WHERE table_schema = current_schema()
              AND table_name = ANY(%s)
            """,
            (list(COLUMNAS_REQUERIDAS),),
        )
        existentes: dict[str, set[str]] = {}
        for tabla, columna in cursor.fetchall():
            existentes.setdefault(tabla, set()).add(columna)
    finally:
        cursor.close()

    resultado = []
    for tabla, columnas in COLUMNAS_REQUERIDAS.items():
        if tabla not in existentes:
            resultado.append(tabla)
            continue
        resultado += [f"{tabla}.{c}" for c in columnas if c not in existentes[tabla]]
    return resultado


def mensaje_desactualizada(lista: list[str]) -> str:
    return (
        "La base de datos no está actualizada para esta versión del extractor "
        f"(falta: {', '.join(lista)}). Corre `php artisan migrate` en la carpeta "
        "de la web (con su .env apuntando a esta misma base) y vuelve a intentarlo."
    )


def verificar_esquema(conexion) -> None:
    """Lanza BaseDesactualizada con un mensaje claro si falta algo."""
    lista = faltantes(conexion)
    if lista:
        raise BaseDesactualizada(mensaje_desactualizada(lista))
