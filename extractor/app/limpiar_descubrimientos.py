"""
Borra los descubrimientos que no sirven, pasados unos días.

Petición del 15-dic-2026: Descubrimiento se llenaba de enlaces descartados
o con puntaje 0 (noticias, secciones de un sitio). Cada ciclo borra los que
cumplen las dos condiciones:

    - están DESCARTADO, o su evaluación dio 0 / 100;
    - se descubrieron hace más de DIAS_BORRADO días (6 por omisión; se
      cambia con la variable DESCUBRIMIENTOS_DIAS_BORRADO del .env).

Nunca se borra uno que generó una convocatoria ni uno que el motor está
procesando. Su url_hash queda en descubrimientos_borrados para que el
buscador no lo vuelva a agregar en el siguiente ciclo.

Uso manual (desde extractor/):
    ./.venv/bin/python -m app.limpiar_descubrimientos            # solo muestra
    ./.venv/bin/python -m app.limpiar_descubrimientos --aplicar  # borra
"""

from __future__ import annotations

import argparse
import os

from app.descubrimiento.guardar_descubrimientos import conectar

DIAS_BORRADO = 6

# Estados que nunca se borran: el motor trabaja con ellos o ya dieron una
# convocatoria.
ESTADOS_PROTEGIDOS = ("NUEVO", "APROBADO", "EN_PROCESO", "REVISION_FINAL", "PROCESADO", "ERROR_TEMPORAL")

_CONDICION = """
    convocatoria_id IS NULL
    AND estado <> ALL(%(protegidos)s)
    AND (estado = 'DESCARTADO' OR evaluacion_score = 0)
    AND COALESCE(descubierto_en, created_at) < NOW() - make_interval(days => %(dias)s)
"""


def dias_borrado() -> int:
    try:
        return max(1, int(os.getenv("DESCUBRIMIENTOS_DIAS_BORRADO", DIAS_BORRADO)))
    except ValueError:
        return DIAS_BORRADO


def tabla_borrados_existe(cursor) -> bool:
    cursor.execute("SELECT to_regclass('public.descubrimientos_borrados') IS NOT NULL")
    return bool(cursor.fetchone()[0])


def borrar_descartados(dias: int | None = None, aplicar: bool = True, conexion=None) -> list[dict]:
    """Borra (o solo lista, si aplicar=False) y devuelve los afectados."""
    dias = dias or dias_borrado()
    parametros = {"protegidos": list(ESTADOS_PROTEGIDOS), "dias": dias}
    propia = conexion is None
    conexion = conexion or conectar()

    try:
        cursor = conexion.cursor()

        if not aplicar:
            cursor.execute(
                f"SELECT id, url_hash, titulo, estado, evaluacion_score FROM descubrimientos_web WHERE {_CONDICION} ORDER BY id",
                parametros,
            )
        else:
            cursor.execute(
                f"DELETE FROM descubrimientos_web WHERE {_CONDICION} "
                "RETURNING id, url_hash, titulo, estado, evaluacion_score",
                parametros,
            )

        filas = [
            {"id": f[0], "url_hash": f[1], "titulo": f[2], "estado": f[3], "puntaje": f[4]}
            for f in cursor.fetchall()
        ]

        if aplicar and filas and tabla_borrados_existe(cursor):
            for fila in filas:
                cursor.execute(
                    """
                    INSERT INTO descubrimientos_borrados (url_hash, titulo, motivo, borrado_en)
                    VALUES (%s, %s, %s, NOW())
                    ON CONFLICT (url_hash) DO UPDATE SET borrado_en = NOW()
                    """,
                    (
                        fila["url_hash"],
                        fila["titulo"],
                        "descartado" if fila["estado"] == "DESCARTADO" else "puntaje 0",
                    ),
                )

        if aplicar:
            conexion.commit()
        else:
            conexion.rollback()

        return filas
    finally:
        if propia:
            conexion.close()


def main() -> None:
    parser = argparse.ArgumentParser(description="Borra descubrimientos descartados o con puntaje 0.")
    parser.add_argument("--aplicar", action="store_true")
    parser.add_argument("--dias", type=int, default=None)
    args = parser.parse_args()

    filas = borrar_descartados(args.dias, aplicar=args.aplicar)

    for fila in filas:
        print(f"{fila['id']:>6} {fila['estado']:<12} {fila['puntaje'] if fila['puntaje'] is not None else '-':>4}  {(fila['titulo'] or '')[:80]}")

    print()
    print(f"{len(filas)} descubrimientos {'borrados' if args.aplicar else 'se borrarían (usa --aplicar)'}.")


if __name__ == "__main__":
    main()
