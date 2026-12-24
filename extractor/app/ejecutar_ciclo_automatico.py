from __future__ import annotations

import argparse
import json
import os
import queue
import signal
import subprocess
import sys
import threading
import time

from datetime import datetime, timedelta
from pathlib import Path

from app.bitacora import registrar_incidencias_del_ciclo
from app.descubrimiento.guardar_descubrimientos import (
    conectar,
)

from app.evaluar_descubrimientos import (
    evaluar_descubrimientos,
)

from app.publicar_descubrimientos import (
    procesar_aprobados,
    revalidar_pendientes,
)

from app.programas_anuales import (
    revisar_programas,
)

from app.seguimiento_convocatorias import (
    seguir_convocatorias,
)

from app.interruptor_motor import (
    motor_activo,
)

from app.mantenimiento import (
    ejecutar_mantenimiento,
)


BASE_DIR = (
    Path(__file__)
    .resolve()
    .parent
    .parent
)

LOCK_ID = 9262028

# systemd corta el ciclo a los 3600 s (TimeoutStartSec en
# extractor/systemd/convocatorias-itsva.service); 5 min de margen.
SEGUNDOS_MAX_CICLO = 3600 - 300


from app.avance_ciclo import (  # noqa: E402
    ARCHIVO_EN_CURSO,
    avance_paso,
    borrar_avance,
    marcar_avance,
)


def adquirir_lock(
    conexion,
) -> bool:
    cursor = conexion.cursor()

    cursor.execute(
        """
        SELECT pg_try_advisory_lock(%s)
        """,
        (
            LOCK_ID,
        ),
    )

    adquirido = bool(
        cursor.fetchone()[0]
    )

    cursor.close()

    return adquirido


def liberar_lock(
    conexion,
) -> None:
    try:
        cursor = conexion.cursor()

        cursor.execute(
            """
            SELECT pg_advisory_unlock(%s)
            """,
            (
                LOCK_ID,
            ),
        )

        cursor.close()
        conexion.commit()

    except Exception:
        pass


def detener_arbol_proceso(
    proceso: subprocess.Popen,
    *,
    espera_terminate: int = 10,
) -> None:
    """
    Detiene el proceso y también sus procesos
    hijos cuando se ejecuta en Linux/WSL.
    """

    if proceso.poll() is not None:
        return

    try:
        os.killpg(
            proceso.pid,
            signal.SIGTERM,
        )

    except (
        ProcessLookupError,
        PermissionError,
    ):
        try:
            proceso.terminate()
        except Exception:
            return

    try:
        proceso.wait(
            timeout=espera_terminate
        )
        return

    except subprocess.TimeoutExpired:
        pass

    try:
        os.killpg(
            proceso.pid,
            signal.SIGKILL,
        )

    except (
        ProcessLookupError,
        PermissionError,
    ):
        try:
            proceso.kill()
        except Exception:
            pass

    try:
        proceso.wait(
            timeout=5
        )
    except Exception:
        pass


