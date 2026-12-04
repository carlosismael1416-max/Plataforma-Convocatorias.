"""
Carga inicial de convocatorias 2025-2026 (una sola vez).

En una instalación nueva el ciclo de cada 6 horas solo trae las 30
convocatorias más recientes por fuente y las noticias de los últimos 60
días: el historial quedaría casi vacío. La carga inicial:

1. Avisa a los administradores que empezó (notificación en la web).
2. Marca todas las fuentes activas como pendientes y corre el ciclo
   completo con límites amplios: 50 convocatorias por fuente, noticias de
   todo un año y más validaciones por ronda. Lo anterior a 2025 se omite
   (guardar_resultado_scrapy.es_anterior_al_historial).
3. Repite rondas hasta que no queden convocatorias nuevas sin validar (o
   se acabe el tiempo). Las vencidas pasan solas al historial.
4. Avisa a los administradores con los conteos y marca
   ajustes_sistema.carga_inicial_2025_2026_completada = 1.

Corre en segundo plano: la API la lanza al arrancar si la bandera no
está (app/main.py) y también se puede correr a mano:

    .venv/bin/python -m app.carga_inicial            # si falta
    .venv/bin/python -m app.carga_inicial --forzar   # aunque ya se hizo

Si el administrador apaga el motor, la carga se detiene sin marcarse
como completada y se retoma la próxima vez que arranque la API.
"""

from __future__ import annotations

import argparse
import os
import sys
import time
from datetime import datetime, timedelta, timezone
from pathlib import Path

import psycopg
from dotenv import load_dotenv

from app import reglas_visibilidad

BASE_DIR = Path(__file__).resolve().parent.parent
load_dotenv(BASE_DIR / ".env")

CLAVE_COMPLETADA = "carga_inicial_2025_2026_completada"
CLAVE_EN_CURSO = "carga_inicial_2025_2026_en_curso"

# Una carga «en curso» más vieja que esto se considera interrumpida.
HORAS_EN_CURSO_MAXIMAS = 8

MAX_RONDAS = 6
SEGUNDOS_MAXIMOS = 6 * 3600
# Si otro ciclo tiene el candado, se espera y se reintenta.
ESPERA_CANDADO = 120
INTENTOS_CANDADO = 15

# Noticias de todo un año (el ciclo normal usa 60 días).
VENTANA_GOOGLE_CARGA = "when:1y"


def conectar():
    return psycopg.connect(
        host=os.getenv("DB_HOST", "127.0.0.1"),
        port=int(os.getenv("DB_PORT", "5432")),
        dbname=os.environ["DB_DATABASE"],
        user=os.environ["DB_USERNAME"],
        password=os.environ["DB_PASSWORD"],
    )


def leer_ajuste(cursor, clave: str):
    cursor.execute("SELECT valor, updated_at FROM ajustes_sistema WHERE clave = %s", (clave,))
    return cursor.fetchone()


def guardar_ajuste(cursor, clave: str, valor: str) -> None:
    cursor.execute(
        """
        INSERT INTO ajustes_sistema (clave, valor, created_at, updated_at)
        VALUES (%s, %s, NOW(), NOW())
        ON CONFLICT (clave) DO UPDATE SET valor = EXCLUDED.valor, updated_at = NOW()
        """,
        (clave, valor),
    )


def borrar_ajuste(cursor, clave: str) -> None:
    cursor.execute("DELETE FROM ajustes_sistema WHERE clave = %s", (clave,))


def estado() -> dict:
    """{"completada", "en_curso", "iniciada_en"} para la API y el panel."""
    with conectar() as conexion, conexion.cursor() as cursor:
        completada = leer_ajuste(cursor, CLAVE_COMPLETADA)
        en_curso = leer_ajuste(cursor, CLAVE_EN_CURSO)

    vigente = bool(
        en_curso
        and en_curso[1] is not None
        and en_curso[1] > datetime.now(timezone.utc) - timedelta(hours=HORAS_EN_CURSO_MAXIMAS)
    )

    return {
        "completada": bool(completada and completada[0] == "1"),
        "en_curso": vigente,
        "iniciada_en": en_curso[1].isoformat() if vigente else None,
    }


def pendiente() -> bool:
    """¿Hay que lanzarla? (no se ha hecho y no hay otra corriendo)."""
    actual = estado()
    return not actual["completada"] and not actual["en_curso"]


def conteos(cursor) -> dict:
    cursor.execute(
        f"""
        SELECT
            COUNT(*),
            COUNT(*) FILTER (WHERE {reglas_visibilidad.visible()}),
            COUNT(*) FILTER (WHERE {reglas_visibilidad.en_historial()}),
            COUNT(*) FILTER (WHERE estado = 'PENDIENTE_REVISION')
        FROM convocatorias
        """
    )
    total, vigentes, historial, pendientes = cursor.fetchone()
    return {"total": total, "vigentes": vigentes, "historial": historial, "pendientes": pendientes}


def notificar_administradores(cursor, titulo: str, mensaje: str) -> int:
    cursor.execute(
        """
        INSERT INTO notificaciones (user_id, titulo, mensaje, tipo, leida, created_at, updated_at)
        SELECT u.id, %s, %s, 'SISTEMA', FALSE, NOW(), NOW()
        FROM users u
        JOIN roles r ON r.id = u.role_id
        WHERE r.nombre = 'ADMINISTRADOR' AND u.estado = TRUE
        """,
        (titulo, mensaje),
    )
    return cursor.rowcount


