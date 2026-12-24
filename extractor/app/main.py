import contextlib
import io
import json
import os
import shutil
import subprocess
import sys
import threading
from pathlib import Path

import psycopg
from dotenv import load_dotenv
from fastapi import FastAPI, HTTPException

from app.interruptor_motor import motor_activo
from pydantic import BaseModel, Field


BASE_DIR = Path(__file__).resolve().parent.parent

load_dotenv(BASE_DIR / ".env")


# La carga inicial 2025-2026 ya NO arranca sola al levantar la API: es
# opcional y el administrador la lanza (o la omite) desde el Dashboard.
app = FastAPI(
    title="Motor de Extracción ITSVA",
    version="0.3.0",
    description=(
        "Servicio de extracción y procesamiento "
        "de convocatorias"
    ),
)


# API pública de consulta (solo lectura, con token): app/api_consulta.py.
# Las demás rutas de este archivo controlan el motor: solo Laravel las
# llama desde el mismo servidor. app/acceso_interno.py rechaza cualquier
# petición de control que no venga directo de 127.0.0.1 (o que pase por
# Nginx) y, si está configurado, exige EXTRACTOR_TOKEN_INTERNO.
from app.acceso_interno import SoloControlLocal  # noqa: E402
from app.api_consulta import router as router_consulta  # noqa: E402

app.add_middleware(SoloControlLocal)
app.include_router(router_consulta)


# Errores de validación en español: el panel muestra este texto tal cual
# (antes llegaba el mensaje en inglés de Pydantic, p. ej. «Input should be
# a valid dictionary or object to extract fields from»).
from fastapi.exceptions import RequestValidationError  # noqa: E402
from fastapi.responses import JSONResponse  # noqa: E402

MENSAJES_VALIDACION = {
    "missing": "falta el dato",
    "model_attributes_type": "se esperaba un objeto con datos",
    "dict_type": "se esperaba un objeto con datos",
    "json_invalid": "el JSON no es válido",
    "int_type": "debe ser un número entero",
    "int_parsing": "debe ser un número entero",
    "bool_type": "debe ser verdadero o falso",
    "bool_parsing": "debe ser verdadero o falso",
    "string_type": "debe ser texto",
    "list_type": "debe ser una lista",
    "greater_than": "es demasiado pequeño",
    "greater_than_equal": "es demasiado pequeño",
    "less_than": "es demasiado grande",
    "less_than_equal": "es demasiado grande",
    "too_short": "tiene muy pocos elementos",
    "too_long": "tiene demasiados elementos",
    "string_too_short": "es demasiado corto",
    "string_too_long": "es demasiado largo",
    "url_parsing": "no es una dirección web válida",
    "url_scheme": "la dirección debe empezar con http:// o https://",
    "enum": "no es una opción permitida",
    "literal_error": "no es una opción permitida",
}


@app.exception_handler(RequestValidationError)
async def validacion_en_espanol(_request, error: RequestValidationError):
    partes = []

    for detalle in error.errors():
        campo = ".".join(str(p) for p in detalle.get("loc", ()) if p not in ("body", "query", "path"))
        mensaje = MENSAJES_VALIDACION.get(detalle.get("type"), "el dato no es válido")
        partes.append(f"{campo}: {mensaje}" if campo else mensaje)

    return JSONResponse(
        status_code=422,
        content={"detail": "Los datos enviados al motor no son válidos (" + "; ".join(partes) + ")."},
    )


class EjecutarFuenteRequest(BaseModel):
    fuente_id: int = Field(
        gt=0,
        description="ID de fuentes.id",
    )

    limite: int = Field(
        default=5,
        ge=1,
        le=50,
    )

    guardar: bool = True


def conectar():
    return psycopg.connect(
        host=os.getenv(
            "DB_HOST",
            "127.0.0.1",
        ),
        port=int(
            os.getenv(
                "DB_PORT",
                "5432",
            )
        ),
        dbname=os.environ[
            "DB_DATABASE"
        ],
        user=os.environ[
            "DB_USERNAME"
        ],
        password=os.environ[
            "DB_PASSWORD"
        ],
        connect_timeout=5,
    )


