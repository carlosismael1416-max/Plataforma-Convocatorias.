"""El control del motor solo se atiende desde el propio servidor; /api/v1 sigue siendo pública."""

import os
import unittest
import warnings
from unittest import mock

with warnings.catch_warnings():
    warnings.simplefilter("ignore")
    from fastapi.testclient import TestClient

from app import main


class AccesoInternoTest(unittest.TestCase):
    def cliente(self, host="127.0.0.1"):
        return TestClient(main.app, client=(host, 50000))

    def entorno(self, **variables):
        parche = mock.patch.dict(os.environ, {"EXTRACTOR_TOKEN_INTERNO": "", "API_CONSULTA_TOKEN": "", **variables})
        parche.start()
        self.addCleanup(parche.stop)

    def test_desde_el_propio_servidor_se_permite(self):
        self.entorno()
        self.assertEqual(self.cliente().get("/health").status_code, 200)
        self.assertEqual(self.cliente("::1").get("/health").status_code, 200)

    def test_desde_otra_maquina_se_rechaza(self):
        self.entorno()
        respuesta = self.cliente("203.0.113.7").post("/carga-inicial")
        self.assertEqual(respuesta.status_code, 403)

    def test_lo_que_pasa_por_nginx_se_rechaza_aunque_venga_de_127(self):
        self.entorno()
        for encabezado in ("X-Forwarded-For", "X-Real-IP", "Forwarded"):
            with self.subTest(encabezado=encabezado):
                respuesta = self.cliente().get("/health", headers={encabezado: "203.0.113.7"})
                self.assertEqual(respuesta.status_code, 403)

    def test_tambien_protege_la_documentacion(self):
        self.entorno()
        self.assertEqual(self.cliente("203.0.113.7").get("/docs").status_code, 403)
        self.assertEqual(self.cliente("203.0.113.7").get("/openapi.json").status_code, 403)

    def test_con_token_interno_configurado_hay_que_mandarlo(self):
        self.entorno(EXTRACTOR_TOKEN_INTERNO="interno-123", API_CONSULTA_TOKEN="consulta-456")
        self.assertEqual(self.cliente().get("/health").status_code, 401)
        self.assertEqual(self.cliente().get("/health", headers={"X-Token-Interno": "otro"}).status_code, 401)
        self.assertEqual(self.cliente().get("/health", headers={"X-Token-Interno": "interno-123"}).status_code, 200)

    def test_el_token_de_consulta_no_abre_el_control(self):
        self.entorno(EXTRACTOR_TOKEN_INTERNO="interno-123", API_CONSULTA_TOKEN="consulta-456")
        respuesta = self.cliente().get("/health", headers={"X-Token-Interno": "consulta-456"})
        self.assertEqual(respuesta.status_code, 401)

    def test_tokens_iguales_bloquean_el_control(self):
        self.entorno(EXTRACTOR_TOKEN_INTERNO="mismo", API_CONSULTA_TOKEN="mismo")
        respuesta = self.cliente().get("/health", headers={"X-Token-Interno": "mismo"})
        self.assertEqual(respuesta.status_code, 503)

    def test_la_consulta_publica_no_pasa_por_esta_regla(self):
        # Desde fuera y vía proxy: la decide su propio token (aquí, apagada -> 503, no 403).
        self.entorno()
        respuesta = self.cliente("203.0.113.7").get("/api/v1/categorias", headers={"X-Forwarded-For": "203.0.113.7"})
        self.assertEqual(respuesta.status_code, 503)

    def test_un_truco_de_ruta_no_alcanza_el_control(self):
        self.entorno()
        respuesta = self.cliente("203.0.113.7").post("/api/v1/../carga-inicial")
        self.assertIn(respuesta.status_code, (403, 404))


if __name__ == "__main__":
    unittest.main()