def nuevas_sin_validar(cursor) -> int:
    """Recién guardadas que la revalidación aún no completa."""
    cursor.execute(
        """
        SELECT COUNT(*) FROM convocatorias
        WHERE estado = 'PENDIENTE_REVISION'
          AND origen = 'SCRAPING'
          AND updated_at <= created_at + INTERVAL '1 minute'
        """
    )
    return cursor.fetchone()[0]


def ejecutar(forzar: bool = False) -> dict:
    from app.ejecutar_ciclo_automatico import ejecutar_ciclo
    from app.interruptor_motor import motor_activo

    with conectar() as conexion, conexion.cursor() as cursor:
        completada = leer_ajuste(cursor, CLAVE_COMPLETADA)
        if completada and completada[0] == "1" and not forzar:
            print("La carga inicial 2025-2026 ya se hizo.")
            return {"estado": "YA_COMPLETADA"}

        if estado()["en_curso"] and not forzar:
            print("Ya hay una carga inicial en curso.")
            return {"estado": "EN_CURSO"}

        if not motor_activo():
            print("El motor está apagado: no se hace la carga inicial.")
            return {"estado": "MOTOR_APAGADO"}

        guardar_ajuste(cursor, CLAVE_EN_CURSO, datetime.now().isoformat(timespec="seconds"))
        antes = conteos(cursor)
        notificar_administradores(
            cursor,
            "Empezó la carga inicial de convocatorias 2025-2026",
            "El motor está buscando en todas las fuentes activas las convocatorias de 2025 y 2026, "
            f"vigentes y cerradas. Puede tardar varias horas. Hoy hay {antes['vigentes']} vigentes "
            f"y {antes['historial']} en el historial; te avisaremos al terminar.",
        )
        # Todas las fuentes activas cuentan como pendientes de leer, y se
        # leen completas aunque su listado no haya cambiado.
        cursor.execute(
            "UPDATE fuentes SET ultima_ejecucion = NULL, huella_listado = NULL WHERE activa = TRUE"
        )
        conexion.commit()

    os.environ["VENTANA_GOOGLE"] = VENTANA_GOOGLE_CARGA
    inicio = time.monotonic()
    rondas = []
    detenida = None

    try:
        for ronda in range(1, MAX_RONDAS + 1):
            if not motor_activo():
                detenida = "el administrador apagó el motor"
                break

            print(f"\n===== Carga inicial: ronda {ronda} =====")

            resultado = None
            for _ in range(INTENTOS_CANDADO):
                resultado = ejecutar_ciclo(
                    cantidad_google=15 if ronda == 1 else 6,
                    max_dominios=10 if ronda == 1 else 5,
                    max_publicaciones=20,
                    limite_fuentes=50,
                    max_revalidaciones=30,
                )
                if resultado.get("estado") != "YA_EN_EJECUCION":
                    break
                print("Otro ciclo está corriendo; se espera.")
                time.sleep(ESPERA_CANDADO)

            rondas.append({"ronda": ronda, "estado": (resultado or {}).get("estado")})

            with conectar() as conexion, conexion.cursor() as cursor:
                faltan = nuevas_sin_validar(cursor)
                conexion.rollback()

            print(f"Nuevas sin validar: {faltan}")

            if faltan == 0 and ronda >= 2:
                break

            if time.monotonic() - inicio > SEGUNDOS_MAXIMOS:
                print("Se acabó el tiempo de la carga inicial; el ciclo normal sigue con lo que falte.")
                break

    except Exception as error:
        detenida = f"error: {error}"

    with conectar() as conexion, conexion.cursor() as cursor:
        despues = conteos(cursor)
        borrar_ajuste(cursor, CLAVE_EN_CURSO)
        minutos = round((time.monotonic() - inicio) / 60)

        if detenida:
            notificar_administradores(
                cursor,
                "La carga inicial de convocatorias se detuvo",
                f"Se detuvo porque {detenida}. Se retomará la próxima vez que arranque el motor. "
                f"Hasta ahora: {despues['total'] - antes['total']} convocatorias nuevas, "
                f"{despues['vigentes']} vigentes y {despues['historial']} en el historial.",
            )
        else:
            guardar_ajuste(cursor, CLAVE_COMPLETADA, "1")
            notificar_administradores(
                cursor,
                "Terminó la carga inicial de convocatorias 2025-2026",
                f"En {minutos} min y {len(rondas)} rondas se registraron "
                f"{despues['total'] - antes['total']} convocatorias nuevas. Ahora hay "
                f"{despues['vigentes']} vigentes y {despues['historial']} en el historial"
                + (
                    f"; {despues['pendientes']} siguen en revisión y el ciclo de cada 6 horas las completa."
                    if despues["pendientes"]
                    else "."
                ),
            )
        conexion.commit()

    resumen = {"estado": "DETENIDA" if detenida else "COMPLETADA", "antes": antes, "despues": despues, "rondas": rondas}
    print(resumen)
    return resumen


def main() -> None:
    parser = argparse.ArgumentParser(description="Carga inicial de convocatorias 2025-2026 (una sola vez).")
    parser.add_argument("--forzar", action="store_true", help="Repetirla aunque ya se haya hecho.")
    args = parser.parse_args()

    resultado = ejecutar(forzar=args.forzar)
    sys.exit(0 if resultado["estado"] in ("COMPLETADA", "YA_COMPLETADA", "EN_CURSO", "MOTOR_APAGADO") else 1)


if __name__ == "__main__":
    main()
