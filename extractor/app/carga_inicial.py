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

Es OPCIONAL: no arranca sola. El administrador la lanza desde el
Dashboard (eligiendo qué fuentes leer y si incluir la búsqueda de
noticias) o la omite; en ambos casos la bandera queda en 1 y la tarjeta
desaparece. También se puede correr a mano:

    .venv/bin/python -m app.carga_inicial                    # todas las fuentes
    .venv/bin/python -m app.carga_inicial --fuentes 1,4,7    # solo esas
    .venv/bin/python -m app.carga_inicial --sin-noticias     # sin Google News
    .venv/bin/python -m app.carga_inicial --anios 2026       # solo un año
    .venv/bin/python -m app.carga_inicial --forzar           # aunque ya se hizo

Consumo: un solo proceso a la vez (el candado del ciclo impide que corra
junto al ciclo de 6 h), fuentes una tras otra y, dentro de cada fuente,
1 petición a la vez con 2 s de pausa (Scrapy, app/spiders/convocatorias.py).

Si el administrador apaga el motor o algo falla, la carga se detiene sin
marcarse como completada y la tarjeta del Dashboard vuelve a ofrecerla.
"""

from __future__ import annotations

import argparse
import json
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
# Qué pidió el administrador (ids de fuentes y si incluyó noticias).
CLAVE_SELECCION = "carga_inicial_2025_2026_seleccion"

# Una carga «en curso» más vieja que esto se considera interrumpida.
HORAS_EN_CURSO_MAXIMAS = 8

MAX_RONDAS = 6
SEGUNDOS_MAXIMOS = 6 * 3600
# Si otro ciclo tiene el candado, se espera y se reintenta.
ESPERA_CANDADO = 120
INTENTOS_CANDADO = 15

# Años que se pueden pedir; por omisión, los dos.
ANIOS_DISPONIBLES = (2025, 2026)

# Noticias de todo un año (el ciclo normal usa 60 días); si se pide 2025
# hacen falta dos años hacia atrás.
VENTANA_GOOGLE_CARGA = "when:1y"
VENTANA_GOOGLE_CON_2025 = "when:2y"


def normalizar_anios(anios) -> list[int]:
    """Años pedidos dentro de ANIOS_DISPONIBLES; vacío o None = todos."""
    elegidos = sorted({int(a) for a in (anios or []) if int(a) in ANIOS_DISPONIBLES})
    return elegidos or list(ANIOS_DISPONIBLES)


def texto_anios(anios: list[int]) -> str:
    return " y ".join(str(a) for a in anios)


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


# Tope por ronda: el ciclo ya limita cada fase; esto solo evita un proceso colgado.
SEGUNDOS_MAXIMOS_RONDA = 3 * 3600


def ronda_en_proceso_aparte(
    *,
    cantidad_google: int,
    max_dominios: int,
    max_publicaciones: int,
    limite_fuentes: int,
    max_revalidaciones: int,
    solo_fuentes: list[int] | None,
    con_descubrimiento: bool,
) -> dict:
    """
    Corre una ronda del ciclo (app.ejecutar_ciclo_automatico) como proceso
    aparte: al terminar, el sistema recupera toda su memoria y la carga
    inicial se queda en unas decenas de MB entre rondas.
    """
    import subprocess
    import tempfile

    with tempfile.TemporaryDirectory(prefix="carga_inicial_") as carpeta:
        salida = Path(carpeta) / "resultado.json"
        comando = [
            sys.executable, "-m", "app.ejecutar_ciclo_automatico",
            "--cantidad-google", str(cantidad_google),
            "--max-dominios", str(max_dominios),
            "--max-publicaciones", str(max_publicaciones),
            "--limite-fuentes", str(limite_fuentes),
            "--max-revalidaciones", str(max_revalidaciones),
            "--resultado-json", str(salida),
        ]
        if solo_fuentes is not None:
            comando += ["--solo-fuentes", ",".join(str(f) for f in solo_fuentes)]
        if not con_descubrimiento:
            comando.append("--sin-descubrimiento")

        try:
            proceso = subprocess.run(comando, cwd=BASE_DIR, timeout=SEGUNDOS_MAXIMOS_RONDA)
        except subprocess.TimeoutExpired:
            return {"estado": "TIEMPO_AGOTADO"}

        if salida.exists():
            return json.loads(salida.read_text(encoding="utf-8"))

        return {"estado": "FALLIDO", "codigo": proceso.returncode}


def ejecutar(
    forzar: bool = False,
    fuentes: list[int] | None = None,
    noticias: bool = True,
    anios: list[int] | None = None,
) -> dict:
    """
    fuentes: ids de fuentes oficiales a leer (None = todas las activas).
    noticias: incluir la búsqueda en Google News y los dominios nuevos.
    anios: años de convocatorias a traer (None = 2025 y 2026).
    """
    anios = normalizar_anios(anios)
    from app.esquema import BaseDesactualizada, verificar_esquema
    from app.interruptor_motor import motor_activo

    with conectar() as conexion:
        try:
            verificar_esquema(conexion)
        except BaseDesactualizada as error:
            print("ERROR:", error, file=sys.stderr)
            return {"estado": "BASE_DESACTUALIZADA", "mensaje": str(error)}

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
        guardar_ajuste(
            cursor,
            CLAVE_SELECCION,
            json.dumps({"fuentes": fuentes, "noticias": noticias, "anios": anios}),
        )
        antes = conteos(cursor)
        alcance = (
            "todas las fuentes activas" if fuentes is None
            else f"{len(fuentes)} fuente(s) elegida(s)" if fuentes
            else "ninguna fuente oficial"
        ) + (" y las noticias de Google" if noticias else "")
        notificar_administradores(
            cursor,
            f"Empezó la carga inicial de convocatorias {texto_anios(anios)}",
            f"El motor está buscando en {alcance} las convocatorias de {texto_anios(anios)}, "
            f"vigentes y cerradas. Puede tardar un buen rato. Hoy hay {antes['vigentes']} vigentes "
            f"y {antes['historial']} en el historial; te avisaremos al terminar.",
        )
        # Las fuentes elegidas cuentan como pendientes de leer, y se leen
        # completas aunque su listado no haya cambiado.
        cursor.execute(
            """
            UPDATE fuentes SET ultima_ejecucion = NULL, huella_listado = NULL
            WHERE activa = TRUE AND (%(solo)s::bigint[] IS NULL OR id = ANY(%(solo)s::bigint[]))
            """,
            {"solo": fuentes},
        )
        conexion.commit()

    # Las rondas corren como procesos aparte y heredan estos límites.
    os.environ["VENTANA_GOOGLE"] = VENTANA_GOOGLE_CON_2025 if 2025 in anios else VENTANA_GOOGLE_CARGA
    os.environ["ANIO_MINIMO_CONVOCATORIAS"] = str(min(anios))
    if max(anios) < max(ANIOS_DISPONIBLES):
        os.environ["ANIO_MAXIMO_CONVOCATORIAS"] = str(max(anios))
    else:
        os.environ.pop("ANIO_MAXIMO_CONVOCATORIAS", None)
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
                resultado = ronda_en_proceso_aparte(
                    cantidad_google=15 if ronda == 1 else 6,
                    max_dominios=10 if ronda == 1 else 5,
                    max_publicaciones=20,
                    limite_fuentes=50,
                    max_revalidaciones=30,
                    solo_fuentes=fuentes,
                    con_descubrimiento=noticias,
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
                f"Terminó la carga inicial de convocatorias {texto_anios(anios)}",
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
    parser.add_argument("--fuentes", default=None, help="Ids de fuentes separados por coma (por omisión, todas).")
    parser.add_argument("--sin-noticias", action="store_true", help="No buscar en Google News.")
    parser.add_argument("--anios", default=None, help="Años separados por coma: 2025, 2026 o ambos (por omisión).")
    args = parser.parse_args()

    fuentes = None
    if args.fuentes is not None:
        fuentes = sorted({int(x) for x in args.fuentes.split(",") if x.strip()})

    anios = [int(x) for x in args.anios.split(",") if x.strip()] if args.anios else None

    resultado = ejecutar(forzar=args.forzar, fuentes=fuentes, noticias=not args.sin_noticias, anios=anios)
    sys.exit(0 if resultado["estado"] in ("COMPLETADA", "YA_COMPLETADA", "EN_CURSO", "MOTOR_APAGADO") else 1)


if __name__ == "__main__":
    main()