def obtener_fuente(fuente_id: int):
    with conectar() as conexion:
        with conexion.cursor() as cursor:
            cursor.execute(
                """
                SELECT
                    id,
                    nombre,
                    url_base,
                    activa,
                    requiere_javascript
                FROM fuentes
                WHERE id = %s
                LIMIT 1
                """,
                (fuente_id,),
            )

            fila = cursor.fetchone()

    if not fila:
        return None

    return {
        "id": fila[0],
        "nombre": fila[1],
        "url_base": fila[2],
        "activa": fila[3],
        "requiere_javascript": fila[4],
    }


MINUTOS_MAX_EJECUCION = 60


def liberar_ejecuciones_vencidas(cursor) -> int:
    """
    Si el extractor muere (reinicio de WSL, de la API o
    del equipo), su ejecución queda en INICIADO/EJECUTANDO
    y bloquearía todas las siguientes con 409. Las que
    superan MINUTOS_MAX_EJECUCION se marcan FALLIDO y se
    registran en bitacora_errores.
    """

    cursor.execute(
        """
        UPDATE ejecuciones_scraping
        SET
            fecha_fin = NOW(),
            estado = 'FALLIDO',
            total_errores = total_errores + 1,
            updated_at = NOW()
        WHERE estado IN (
            'INICIADO',
            'EJECUTANDO'
        )
          AND fecha_inicio < NOW()
              - make_interval(mins => %s)
        RETURNING id
        """,
        (MINUTOS_MAX_EJECUCION,),
    )

    vencidas = [
        fila[0]
        for fila in cursor.fetchall()
    ]

    if not vencidas:
        return 0

    cursor.execute(
        """
        UPDATE ejecucion_fuentes
        SET
            fecha_fin = NOW(),
            estado = 'ERROR',
            errores = errores + 1,
            updated_at = NOW()
        WHERE ejecucion_scraping_id = ANY(%s)
          AND estado IN (
              'PENDIENTE',
              'EJECUTANDO'
          )
        """,
        (vencidas,),
    )

    cursor.execute(
        """
        INSERT INTO bitacora_errores (
            ejecucion_scraping_id,
            fuente_id,
            tipo_error,
            codigo_error,
            mensaje,
            resuelto,
            created_at,
            updated_at
        )
        SELECT
            es.id,
            ef.fuente_id,
            'EJECUCION',
            'EJECUCION_ABANDONADA',
            %s,
            false,
            NOW() AT TIME ZONE 'UTC',
            NOW() AT TIME ZONE 'UTC'
        FROM ejecuciones_scraping es
        LEFT JOIN ejecucion_fuentes ef
            ON ef.ejecucion_scraping_id = es.id
        WHERE es.id = ANY(%s)
        """,
        (
            "La ejecución no terminó en "
            f"{MINUTOS_MAX_EJECUCION} minutos; "
            "se marcó FALLIDO para liberar "
            "la reserva. Suele pasar cuando el equipo "
            "se suspende o se apaga a media ejecución.",
            vencidas,
        ),
    )

    return len(vencidas)


def reservar_ejecucion(fuente_id: int):
    """
    Reserva una ejecución dentro de una transacción.

    pg_advisory_xact_lock serializa los intentos de
    arranque. Si llegan dos peticiones al mismo tiempo,
    la segunda esperará y después encontrará la primera
    ejecución en INICIADO.
    """

    with conectar() as conexion:
        with conexion.transaction():
            with conexion.cursor() as cursor:

                cursor.execute(
                    """
                    SELECT pg_advisory_xact_lock(
                        9262026
                    )
                    """
                )

                liberar_ejecuciones_vencidas(
                    cursor
                )

                cursor.execute(
                    """
                    SELECT id
                    FROM ejecuciones_scraping
                    WHERE estado IN (
                        'INICIADO',
                        'EJECUTANDO'
                    )
                    ORDER BY id DESC
                    LIMIT 1
                    """
                )

                activa = cursor.fetchone()

                if activa:
                    return None

                cursor.execute(
                    """
                    INSERT INTO ejecuciones_scraping (
                        fecha_inicio,
                        estado,
                        total_fuentes,
                        fuentes_exitosas,
                        fuentes_fallidas,
                        total_encontradas,
                        nuevas_convocatorias,
                        convocatorias_actualizadas,
                        duplicados_detectados,
                        total_errores,
                        created_at,
                        updated_at
                    )
                    VALUES (
                        NOW(),
                        'INICIADO',
                        1,
                        0,
                        0,
                        0,
                        0,
                        0,
                        0,
                        0,
                        NOW(),
                        NOW()
                    )
                    RETURNING id
                    """
                )

                ejecucion_id = (
                    cursor.fetchone()[0]
                )

                cursor.execute(
                    """
                    INSERT INTO ejecucion_fuentes (
                        ejecucion_scraping_id,
                        fuente_id,
                        fecha_inicio,
                        estado,
                        registros_encontrados,
                        registros_nuevos,
                        registros_actualizados,
                        duplicados,
                        errores,
                        created_at,
                        updated_at
                    )
                    VALUES (
                        %s,
                        %s,
                        NOW(),
                        'PENDIENTE',
                        0,
                        0,
                        0,
                        0,
                        0,
                        NOW(),
                        NOW()
                    )
                    RETURNING id
                    """,
                    (
                        ejecucion_id,
                        fuente_id,
                    ),
                )

                ejecucion_fuente_id = (
                    cursor.fetchone()[0]
                )

                return (
                    ejecucion_id,
                    ejecucion_fuente_id,
                )