def ejecutar_proceso_stream(
    comando: list[str],
    *,
    timeout_segundos: int,
) -> dict:
    """
    Ejecuta un subproceso mostrando su salida
    en tiempo real, pero con timeout de tiempo
    de pared real.

    El timeout sigue corriendo aunque el hijo
    deje de producir stdout.
    """

    lineas: list[str] = []

    proceso = subprocess.Popen(
        comando,
        cwd=str(
            BASE_DIR
        ),
        stdout=subprocess.PIPE,
        stderr=subprocess.STDOUT,
        text=True,
        bufsize=1,
        start_new_session=True,
    )

    assert proceso.stdout is not None

    cola: queue.Queue = (
        queue.Queue()
    )

    def leer_stdout() -> None:
        try:
            for linea in proceso.stdout:
                cola.put(
                    (
                        "LINEA",
                        linea,
                    )
                )

        finally:
            cola.put(
                (
                    "FIN",
                    None,
                )
            )

    lector = threading.Thread(
        target=leer_stdout,
        daemon=True,
    )

    lector.start()

    inicio = time.monotonic()
    stdout_terminado = False

    try:
        while True:
            transcurrido = (
                time.monotonic()
                - inicio
            )

            if (
                transcurrido
                >= timeout_segundos
            ):
                detener_arbol_proceso(
                    proceso
                )

                lector.join(
                    timeout=2
                )

                return {
                    "ok": False,
                    "codigo": None,
                    "error": "TIMEOUT",
                    "salida": "".join(
                        lineas
                    )[-30000:],
                    "duracion_segundos":
                        round(
                            transcurrido,
                            2,
                        ),
                }

            try:
                tipo, valor = cola.get(
                    timeout=0.5
                )

            except queue.Empty:
                # No hay salida nueva. El bucle
                # continúa para comprobar el
                # deadline global.
                continue

            if tipo == "FIN":
                stdout_terminado = True

            elif tipo == "LINEA":
                linea = str(
                    valor
                )

                print(
                    linea,
                    end="",
                    flush=True,
                )

                lineas.append(
                    linea
                )

                if len(
                    lineas
                ) > 3000:
                    lineas = lineas[
                        -2000:
                    ]

            if (
                stdout_terminado
                and proceso.poll()
                    is not None
            ):
                break

        codigo = proceso.wait(
            timeout=5
        )

    except KeyboardInterrupt:
        detener_arbol_proceso(
            proceso
        )

        print()
        print(
            "Subproceso interrumpido "
            "por el usuario."
        )

        raise

    duracion = (
        time.monotonic()
        - inicio
    )

    salida = "".join(
        lineas
    )

    return {
        "ok":
            codigo == 0,

        "codigo":
            codigo,

        "error":
            (
                None
                if codigo == 0
                else (
                    "RETURN_CODE_"
                    + str(
                        codigo
                    )
                )
            ),

        "salida":
            salida[-30000:],

        "duracion_segundos":
            round(
                duracion,
                2,
            ),
    }


# Noticias de Google News que el descubridor abre por ciclo para buscar el
# enlace oficial. Eran 10. Medido el 14-dic-2026 con 25: se abrieron 20
# (las demás no eran candidatas), 5 candidatos en vez de 2, 49 s en vez de
# 42 s y ~60 MB de memoria. Se cambia con --max-noticias.
MAX_NOTICIAS = 25


def ejecutar_descubridor(
    cantidad_google: int,
    max_dominios: int,
    max_noticias: int = MAX_NOTICIAS,
) -> dict:
    comando = [
        sys.executable,
        "-m",
        "app.ejecutar_descubrimiento",

        "--cantidad-google",
        str(
            cantidad_google
        ),

        "--max-dominios",
        str(
            max_dominios
        ),

        "--max-noticias",
        str(
            max_noticias
        ),

        "--guardar",
    ]

    print()
    print(
        "Comando descubridor:"
    )
    print(
        " ".join(
            comando
        )
    )
    print()

    # 15 minutos máximos de tiempo real.
    # No depende de que stdout siga enviando
    # líneas.
    return ejecutar_proceso_stream(
        comando,
        timeout_segundos=900,
    )


# Tiempo mínimo que debe quedar del ciclo para empezar una fuente.
SEGUNDOS_MIN_FUENTE = 420

# Convocatorias NUEVAS por fuente y corrida (las ya registradas se saltan sin
# contar). Secuencial y con 2 s entre peticiones: unos 2-3 minutos por fuente
# aun en el peor caso.
LIMITE_FUENTES = 30



