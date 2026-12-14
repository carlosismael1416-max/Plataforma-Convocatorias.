"""Mensaje claro cuando un sitio no deja leer la página al motor."""

import unittest

import requests

from app.importar_desde_url import motivo_bloqueo


def error_http(codigo, encabezados=None):
    respuesta = requests.Response()
    respuesta.status_code = codigo
    respuesta.headers.update(encabezados or {})
    return requests.HTTPError(f"{codigo} Client Error", response=respuesta)


class SitioBloqueadoTest(unittest.TestCase):
    def test_reto_de_cloudflare(self):
        # Caso real: noticias.unsam.edu.ar (14-dic-2026).
        mensaje = motivo_bloqueo(error_http(403, {"server": "cloudflare", "cf-mitigated": "challenge"}))
        self.assertIn("Cloudflare", mensaje)
        self.assertIn("navegador", mensaje)

    def test_prohibido_sin_cloudflare(self):
        self.assertIn("HTTP 403", motivo_bloqueo(error_http(403)))

    def test_demasiadas_peticiones(self):
        self.assertIn("HTTP 429", motivo_bloqueo(error_http(429)))

    def test_otros_errores_conservan_su_mensaje(self):
        self.assertIsNone(motivo_bloqueo(error_http(404)))
        self.assertIsNone(motivo_bloqueo(ValueError("sin respuesta")))


if __name__ == "__main__":
    unittest.main()