def marcar_fallo_arranque(
    ejecucion_id: int,
    ejecucion_fuente_id: int,
    fuente: dict,
    mensaje: str,
):
    with conectar() as conexion:
        with conexion.cursor() as cursor:

            cursor.execute(
                """
                UPDATE ejecuciones_scraping
                SET
                    fecha_fin = NOW(),
                    estado = 'FALLIDO',
                    fuentes_fallidas = 1,
                    total_errores = 1,
                    updated_at = NOW()
                WHERE id = %s
                """,
                (ejecucion_id,),
            )

            cursor.execute(
                """
                UPDATE ejecucion_fuentes
                SET
                    fecha_fin = NOW(),
                    estado = 'ERROR',
                    errores = 1,
                    updated_at = NOW()
                WHERE id = %s
                """,
                (ejecucion_fuente_id,),
            )

            cursor.execute(
                """
                INSERT INTO bitacora_errores (
                    ejecucion_scraping_id,
                    ejecucion_fuente_id,
                    fuente_id,
                    tipo_error,
                    codigo_error,
                    mensaje,
                    url,
                    resuelto,
                    created_at,
                    updated_at
                )
                VALUES (
                    %s,
                    %s,
                    %s,
                    'ARRANQUE',
                    'FASTAPI_POPEN',
                    %s,
                    %s,
                    false,
                    NOW() AT TIME ZONE 'UTC',
                    NOW() AT TIME ZONE 'UTC'
                )
                """,
                (
                    ejecucion_id,
                    ejecucion_fuente_id,
                    fuente["id"],
                    mensaje,
                    fuente["url_base"],
                ),
            )


class AnalizarUrlRequest(BaseModel):
    url: str = Field(
        min_length=10,
        max_length=2048,
        description="Enlace de la convocatoria a analizar",
    )


# Un análisis a la vez: descarga la página y sus PDF (bajo consumo).
_ANALISIS_EN_CURSO = threading.Lock()


def _registrar_en_bitacora(tipo: str, mensaje: str, url: str | None = None) -> None:
    """La bitácora nunca debe convertir un error en otro."""
    try:
        from app.bitacora import registrar_incidencia

        with conectar() as conexion:
            registrar_incidencia(conexion, tipo=tipo, mensaje=mensaje, url=url)
            conexion.commit()
    except Exception:  # noqa: BLE001
        pass


class AnalizarArchivoRequest(BaseModel):
    nombre: str = Field(default="convocatoria", max_length=255)
    # PDF o imagen en base64 (hasta 15 MB del archivo original).
    contenido_base64: str = Field(min_length=8, max_length=21_000_000)