def fuentes_pendientes(conexion, solo: list[int] | None = None, forzar: bool = False) -> list[dict]:
    """
    Fuentes oficiales activas, configuradas a mano, que ya cumplieron
    su frecuencia (frecuencia_scraping en minutos; 1440 si no tiene).
    Se omiten las que requieren JavaScript (bajo consumo, sin
    navegador) y las creadas automáticamente al publicar descubrimientos.
    Con `solo`, únicamente esas fuentes (carga inicial con selección).
    Con `forzar` (botón «Ejecutar ciclo» del panel), todas las fuentes
    aunque no haya pasado su frecuencia.
    """

    with conexion.cursor() as cursor:
        cursor.execute(
            """
            SELECT id, nombre, url_base, selector_config,
                   huella_listado, huella_lectura_completa_en
            FROM fuentes
            WHERE activa = TRUE
              AND COALESCE(requiere_javascript, FALSE) = FALSE
              -- Las fuentes que crea el motor al publicar un descubrimiento
              -- solo registran el origen; no son listados que raspar.
              AND COALESCE(selector_config->>'creada_automaticamente', 'false') <> 'true'
              -- Los programas anuales (FAM) los revisa app/programas_anuales.py.
              AND selector_config->>'programa_anual' IS NULL
              AND (%(solo)s::bigint[] IS NULL OR id = ANY(%(solo)s::bigint[]))
              AND (
                  %(forzar)s
                  OR ultima_ejecucion IS NULL
                  OR ultima_ejecucion
                      < NOW() - make_interval(mins => COALESCE(frecuencia_scraping, 1440))
              )
            ORDER BY ultima_ejecucion NULLS FIRST, id
            """,
            {"solo": solo, "forzar": forzar},
        )

        return [
            {
                "id": fila[0],
                "nombre": fila[1],
                "url_base": fila[2],
                "selector_config": fila[3] if isinstance(fila[3], dict) else None,
                "huella": fila[4],
                "lectura_completa_en": fila[5],
            }
            for fila in cursor.fetchall()
        ]


def listado_sin_cambios(fuente: dict) -> str | None:
    """
    Calcula la huella del listado (app/huella_fuente.py). Devuelve la
    huella nueva, o None si coincide con la de la última lectura completa
    y esa lectura tiene menos de DIAS_LECTURA_COMPLETA días: no hay nada
    nuevo que leer.
    """
    from app.huella_fuente import DIAS_LECTURA_COMPLETA, calcular_huella

    huella = calcular_huella(fuente["url_base"], fuente["selector_config"])

    if (
        huella
        and huella == fuente["huella"]
        and fuente["lectura_completa_en"] is not None
        and fuente["lectura_completa_en"]
            > datetime.now(fuente["lectura_completa_en"].tzinfo) - timedelta(days=DIAS_LECTURA_COMPLETA)
    ):
        return None

    return huella or ""


def anotar_fuente(fuente_id: int, *, huella: str | None, completa: bool) -> None:
    """Sin cambios: solo cuenta como revisada. Completa: guarda la huella."""
    conexion = conectar()
    try:
        with conexion.cursor() as cursor:
            if completa:
                cursor.execute(
                    """
                    UPDATE fuentes
                    SET huella_listado = %s,
                        huella_lectura_completa_en = NOW()
                    WHERE id = %s
                    """,
                    (huella or None, fuente_id),
                )
            else:
                cursor.execute(
                    "UPDATE fuentes SET ultima_ejecucion = NOW() WHERE id = %s",
                    (fuente_id,),
                )
        conexion.commit()
    finally:
        conexion.close()


