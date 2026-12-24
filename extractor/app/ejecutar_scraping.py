
import argparse
import json
from pathlib import Path
from datetime import date
from urllib.parse import urlparse

from scrapy.crawler import CrawlerProcess

from app.spiders.convocatorias import ConvocatoriasSpider
from app.filtrar_resultados import obtener_clasificacion
from app.filtrar_vigencia import clasificar_vigencia


BASE_DIR = Path(__file__).resolve().parent.parent

DEFAULT_URL_INICIAL = "https://www.secihti.mx/convocatorias/"

DEFAULT_FUENTE_ID = 2


def urls_registradas() -> set[str]:
    """url_hash de todas las convocatorias guardadas (cualquier estado)."""
    from app.descubrimiento.guardar_descubrimientos import conectar
    from app.urls import hash_url

    conexion = conectar()
    try:
        with conexion.cursor() as cursor:
            cursor.execute("SELECT url_hash FROM convocatorias WHERE url_hash IS NOT NULL")
            conocidas = {fila[0] for fila in cursor.fetchall()}
            # Otros enlaces de la misma convocatoria (app/duplicados.py).
            cursor.execute("SELECT url_archivo FROM convocatoria_archivos WHERE tipo_archivo = 'ENLACE'")
            return conocidas | {hash_url(fila[0]) for fila in cursor.fetchall()}
    finally:
        conexion.close()


def registrar_estatus_listado(fuente_id: int, estatus: dict[str, str]) -> None:
    from app.descubrimiento.guardar_descubrimientos import conectar
    from app.estatus_fuente import registrar

    try:
        conexion = conectar()
        try:
            resumen = registrar(conexion, fuente_id, estatus)
        finally:
            conexion.close()
    except Exception as error:  # no detiene la lectura de la fuente
        print(f"Aviso: no se guardó el estatus del listado: {type(error).__name__}: {error}")
        return

    print(f"Estatus del listado: {len(estatus)} leídos, {resumen['actualizadas']} actualizados.")
    if resumen["reabiertas"]:
        print(
            "Reabiertas porque la fuente las marca abiertas "
            f"(se vuelve a leer su fecha): {resumen['reabiertas']}"
        )


def config_de_fuente(fuente_id: int) -> dict:
    """
    Ajustes de la fuente para el spider (sin conexión, ninguno):
    - rutas: prefijos de ruta cuyas páginas son convocatorias aunque no
      cuelguen del listado ni digan «convocatoria» (COMEXUS:
      /becas_para_mexicanos/);
    - palabras: el título del enlace debe incluir alguna (gob.mx);
    - cubiertos: dominios de las demás fuentes activas; un enlace hacia
      ellos se detiene (esa fuente lo trae).
    """
    from urllib.parse import urlparse as _urlparse

    vacio = {"rutas": [], "palabras": [], "cubiertos": []}
    try:
        from app.descubrimiento.guardar_descubrimientos import conectar

        conexion = conectar()
        try:
            with conexion.cursor() as cursor:
                cursor.execute("SELECT selector_config FROM fuentes WHERE id = %s", (fuente_id,))
                fila = cursor.fetchone()
                cursor.execute("SELECT url_base FROM fuentes WHERE activa = TRUE AND id <> %s", (fuente_id,))
                otras = [f[0] for f in cursor.fetchall()]
        finally:
            conexion.close()
    except Exception:
        return vacio

    config = fila[0] if fila and isinstance(fila[0], dict) else {}

    def textos(clave):
        valor = config.get(clave)
        return [v for v in valor if isinstance(v, str) and v.strip()] if isinstance(valor, list) else []

    return {
        "rutas": [r for r in textos("rutas") if r.startswith("/")],
        "palabras": textos("palabras"),
        "cubiertos": sorted({(_urlparse(u).hostname or "").removeprefix("www.") for u in otras} - {""}),
    }