@app.post("/convocatorias/analizar-archivo")
def analizar_archivo_endpoint(datos: AnalizarArchivoRequest):
    """
    «Subir convocatoria desde un archivo» (PDF o imagen): lee el texto,
    lo analiza como el motor y aplica el validador, sin guardar nada.
    """

    import base64
    import binascii

    from app.importar_desde_archivo import ArchivoInvalido, analizar_archivo

    if not motor_activo():
        raise HTTPException(
            status_code=409,
            detail="El motor de extracción está apagado. Usa la subida manual o pide a un administrador que lo encienda.",
        )

    try:
        contenido = base64.b64decode(datos.contenido_base64, validate=True)
    except (binascii.Error, ValueError):
        raise HTTPException(status_code=422, detail="El archivo no llegó completo.")

    if not _ANALISIS_EN_CURSO.acquire(blocking=False):
        raise HTTPException(status_code=429, detail="Hay otro análisis en curso. Intenta de nuevo en un momento.")

    try:
        with contextlib.redirect_stdout(io.StringIO()):
            return analizar_archivo(contenido, datos.nombre)

    except ArchivoInvalido as error:
        raise HTTPException(status_code=422, detail=str(error))

    except psycopg.Error:
        raise HTTPException(status_code=503, detail="No se pudo consultar PostgreSQL.")

    except Exception as error:
        _registrar_en_bitacora("API", f"Analizar archivo «{datos.nombre}»: {type(error).__name__}: {error}")
        raise HTTPException(status_code=502, detail=f"No se pudo leer la convocatoria del archivo: {type(error).__name__}.")

    finally:
        _ANALISIS_EN_CURSO.release()


@app.post("/convocatorias/analizar-url")
def analizar_url_endpoint(
    datos: AnalizarUrlRequest,
):
    """
    «Subir convocatoria desde un enlace»: extrae y valida sin guardar
    nada; la web muestra el resultado y el usuario decide si publica.
    """

    from app.importar_desde_url import EnlaceInvalido, analizar_url

    if not motor_activo():
        raise HTTPException(
            status_code=409,
            detail=(
                "El motor de extracción está apagado. "
                "Usa la subida manual o pide a un administrador que lo encienda."
            ),
        )

    if not _ANALISIS_EN_CURSO.acquire(blocking=False):
        raise HTTPException(
            status_code=429,
            detail="Hay otro enlace en análisis. Intenta de nuevo en un momento.",
        )

    try:
        # El enriquecimiento imprime su avance; aquí no hace falta.
        with contextlib.redirect_stdout(io.StringIO()):
            return analizar_url(datos.url)

    except EnlaceInvalido as error:
        raise HTTPException(status_code=422, detail=str(error))

    except psycopg.Error:
        raise HTTPException(status_code=503, detail="No se pudo consultar PostgreSQL.")

    except Exception as error:
        _registrar_en_bitacora("API", f"Analizar enlace: {type(error).__name__}: {error}", url=datos.url)
        raise HTTPException(
            status_code=502,
            detail=f"No se pudo extraer la convocatoria: {type(error).__name__}.",
        )

    finally:
        _ANALISIS_EN_CURSO.release()


@app.post(
    "/descubrimientos/{descubrimiento_id}/procesar",
    status_code=202,
)
def procesar_descubrimiento_ahora(descubrimiento_id: int):
    """
    «Extraer ahora» del panel: procesa un descubrimiento sin esperar al
    ciclo (mismo proceso y umbrales). Corre en segundo plano; el panel ve
    el avance en el estado del descubrimiento.
    """

    from app.procesar_descubrimiento_ahora import SALIDA_OK, SALIDA_NO_PROCESABLE, comprobar

    try:
        conexion = conectar()

        try:
            codigo, motivo = comprobar(descubrimiento_id, conexion)
        finally:
            conexion.close()

    except psycopg.Error:
        raise HTTPException(status_code=503, detail="No se pudo consultar PostgreSQL.")

    if codigo != SALIDA_OK:
        raise HTTPException(
            status_code=404 if codigo == SALIDA_NO_PROCESABLE and "no existe" in (motivo or "") else 409,
            detail=motivo,
        )

    try:
        proceso = subprocess.Popen(
            [sys.executable, "-m", "app.procesar_descubrimiento_ahora", "--id", str(descubrimiento_id)],
            cwd=BASE_DIR,
            stdout=None,
            stderr=None,
            start_new_session=True,
        )

    except OSError as error:
        _registrar_en_bitacora("API", f"Extraer ahora (descubrimiento {descubrimiento_id}): {error}")
        raise HTTPException(status_code=500, detail="No se pudo iniciar el extractor.")

    return {
        "status": "accepted",
        "message": "La extracción empezó; puede tardar unos minutos.",
        "descubrimiento_id": descubrimiento_id,
        "process_id": proceso.pid,
    }