def ejecutar_fuentes_oficiales(
    *,
    terminar_antes_de: float,
    limite: int = LIMITE_FUENTES,
    solo_fuentes: list[int] | None = None,
    forzar: bool = False,
) -> dict:
    """
    Extrae las convocatorias de las fuentes oficiales configuradas.
    Lo nuevo entra como PENDIENTE_REVISION (sin duplicados por
    url_hash) y la fase de revalidación decide si se publica.
    """

    conexion = conectar()

    try:
        fuentes = fuentes_pendientes(conexion, solo_fuentes, forzar)
    finally:
        conexion.close()

    resultado = {
        "consultadas": 0,
        "errores": 0,
        "pospuestas": 0,
        "omitidas_por_frecuencia": 0,
        "sin_cambios": 0,
        "resultados": [],
    }

    if not fuentes:
        print("Ninguna fuente cumple su frecuencia todavía.")

    for numero, fuente in enumerate(fuentes, start=1):
        avance_paso(numero, len(fuentes), f"Leyendo {fuente['nombre']}")

        restante = terminar_antes_de - time.monotonic()

        if restante < SEGUNDOS_MIN_FUENTE:
            resultado["pospuestas"] += 1
            print("Pospuesta por tiempo:", fuente["nombre"])
            continue

        print()
        print("Fuente:", fuente["nombre"], f"(id {fuente['id']})")

        huella = listado_sin_cambios(fuente)
        # Forzado: se lee completa aunque su listado no haya cambiado.
        if huella is None and forzar:
            huella = fuente["huella"] or ""
        if huella is None:
            anotar_fuente(fuente["id"], huella=None, completa=False)
            resultado["sin_cambios"] += 1
            print("Sin cambios en su listado desde la última lectura: se omite.")
            continue

        ejecucion = ejecutar_proceso_stream(
            [
                sys.executable,
                "-m",
                "app.ejecutar_fuente",
                "--fuente-id",
                str(fuente["id"]),
                "--limite",
                str(limite),
                "--guardar",
            ],
            timeout_segundos=int(min(600, restante - 60)),
        )

        resultado["consultadas"] += 1

        if not ejecucion["ok"]:
            resultado["errores"] += 1
        else:
            anotar_fuente(fuente["id"], huella=huella, completa=True)

        resultado["resultados"].append({
            "fuente_id": fuente["id"],
            "nombre": fuente["nombre"],
            "ok": ejecucion["ok"],
            "error": ejecucion["error"],
            "duracion_segundos": ejecucion["duracion_segundos"],
        })

    return resultado