def ejecutar(
    limite,
    guardar,
    modo,
    vigencia,
    fecha_referencia,
    fuente_id,
    url_inicial,
    rutas=None,
    salida=None,
):
    if limite < 1:
        raise ValueError(
            "El límite debe ser mayor que cero."
        )

    if fuente_id < 1:
        raise ValueError(
            "El ID de la fuente debe ser mayor que cero."
        )

    url_inicial = url_inicial.strip()

    url_parseada = urlparse(url_inicial)

    if (
        url_parseada.scheme not in {"http", "https"}
        or not url_parseada.netloc
    ):
        raise ValueError(
            "La URL de la fuente debe ser HTTP o HTTPS."
        )

    if guardar and (
        modo != "todos" or vigencia != "todas"
    ):
        raise ValueError(
            "Los filtros solo están disponibles "
            "en Vista previa. No los combines "
            "con --guardar."
        )

    # Cada ejecución puede pedir su propio archivo (--salida): así una
    # extracción manual y el ciclo automático no se pisan el resultado.
    if salida:
        archivo_salida = Path(salida)
    elif guardar:
        archivo_salida = (
            BASE_DIR / "scraping_guardado.json"
        )
    else:
        archivo_salida = (
            BASE_DIR / "scraping_vista_previa.json"
        )

    configuracion = {
        "FUENTE_ID": fuente_id,
        "SOLO_LECTURA": not guardar,
        "TELNETCONSOLE_ENABLED": False,
        "LOG_LEVEL": "WARNING",

        "DOWNLOADER_MIDDLEWARES": {
            "app.middlewares.SSRFProtectionMiddleware":
                50,
        },
        "FEEDS": {
            str(archivo_salida): {
                "format": "json",
                "encoding": "utf-8",
                "indent": 2,
                "overwrite": True,
            },
        },
    }

    # Activar la escritura en PostgreSQL
    # solamente si se solicita --guardar.
    if guardar:
        configuracion["ITEM_PIPELINES"] = {
            "app.pipelines.GuardarConvocatoriasPipeline": 300,
        }

    print("=== MOTOR DE EXTRACCIÓN ITSVA ===")
    print(
        "Modo:",
        "GUARDADO" if guardar else "VISTA PREVIA",
    )
    print("Fuente ID:", fuente_id)
    print("Fuente:", url_inicial)
    print("Límite:", limite)
    print("Filtro temático:", modo)
    print("Filtro de vigencia:", vigencia)
    print("Fecha de referencia:", fecha_referencia)

    archivo_salida.unlink(
        missing_ok=True
    )

    proceso = CrawlerProcess(
        settings=configuracion
    )

    crawler = proceso.create_crawler(ConvocatoriasSpider)

    proceso.crawl(
        crawler,
        url=url_inicial,
        limite=limite,
        # Al guardar, el límite se aplica a las convocatorias nuevas.
        conocidas=urls_registradas() if guardar else None,
        **(
            config
            if (config := config_de_fuente(fuente_id)) and rutas is None
            else {**config, "rutas": rutas}
        ),
    )

    proceso.start()

    # Estatus del listado oficial («Abierta», «Concluida»…): protege del
    # cierre por fecha y reabre las que se cerraron con una fecha mal leída.
    estatus = getattr(crawler.spider, "estatus_listado", None) if crawler.spider else None
    if guardar and estatus:
        registrar_estatus_listado(fuente_id, estatus)

    if not archivo_salida.exists():
        raise RuntimeError(
            "El scraper no generó el JSON."
        )

    resultados = json.loads(
        archivo_salida.read_text(
            encoding="utf-8"
        )
    )

    categorias = {
        "todos": {
            "POSIBLE_PROYECTO",
            "REVISION_MANUAL",
            "OTRO_TIPO",
        },
        "proyectos": {
            "POSIBLE_PROYECTO",
        },
        "proyectos_revision": {
            "POSIBLE_PROYECTO",
            "REVISION_MANUAL",
        },
        "otros": {
            "OTRO_TIPO",
        },
    }

    permitidas = categorias[modo]

    seleccionadas = [
        item
        for item in resultados
        if obtener_clasificacion(item) in permitidas
    ]

    total_por_tema = len(seleccionadas)

    clasificados = []

    for item in seleccionadas:
        registro = dict(item)

        registro["vigencia"] = {
            "estado": clasificar_vigencia(
                item, fecha_referencia
            ),
            "fecha_referencia": fecha_referencia.isoformat(),
        }

        clasificados.append(registro)

    estados_permitidos = {
        "futuras": {"FECHA_FUTURA"},
        "futuras_revision": {
            "FECHA_FUTURA",
            "CIERRA_HOY",
            "SIN_FECHA_VERIFICABLE",
            "FECHA_INVALIDA",
        },
        "vencidas": {"VENCIDA"},
    }

    if vigencia == "todas":
        seleccionadas = clasificados
    else:
        seleccionadas = [
            item for item in clasificados
            if item["vigencia"]["estado"]
            in estados_permitidos[vigencia]
        ]

    if modo != "todos" or vigencia != "todas":
        archivo_filtrado = (
            BASE_DIR / "scraping_filtrado.json"
        )

        archivo_filtrado.write_text(
            json.dumps(
                seleccionadas,
                ensure_ascii=False,
                indent=2,
            ),
            encoding="utf-8",
        )

        print(
            "Archivo filtrado:",
            archivo_filtrado,
        )

    print("\n=== RESUMEN ===")
    print("Coinciden con el tema:", total_por_tema)
    print(
        "Convocatorias obtenidas:",
        len(resultados),
    )
    print(
        "Seleccionadas por el filtro:",
        len(seleccionadas),
    )

    if not resultados:
        print(
            "No se obtuvieron convocatorias. "
            "Revisa los mensajes de Scrapy."
        )
        return

    for numero, item in enumerate(
        seleccionadas,
        start=1,
    ):
        candidato = item.get(
            "fecha_cierre_candidata"
        ) or {}

        print(
            f"\n--- CONVOCATORIA {numero} ---"
        )

        print(
            "Título:",
            item.get("titulo"),
        )

        print(
            "Fecha candidata:",
            candidato.get("fecha"),
        )

        print(
            "Tipo:",
            candidato.get("tipo"),
        )

        print(
            "Vigencia:",
            item["vigencia"]["estado"],
        )
        print(
            "PDF:",
            len(item.get("documentos", [])),
        )

        print(
            "Revisión:",
            item.get("revision_db", {}).get(
                "estado"
            ),
        )

        if guardar:
            print(
                "Guardado:",
                item.get("guardado_db"),
            )

    print(
        "\nArchivo generado:",
        archivo_salida,
    )