class CargaInicialRequest(BaseModel):
    # None = todas las fuentes activas.
    fuentes: list[int] | None = Field(default=None, max_length=200)
    noticias: bool = True
    # None = 2025 y 2026.
    anios: list[int] | None = Field(default=None, max_length=2)


def lanzar_carga_inicial_si_falta(
    forzar: bool = False,
    fuentes: list[int] | None = None,
    noticias: bool = True,
    anios: list[int] | None = None,
) -> int | None:
    """Lanza app.carga_inicial en segundo plano (un proceso aparte, de baja prioridad). Devuelve el PID."""
    from app.carga_inicial import pendiente

    if not forzar and not pendiente():
        return None

    if not motor_activo():
        return None

    registro = open(BASE_DIR / "carga_inicial.log", "ab")
    comando = [sys.executable, "-m", "app.carga_inicial"] + (["--forzar"] if forzar else [])
    if fuentes is not None:
        comando += ["--fuentes", ",".join(str(int(f)) for f in fuentes)]
    if not noticias:
        comando.append("--sin-noticias")
    if anios:
        comando += ["--anios", ",".join(str(int(a)) for a in anios)]
    # Prioridad baja: si el servidor está ocupado, la web va primero.
    if shutil.which("nice"):
        comando = ["nice", "-n", "10"] + comando

    proceso = subprocess.Popen(
        comando,
        cwd=BASE_DIR,
        stdout=registro,
        stderr=subprocess.STDOUT,
        start_new_session=True,
    )
    registro.close()

    return proceso.pid


@app.get("/carga-inicial")
def estado_carga_inicial():
    """¿Ya se hizo la carga inicial 2025-2026? ¿Está corriendo?"""
    from app.carga_inicial import estado

    try:
        return estado()
    except psycopg.Error:
        raise HTTPException(status_code=503, detail="No se pudo consultar PostgreSQL.")


@app.post("/carga-inicial", status_code=202)
def iniciar_carga_inicial(forzar: bool = False, datos: CargaInicialRequest | None = None):
    """Lanza la carga inicial (o la repite con forzar=true) en segundo plano."""
    from app.carga_inicial import estado

    actual = estado()

    if actual["en_curso"]:
        raise HTTPException(status_code=409, detail="La carga inicial ya está en curso.")

    if actual["completada"] and not forzar:
        raise HTTPException(status_code=409, detail="La carga inicial ya se hizo.")

    if not motor_activo():
        raise HTTPException(status_code=409, detail="El motor está apagado.")

    exigir_base_actualizada()

    datos = datos or CargaInicialRequest()

    if datos.fuentes is not None and not datos.fuentes and not datos.noticias:
        raise HTTPException(status_code=422, detail="Elige al menos una fuente o las noticias.")

    from app.carga_inicial import ANIOS_DISPONIBLES

    if datos.anios is not None and (not datos.anios or any(a not in ANIOS_DISPONIBLES for a in datos.anios)):
        raise HTTPException(status_code=422, detail="Elige 2025, 2026 o los dos años.")

    pid = lanzar_carga_inicial_si_falta(
        forzar=True, fuentes=datos.fuentes, noticias=datos.noticias, anios=datos.anios
    )

    return {"status": "accepted", "message": "La carga inicial empezó en segundo plano.", "process_id": pid}


# =========================================================
# CICLO COMPLETO DESDE EL PANEL («Ejecutar ciclo»)
# =========================================================

def ciclo_en_curso() -> bool:
    """¿Algún ciclo (el del temporizador o uno manual) tiene el candado?"""
    from app.ejecutar_ciclo_automatico import LOCK_ID

    conexion = conectar()
    try:
        with conexion.cursor() as cursor:
            cursor.execute("SELECT pg_try_advisory_lock(%s)", (LOCK_ID,))
            libre = bool(cursor.fetchone()[0])
            if libre:
                cursor.execute("SELECT pg_advisory_unlock(%s)", (LOCK_ID,))
        conexion.commit()
    finally:
        conexion.close()

    return not libre


def leer_json(ruta: Path) -> dict | None:
    try:
        datos = json.loads(ruta.read_text(encoding="utf-8"))
    except (OSError, ValueError):
        return None
    return datos if isinstance(datos, dict) else None


