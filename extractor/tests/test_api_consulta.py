"""API de consulta /api/v1: token, solo lectura y misma regla de visibilidad que la web."""

import os
import unittest
import warnings
from contextlib import contextmanager
from unittest import mock

with warnings.catch_warnings():
    warnings.simplefilter("ignore")
    from fastapi.testclient import TestClient

from app import api_consulta, main, reglas_visibilidad


class CursorFalso:
    def __init__(self, filas):
        self.filas = list(filas)
        self.consultas = []

    def __enter__(self):
        return self

    def __exit__(self, *_):
        return False

    def execute(self, sql, parametros=None):
        self.consultas.append((sql, parametros))

    def fetchone(self):
        return self.filas.pop(0) if self.filas else None

    def fetchall(self):
        return self.filas.pop(0) if self.filas else []


class ConexionFalsa:
    def __init__(self, cursor):
        self._cursor = cursor

    def cursor(self):
        return self._cursor


class ApiConsultaTest(unittest.TestCase):
    TOKEN = "token-de-prueba-123"

    def setUp(self):
        self.cliente = TestClient(main.app, client=("203.0.113.7", 50000))  # como si viniera de fuera
        parche = mock.patch.dict(os.environ, {"API_CONSULTA_TOKEN": self.TOKEN})
        parche.start()
        self.addCleanup(parche.stop)

    def con_datos(self, *filas):
        cursor = CursorFalso(filas)

        @contextmanager
        def falsa():
            yield ConexionFalsa(cursor)

        parche = mock.patch.object(api_consulta, "conexion_lectura", falsa)
        parche.start()
        self.addCleanup(parche.stop)
        return cursor

    def get(self, ruta, token=TOKEN):
        encabezados = {"Authorization": f"Bearer {token}"} if token else {}
        return self.cliente.get(ruta, headers=encabezados)

    def test_sin_token_o_con_token_malo_responde_401(self):
        self.con_datos()
        self.assertEqual(self.get("/api/v1/categorias", token=None).status_code, 401)
        self.assertEqual(self.get("/api/v1/categorias", token="otro").status_code, 401)

    def test_sin_token_configurado_la_api_esta_apagada(self):
        with mock.patch.dict(os.environ, {"API_CONSULTA_TOKEN": ""}):
            self.assertEqual(self.get("/api/v1/categorias").status_code, 503)

    def test_lista_vigentes_con_la_regla_de_la_web_y_paginacion(self):
        cursor = self.con_datos({"total": 3}, [{"id": 7, "titulo": "Beca", "fecha_cierre": None}])

        respuesta = self.get("/api/v1/convocatorias?por_pagina=2&pagina=2")

        self.assertEqual(respuesta.status_code, 200)
        cuerpo = respuesta.json()
        self.assertEqual((cuerpo["total"], cuerpo["paginas"], cuerpo["pagina"]), (3, 2, 2))
        self.assertEqual(cuerpo["datos"][0]["id"], 7)
        sql, parametros = cursor.consultas[1]
        self.assertIn(reglas_visibilidad.visible("c"), sql)
        self.assertEqual(parametros[-2:], [2, 2])  # LIMIT 2 OFFSET 2

    def test_historial_y_filtros(self):
        cursor = self.con_datos({"total": 0}, [])
        self.get("/api/v1/convocatorias?estado=historial&categoria_id=3&organismo_id=4")
        sql, parametros = cursor.consultas[0]
        self.assertIn(reglas_visibilidad.en_historial("c"), sql)
        self.assertEqual(parametros, [3, 4])

    def test_por_pagina_tiene_tope(self):
        self.con_datos()
        self.assertEqual(self.get("/api/v1/convocatorias?por_pagina=500").status_code, 422)
        self.assertEqual(self.get("/api/v1/convocatorias?estado=pendientes").status_code, 422)

    def test_busqueda_sin_acentos_como_la_web(self):
        sql, parametros = api_consulta.filtro_busqueda("Innovación  50%")
        self.assertIn("to_tsquery('spanish'", sql)
        self.assertEqual(parametros[0], "innovacion:* & 50:*")
        self.assertEqual(parametros[1], "%innovacion  50\\%%")

    def test_detalle_inexistente_o_no_publicada_es_404(self):
        cursor = self.con_datos(None)
        self.assertEqual(self.get("/api/v1/convocatorias/99").status_code, 404)
        self.assertIn(reglas_visibilidad.publicada("c"), cursor.consultas[0][0])

    def test_detalle_no_expone_la_ruta_interna_de_los_archivos(self):
        self.con_datos(
            {"id": 5, "titulo": "X", "vigente": True},
            [{"titulo": "Carta", "descripcion": None, "obligatorio": True, "tipo_requisito": None}],
            [{"nombre": "Bases.pdf", "tipo_archivo": "PDF", "mime_type": "application/pdf", "url_archivo": "https://x/b.pdf"}],
        )
        cuerpo = self.get("/api/v1/convocatorias/5").json()
        self.assertEqual(cuerpo["requisitos"][0]["titulo"], "Carta")
        self.assertNotIn("ruta_archivo", cuerpo["archivos"][0])


if __name__ == "__main__":
    unittest.main()
