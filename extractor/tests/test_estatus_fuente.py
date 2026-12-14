"""Estatus del listado oficial: protege del cierre por fecha mal leída."""

import unittest

from scrapy.http import HtmlResponse

from app.estatus_fuente import normalizar_estatus, registrar
from app.spiders.convocatorias import ConvocatoriasSpider
from app.urls import hash_url

URL_LISTADO = "https://www.tecnm.mx/?vista=Convocatorias_Tecnm"
PDF_2027 = "https://www.tecnm.mx/menu/convocatorias_tecnm/2027/Convocatoria_ICHDTI_2027.pdf"
PDF_SABATICO = "https://www.tecnm.mx/menu/convocatorias_tecnm/2027/Convocatoria_P_Sabatico_1_2027.pdf"


def bloque(titulo, pdf, estatus, clase):
    # Estructura real de www.tecnm.mx/?vista=Convocatorias_Tecnm (14-dic-2026).
    return f"""
    <div class="row justify-content-center mb-3"><div class="col-11 col-lg-12"><div class="row tz-gallery">
      <div class="col-9 col-lg-10 py-2 bg-tecnm text-white">{titulo}</div>
      <div class="col-3 col-lg-2 py-2 bg-tecnm text-white">Estatus</div></div></div>
      <div class="col-11 col-lg-12 collapse show"><div class="row tz-gallery border-bottom">
        <div class="col-9 col-lg-10"><a href="{pdf}?doc=46">Convocatoria</a></div>
        <div class="col-3 col-lg-2"><span class="{clase}"> {estatus} </span></div>
      </div></div></div>"""


LISTADO = (
    "<html><body>"
    + bloque("Proyectos de Investigación … 2027", "menu/convocatorias_tecnm/2027/Convocatoria_ICHDTI_2027.pdf", "Abierta", "text-success")
    + bloque("Periodo Sabático 1 2027", "menu/convocatorias_tecnm/2027/Convocatoria_P_Sabatico_1_2027.pdf", "Concluida", "text-danger")
    + "</body></html>"
)


def leer(conocidas=(), limite=5):
    spider = ConvocatoriasSpider(url=URL_LISTADO, limite=limite, conocidas=set(conocidas))
    respuesta = HtmlResponse(url=URL_LISTADO, body=LISTADO.encode(), encoding="utf-8")
    peticiones = list(spider.convocatorias_tecnm(respuesta))
    return spider, peticiones


class SpiderTest(unittest.TestCase):
    def test_guarda_el_estatus_de_abiertas_y_concluidas(self):
        spider, peticiones = leer()
        self.assertEqual(spider.estatus_listado, {PDF_2027: "abierta", PDF_SABATICO: "concluida"})
        self.assertEqual([p.url for p in peticiones], [PDF_2027])  # solo descarga la abierta

    def test_tambien_de_las_ya_registradas(self):
        spider, peticiones = leer(conocidas={hash_url(PDF_2027)})
        self.assertEqual(peticiones, [])
        self.assertEqual(spider.estatus_listado[PDF_2027], "abierta")

    def test_con_el_limite_lleno_sigue_leyendo_estatus(self):
        spider = ConvocatoriasSpider(url=URL_LISTADO, limite=1)
        spider.enlaces_encontrados.add(("otra-fuente", "/ya-contada"))  # límite lleno
        respuesta = HtmlResponse(url=URL_LISTADO, body=LISTADO.encode(), encoding="utf-8")
        self.assertEqual(list(spider.convocatorias_tecnm(respuesta)), [])
        self.assertEqual(len(spider.estatus_listado), 2)


class NormalizarTest(unittest.TestCase):
    def test_valores(self):
        self.assertEqual(normalizar_estatus(" Abierta "), "ABIERTA")
        self.assertEqual(normalizar_estatus("Permanente"), "PERMANENTE")
        self.assertEqual(normalizar_estatus("concluida"), "CONCLUIDA")
        self.assertIsNone(normalizar_estatus("  "))


class CursorFalso:
    def __init__(self, reabiertas=()):
        self.sentencias = []
        self.rowcount = 1
        self._reabiertas = [(i,) for i in reabiertas]

    def __enter__(self):
        return self

    def __exit__(self, *args):
        return False

    def execute(self, sql, parametros=None):
        self.sentencias.append((" ".join(sql.split()), parametros))

    def fetchall(self):
        return self._reabiertas


class ConexionFalsa:
    def __init__(self, cursor):
        self._cursor = cursor
        self.commits = 0

    def cursor(self):
        return self._cursor

    def commit(self):
        self.commits += 1


class RegistrarTest(unittest.TestCase):
    def test_sin_bloques_no_toca_la_base(self):
        cursor = CursorFalso()
        resumen = registrar(ConexionFalsa(cursor), 6, {})
        self.assertEqual(cursor.sentencias, [])
        self.assertEqual(resumen["reabiertas"], [])

    def test_guarda_estatus_y_reabre_las_abiertas_cerradas(self):
        cursor = CursorFalso(reabiertas=[436])
        conexion = ConexionFalsa(cursor)
        resumen = registrar(conexion, 6, {PDF_2027: "Abierta", PDF_SABATICO: "Concluida"})

        self.assertEqual(resumen["reabiertas"], [436])
        self.assertEqual(conexion.commits, 1)
        actualizaciones = [p for s, p in cursor.sentencias if s.startswith("UPDATE convocatorias SET estatus_fuente = %s")]
        self.assertIn(("ABIERTA", hash_url(PDF_2027)), actualizaciones)
        self.assertIn(("CONCLUIDA", hash_url(PDF_SABATICO)), actualizaciones)
        reabrir = next(s for s, _ in cursor.sentencias if "SET estado = 'PENDIENTE_REVISION'" in s)
        self.assertIn("estado = 'CERRADA'", reabrir)
        self.assertIn("fecha_cierre = NULL", reabrir)


if __name__ == "__main__":
    unittest.main()