def resumen_ciclo(datos: dict | None) -> dict | None:
    """Lo que el panel muestra del último ciclo (sin la salida completa)."""
    if not datos:
        return None

    def valor(fase: str, clave: str) -> int:
        bloque = datos.get(fase)
        return int(bloque.get(clave) or 0) if isinstance(bloque, dict) else 0

    return {
        "estado": datos.get("estado"),
        "origen": datos.get("origen", "AUTOMATICO"),
        "inicio": datos.get("inicio"),
        "fin": datos.get("fin"),
        "mensaje": datos.get("mensaje"),
        "suspendido_minutos": datos.get("suspendido_minutos", 0),
        # El descubridor deja su resumen en su propio archivo.
        "descubiertos_nuevos": int(
            ((leer_json(BASE_DIR / "descubrimiento_vista_previa.json") or {}).get("resumen") or {}).get("nuevos") or 0
        ),
        "evaluados": valor("evaluacion", "evaluados"),
        "aprobados": valor("evaluacion", "aprobados"),
        "publicados": valor("publicacion", "publicados") + valor("revalidacion", "publicadas"),
        "fuentes_consultadas": valor("fuentes", "consultadas"),
        "fuentes_con_error": valor("fuentes", "errores"),
    }


@app.get("/ciclo/estado")
def estado_ciclo():
    try:
        en_curso = ciclo_en_curso()
    except psycopg.Error:
        raise HTTPException(status_code=503, detail="No se pudo consultar PostgreSQL.")

    return {
        "en_curso": en_curso,
        "avance": leer_json(BASE_DIR / "ciclo_en_curso.json") if en_curso else None,
        "ultimo": resumen_ciclo(leer_json(BASE_DIR / "ciclo_automatico_ultimo.json")),
    }


class EjecutarCicloRequest(BaseModel):
    # Noticias por consulta de búsqueda y descubrimientos que se publican.
    cantidad_google: int = Field(default=10, ge=1, le=30)
    max_publicaciones: int = Field(default=10, ge=1, le=20)


@app.post("/ciclo/ejecutar", status_code=202)
def ejecutar_ciclo_completo(datos: EjecutarCicloRequest | None = None):
    """
    Lanza el ciclo completo en segundo plano: búsqueda en internet,
    evaluación, publicación, TODAS las fuentes oficiales (sin esperar su
    frecuencia), seguimiento y revalidación.
    """
    if not motor_activo():
        raise HTTPException(
            status_code=409,
            detail="El motor de extracción está apagado. Enciéndelo desde el panel de administración.",
        )

    exigir_base_actualizada()

    try:
        if ciclo_en_curso():
            raise HTTPException(status_code=409, detail="Ya hay un ciclo en ejecución. Espera a que termine.")
    except psycopg.Error:
        raise HTTPException(status_code=503, detail="No se pudo consultar PostgreSQL.")

    datos = datos or EjecutarCicloRequest()

    comando = [
        sys.executable, "-m", "app.ejecutar_ciclo_automatico",
        "--cantidad-google", str(datos.cantidad_google),
        "--max-dominios", "5",
        "--max-publicaciones", str(datos.max_publicaciones),
        "--forzar-fuentes",
        "--origen", "MANUAL",
    ]
    # Prioridad baja: si el servidor está ocupado, la web va primero.
    if shutil.which("nice"):
        comando = ["nice", "-n", "10"] + comando

    registro = open(BASE_DIR / "ciclo_manual.log", "ab")
    try:
        proceso = subprocess.Popen(
            comando,
            cwd=BASE_DIR,
            stdout=registro,
            stderr=subprocess.STDOUT,
            start_new_session=True,
        )
    except OSError as error:
        raise HTTPException(status_code=500, detail=f"No se pudo iniciar el ciclo: {error}")
    finally:
        registro.close()

    return {
        "status": "accepted",
        "message": "El ciclo completo empezó en segundo plano.",
        "process_id": proceso.pid,
    }


def revisar_base() -> str | None:
    """Mensaje si la base no tiene las migraciones que esta versión necesita."""
    from app.esquema import faltantes, mensaje_desactualizada

    try:
        conexion = psycopg.connect(
            host=os.getenv("DB_HOST", "127.0.0.1"),
            port=int(os.getenv("DB_PORT", "5432")),
            dbname=os.environ["DB_DATABASE"],
            user=os.environ["DB_USERNAME"],
            password=os.environ["DB_PASSWORD"],
            connect_timeout=5,
        )
    except (psycopg.Error, KeyError):
        return None  # sin base no se puede saber; /db-check lo diagnostica

    try:
        lista = faltantes(conexion)
    finally:
        conexion.close()

    return mensaje_desactualizada(lista) if lista else None