def ejecutar_ciclo(
    *,
    cantidad_google: int,
    max_dominios: int,
    max_publicaciones: int,
    limite_fuentes: int = LIMITE_FUENTES,
    max_revalidaciones: int | None = None,
    solo_fuentes: list[int] | None = None,
    con_descubrimiento: bool = True,
    max_noticias: int = MAX_NOTICIAS,
    forzar_fuentes: bool = False,
    origen: str = "AUTOMATICO",
) -> dict:
    terminar_antes_de = (
        time.monotonic()
        + SEGUNDOS_MAX_CICLO
    )

    # Reloj de pared contra reloj monótono: si la laptop o WSL se
    # suspenden, el monótono se detiene y el de pared no. La diferencia
    # es el tiempo que el ciclo estuvo congelado.
    inicio_pared = time.time()
    inicio_monotonico = time.monotonic()

    # El administrador puede apagar el buscador y el motor desde la web.
    if not motor_activo():
        ahora = datetime.now().astimezone().isoformat()
        resultado = {
            "estado": "APAGADO",
            "inicio": ahora,
            "fin": ahora,
            "mensaje": "El motor está apagado desde el panel de administración.",
        }

        (BASE_DIR / "ciclo_automatico_ultimo.json").write_text(
            json.dumps(resultado, ensure_ascii=False, indent=2),
            encoding="utf-8",
        )

        print("Motor apagado desde el panel de administración: no se ejecuta el ciclo.")

        return resultado

    # ¿La base tiene las migraciones que esta versión necesita? Si no, se
    # avisa con la solución en lugar de fallar a media ejecución.
    from app.esquema import BaseDesactualizada, verificar_esquema

    try:
        conexion_esquema = conectar()
        try:
            verificar_esquema(conexion_esquema)
        finally:
            conexion_esquema.close()
    except BaseDesactualizada as error:
        ahora = datetime.now().astimezone().isoformat()
        resultado = {"estado": "FALLIDO", "inicio": ahora, "fin": ahora, "mensaje": str(error)}
        (BASE_DIR / "ciclo_automatico_ultimo.json").write_text(
            json.dumps(resultado, ensure_ascii=False, indent=2),
            encoding="utf-8",
        )
        print("ERROR:", error, file=sys.stderr)
        return resultado

    conexion_lock = conectar()

    if not adquirir_lock(
        conexion_lock
    ):
        conexion_lock.close()

        return {
            "estado":
                "YA_EN_EJECUCION",

            "mensaje":
                "Ya existe otro ciclo "
                "automático activo.",
        }

    inicio = (
        datetime.now()
        .astimezone()
    )

    borrar_avance()
    marcar_avance(0, "Preparando", inicio=inicio.isoformat(), origen=origen, fuentes_forzadas=forzar_fuentes)

    try:
        print()
        print(
            "=" * 70
        )
        print(
            "CICLO AUTOMÁTICO ITSVA"
        )
        print(
            "=" * 70
        )

        # Limpieza: descubrimientos descartados o con puntaje 0 de hace
        # más de unos días (app/limpiar_descubrimientos.py).
        try:
            from app.limpiar_descubrimientos import borrar_descartados, dias_borrado

            borrados = borrar_descartados()
            print(f"Limpieza: {len(borrados)} descubrimientos descartados o con puntaje 0 de hace más de {dias_borrado()} días borrados.")
        except Exception as error:
            print(f"Limpieza de descubrimientos omitida: {type(error).__name__}: {error}")

        # =====================================================
        # 1. DESCUBRIR
        # =====================================================

        print()
        marcar_avance(1, "Descubrimiento en internet")
        print(
            "FASE 1/6: DESCUBRIMIENTO"
        )

        # La carga inicial puede pedir solo fuentes oficiales: sin
        # búsqueda de noticias ni evaluación de dominios nuevos.
        if con_descubrimiento:
            descubrimiento = ejecutar_descubridor(cantidad_google, max_dominios, max_noticias)
        else:
            print("Omitido (la carga inicial pidió solo fuentes oficiales).")
            descubrimiento = {"ok": True, "codigo": 0, "error": None, "salida": "", "duracion_segundos": 0, "omitido": True}

        print(
            "Descubridor:",
            (
                "OK"
                if descubrimiento[
                    "ok"
                ]
                else "ERROR"
            ),
        )

        # =====================================================
        # 2. EVALUAR
        # =====================================================

        print()
        marcar_avance(2, "Evaluación")
        print(
            "FASE 2/6: "
            "EVALUACIÓN AUTOMÁTICA"
        )

        evaluacion = (
            evaluar_descubrimientos(
                aplicar=True
            )
        )

        print(
            "Evaluados:",
            evaluacion[
                "evaluados"
            ],
        )

        print(
            "Aprobados:",
            evaluacion[
                "aprobados"
            ],
        )

        print(
            "Revisión:",
            evaluacion[
                "revision"
            ],
        )

        print(
            "Descartados:",
            evaluacion[
                "descartados"
            ],
        )

        # =====================================================
        # 3. EXTRAER / VALIDAR / PUBLICAR
        # =====================================================

        print()
        marcar_avance(3, "Extracción y publicación")
        print(
            "FASE 3/6: "
            "EXTRACCIÓN Y PUBLICACIÓN"
        )

        publicacion = (
            procesar_aprobados(
                limite=
                    max_publicaciones,
                terminar_antes_de=
                    terminar_antes_de,
            )
        )

        print(
            "Publicados:",
            publicacion[
                "publicados"
            ],
        )

        print(
            "Revisión final:",
            publicacion[
                "revision_final"
            ],
        )

        print(
            "Temporales:",
            publicacion.get(
                "temporales",
                0,
            ),
        )

        print(
            "Errores:",
            publicacion[
                "errores"
            ],
        )

        print(
            "Pospuestos por tiempo:",
            publicacion.get(
                "pospuestos",
                0,
            ),
        )

        # =====================================================
        # 4. FUENTES OFICIALES CONFIGURADAS
        # =====================================================

        print()
        marcar_avance(4, "Fuentes oficiales")
        print(
            "FASE 4/6: "
            "FUENTES OFICIALES"
        )

        fuentes = ejecutar_fuentes_oficiales(
            terminar_antes_de=
                terminar_antes_de,
            limite=limite_fuentes,
            solo_fuentes=solo_fuentes,
            forzar=forzar_fuentes,
        )

        print("Fuentes consultadas:", fuentes["consultadas"])
        print("Errores:", fuentes["errores"])
        print("Pospuestas por tiempo:", fuentes["pospuestas"])
        print("Sin cambios en su listado (omitidas):", fuentes.get("sin_cambios", 0))

        # Programas anuales por etapas (FAM): una vez al día.
        try:
            programas = revisar_programas()
        except Exception as error:
            programas = {"revisados": 0, "ejercicios": [], "errores": [{"error": str(error)[:300]}], "omitido": False}

        print("Programas anuales:", "omitidos (revisados hoy)" if programas["omitido"] else
              f"{programas['revisados']} revisados, {len(programas['ejercicios'])} ejercicios, {len(programas['errores'])} errores")

        # =====================================================
        # 5. SEGUIMIENTO DE CONVOCATORIAS PUBLICADAS
        # =====================================================

        print()
        marcar_avance(5, "Seguimiento de publicadas")
        print(
            "FASE 5/6: "
            "SEGUIMIENTO DE PUBLICADAS"
        )

        seguimiento = seguir_convocatorias(
            terminar_antes_de=
                terminar_antes_de,
        )

        print("Revisadas:", seguimiento["revisadas"])
        print("Con cambios (se avisó):", seguimiento["con_cambios"])
        print("Primera consulta:", seguimiento["iniciales"])
        print("Errores:", seguimiento["errores"])

        # =====================================================
        # 6. REVALIDAR CONVOCATORIAS PENDIENTES
        # =====================================================

        print()
        marcar_avance(6, "Revalidación de pendientes")
        print(
            "FASE 6/6: "
            "REVALIDACIÓN DE PENDIENTES"
        )

        revalidacion = revalidar_pendientes(
            **(
                {"limite": max_revalidaciones}
                if max_revalidaciones
                else {}
            ),
            terminar_antes_de=
                terminar_antes_de,
        )

        for etiqueta, clave in (
            ("Pendientes vencidas cerradas:", "cerradas_vencidas"),
            ("Revisadas:", "revisadas"),
            ("Publicadas:", "publicadas"),
            ("Siguen pendientes:", "siguen_pendientes"),
            ("Errores:", "errores"),
        ):
            print(
                etiqueta,
                revalidacion[clave],
            )

        # Mantenimiento ligero (nunca tumba el ciclo).
        mantenimiento = ejecutar_mantenimiento()

        print()
        print(
            "Mantenimiento:",
            mantenimiento,
        )

        fin = (
            datetime.now()
            .astimezone()
        )

        advertencias = (
            not descubrimiento[
                "ok"
            ]
            or publicacion[
                "errores"
            ] > 0
            or revalidacion[
                "errores"
            ] > 0
            or fuentes["errores"] > 0
            or len(programas["errores"]) > 0
            or seguimiento["errores"] > 0
        )

        suspendido_segundos = max(
            0,
            round(
                (time.time() - inicio_pared)
                - (time.monotonic() - inicio_monotonico)
            ),
        )

        resultado = {
            "estado":
                (
                    "COMPLETADO_CON_ADVERTENCIAS"
                    if advertencias
                    else "COMPLETADO"
                ),

            "origen":
                origen,

            "fuentes_forzadas":
                forzar_fuentes,

            # Más de 5 min congelado: el equipo se suspendió a media
            # ejecución (no es un fallo del motor).
            "suspendido_minutos":
                (
                    round(suspendido_segundos / 60)
                    if suspendido_segundos > 300
                    else 0
                ),

            "inicio":
                inicio.isoformat(),

            "fin":
                fin.isoformat(),

            "descubrimiento":
                descubrimiento,

            "evaluacion":
                evaluacion,

            "publicacion":
                publicacion,

            "fuentes":
                fuentes,

            "programas":
                programas,

            "seguimiento":
                seguimiento,

            "mantenimiento":
                mantenimiento,

            "revalidacion":
                revalidacion,
        }

        # Cada error de cada fase queda en la bitácora del administrador
        # (antes solo en este reporte).
        resultado["bitacora"] = registrar_incidencias_del_ciclo(resultado)

        archivo = (
            BASE_DIR
            / "ciclo_automatico_ultimo.json"
        )

        archivo.write_text(
            json.dumps(
                resultado,
                ensure_ascii=False,
                indent=2,
                default=str,
            ),
            encoding="utf-8",
        )

        print()
        print(
            "=" * 70
        )
        print(
            "CICLO TERMINADO"
        )
        print(
            "=" * 70
        )
        print(
            "Estado:",
            resultado[
                "estado"
            ],
        )
        print(
            "Reporte:",
            archivo,
        )

        if resultado["suspendido_minutos"]:
            print(
                "Aviso: el equipo estuvo suspendido unos "
                f"{resultado['suspendido_minutos']} minutos durante el ciclo."
            )

        return resultado

    finally:
        borrar_avance()

        liberar_lock(
            conexion_lock
        )

        conexion_lock.close()