def main():
    parser = argparse.ArgumentParser(
        description=(
            "Motor de extracción de convocatorias ITSVA"
        )
    )

    parser.add_argument(
        "--fuente-id",
        type=int,
        default=DEFAULT_FUENTE_ID,
        help=(
            "ID de la fuente registrada en PostgreSQL."
        ),
    )

    parser.add_argument(
        "--url",
        default=DEFAULT_URL_INICIAL,
        help=(
            "URL inicial que utilizará el spider."
        ),
    )

    parser.add_argument(
        "--rutas",
        nargs="*",
        default=None,
        help="Prefijos de ruta de las convocatorias (si no, los de la fuente).",
    )

    parser.add_argument(
        "--limite",
        type=int,
        default=5,
        help="Número máximo de convocatorias.",
    )

    parser.add_argument(
        "--guardar",
        action="store_true",
        help="Activar el guardado en PostgreSQL.",
    )

    parser.add_argument(
        "--modo",
        choices=[
            "todos",
            "proyectos",
            "proyectos_revision",
            "otros",
        ],
        default="todos",
        help="Filtro temático de Vista previa.",
    )

    parser.add_argument(
        "--vigencia",
        choices=[
            "todas",
            "futuras",
            "futuras_revision",
            "vencidas",
        ],
        default="todas",
    )

    parser.add_argument(
        "--fecha",
        type=date.fromisoformat,
        default=date.today(),
        help="Fecha de referencia AAAA-MM-DD.",
    )

    parser.add_argument(
        "--salida",
        default=None,
        help="Archivo JSON de salida (por omisión, el compartido de siempre).",
    )

    argumentos = parser.parse_args()


    ejecutar(
        limite=argumentos.limite,
        guardar=argumentos.guardar,
        modo=argumentos.modo,
        vigencia=argumentos.vigencia,
        fecha_referencia=argumentos.fecha,
        fuente_id=argumentos.fuente_id,
        url_inicial=argumentos.url,
        rutas=argumentos.rutas,
        salida=argumentos.salida,
    )


if __name__ == "__main__":
    main()