def exigir_base_actualizada() -> None:
    mensaje = revisar_base()
    if mensaje:
        raise HTTPException(status_code=409, detail=mensaje)


@app.get("/health")
def health():
    aviso = revisar_base()
    respuesta = {
        "status": "ok",
        "service": "motor-extraccion-itsva",
        "version": "0.3.0",
        "base_actualizada": aviso is None,
    }
    if aviso:
        respuesta["aviso"] = aviso
    return respuesta


@app.get("/db-check")
def db_check():
    try:
        with conectar() as conexion:
            with conexion.cursor() as cursor:
                cursor.execute("SELECT 1")
                cursor.fetchone()

        return {
            "status": "ok",
            "postgresql": "connected",
        }

    except (
        psycopg.Error,
        KeyError,
        ValueError,
    ):
        raise HTTPException(
            status_code=503,
            detail=(
                "No se pudo establecer la "
                "conexión con PostgreSQL"
            ),
        )


@app.post(
    "/scraping/ejecutar",
    status_code=202,
)
def ejecutar_scraping(
    datos: EjecutarFuenteRequest,
):
    if not motor_activo():
        raise HTTPException(
            status_code=409,
            detail=(
                "El motor de extracción está apagado. "
                "Enciéndelo desde el panel de administración."
            ),
        )

    exigir_base_actualizada()

    try:
        fuente = obtener_fuente(
            datos.fuente_id
        )

    except psycopg.Error:
        raise HTTPException(
            status_code=503,
            detail=(
                "No se pudo consultar PostgreSQL."
            ),
        )

    if not fuente:
        raise HTTPException(
            status_code=404,
            detail="La fuente no existe.",
        )

    if not fuente["activa"]:
        raise HTTPException(
            status_code=409,
            detail=(
                "La fuente seleccionada "
                "está inactiva."
            ),
        )

    if fuente["requiere_javascript"]:
        raise HTTPException(
            status_code=409,
            detail=(
                "La fuente requiere JavaScript "
                "y todavía no tiene un motor "
                "compatible configurado."
            ),
        )

    try:
        reserva = reservar_ejecucion(
            fuente["id"]
        )

    except psycopg.Error:
        raise HTTPException(
            status_code=503,
            detail=(
                "No se pudo reservar la ejecución."
            ),
        )

    if reserva is None:
        raise HTTPException(
            status_code=409,
            detail=(
                "Ya existe una ejecución "
                "de scraping activa."
            ),
        )

    (
        ejecucion_id,
        ejecucion_fuente_id,
    ) = reserva

    comando = [
        sys.executable,
        "-m",
        "app.ejecutar_fuente",

        "--fuente-id",
        str(fuente["id"]),

        "--ejecucion-id",
        str(ejecucion_id),

        "--ejecucion-fuente-id",
        str(ejecucion_fuente_id),

        "--limite",
        str(datos.limite),
    ]

    if datos.guardar:
        comando.append(
            "--guardar"
        )

    try:
        proceso = subprocess.Popen(
            comando,
            cwd=BASE_DIR,
            stdout=None,
            stderr=None,
            start_new_session=True,
        )

    except OSError as error:
        mensaje = (
            "No se pudo iniciar el extractor: "
            f"{error}"
        )

        marcar_fallo_arranque(
            ejecucion_id=
                ejecucion_id,

            ejecucion_fuente_id=
                ejecucion_fuente_id,

            fuente=fuente,

            mensaje=mensaje,
        )

        raise HTTPException(
            status_code=500,
            detail=mensaje,
        )

    return {
        "status": "accepted",
        "message": (
            "La ejecución del extractor "
            "fue iniciada."
        ),
        "ejecucion_id":
            ejecucion_id,

        "ejecucion_fuente_id":
            ejecucion_fuente_id,

        "fuente": {
            "id": fuente["id"],
            "nombre": fuente["nombre"],
        },
        "limite": datos.limite,
        "guardar": datos.guardar,
        "process_id": proceso.pid,
    }