def main() -> None:
    parser = argparse.ArgumentParser(
        description=(
            "Ejecuta el ciclo automático "
            "de convocatorias ITSVA."
        )
    )

    parser.add_argument(
        "--cantidad-google",
        type=int,
        default=6,
    )

    parser.add_argument(
        "--max-dominios",
        type=int,
        default=5,
    )

    parser.add_argument(
        "--max-publicaciones",
        type=int,
        default=5,
    )

    # Carga inicial: más convocatorias por fuente y más pendientes
    # validadas en un solo ciclo.
    parser.add_argument(
        "--limite-fuentes",
        type=int,
        default=LIMITE_FUENTES,
    )

    parser.add_argument(
        "--max-revalidaciones",
        type=int,
        default=None,
    )

    # Carga inicial con selección (app/carga_inicial.py corre cada ronda
    # como proceso aparte y lee el resultado de --resultado-json).
    parser.add_argument(
        "--max-noticias",
        type=int,
        default=MAX_NOTICIAS,
        help="Noticias de Google News que se abren por ciclo (1-60).",
    )

    parser.add_argument("--solo-fuentes", default=None, help="Ids separados por coma.")
    parser.add_argument("--sin-descubrimiento", action="store_true")
    parser.add_argument(
        "--forzar-fuentes",
        action="store_true",
        help="Lee todas las fuentes aunque no haya pasado su frecuencia (botón del panel).",
    )
    parser.add_argument("--origen", default="AUTOMATICO", choices=["AUTOMATICO", "MANUAL"])
    parser.add_argument("--resultado-json", default=None)

    args = parser.parse_args()

    solo_fuentes = None
    if args.solo_fuentes is not None:
        solo_fuentes = sorted({int(x) for x in args.solo_fuentes.split(",") if x.strip()})

    resultado = ejecutar_ciclo(
        solo_fuentes=solo_fuentes,
        con_descubrimiento=not args.sin_descubrimiento,
        forzar_fuentes=args.forzar_fuentes,
        origen=args.origen,

        cantidad_google=max(
            1,
            min(
                args.cantidad_google,
                30,
            ),
        ),

        max_dominios=max(
            1,
            min(
                args.max_dominios,
                20,
            ),
        ),

        max_publicaciones=max(
            1,
            min(
                args.max_publicaciones,
                20,
            ),
        ),

        limite_fuentes=max(1, min(args.limite_fuentes, 50)),

        max_noticias=max(1, min(args.max_noticias, 60)),

        max_revalidaciones=(
            max(1, min(args.max_revalidaciones, 30))
            if args.max_revalidaciones
            else None
        ),
    )

    if args.resultado_json:
        Path(args.resultado_json).write_text(
            json.dumps({"estado": resultado.get("estado")}),
            encoding="utf-8",
        )

    if (
        resultado.get(
            "estado"
        )
        == "YA_EN_EJECUCION"
    ):
        print(
            resultado[
                "mensaje"
            ]
        )

    # Con la base desactualizada el ciclo no puede trabajar: código 1 para
    # que systemd lo marque como fallido (y registrar_fallo_ciclo.py lo
    # anote en la bitácora).
    if resultado.get("estado") == "FALLIDO":
        sys.exit(1)


if __name__ == "__main__":
    main()
