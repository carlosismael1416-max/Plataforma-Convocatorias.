import unittest
from datetime import datetime, timedelta, timezone
from unittest import mock

from app import ejecutar_ciclo_automatico as ciclo
from app.enriquecer_convocatoria import explicar_categoria
from app.huella_fuente import enlaces_del_sitio
from app.tipo_convocatoria import clasificar_tipo


class ExplicacionClasificacionTest(unittest.TestCase):
    def test_dice_que_palabra_decidio_el_tipo_y_la_audiencia(self):
        resultado = clasificar_tipo("Hackathon estatal para estudiantes")
        self.assertEqual(resultado["tipo"], "CONCURSO")
        self.assertIn("«hackathon»", resultado["explicacion"]["tipo"])
        self.assertIn("«estudiantes»", resultado["explicacion"]["dirigido_a"])

    def test_explica_cuando_el_tipo_y_la_audiencia_son_por_omision(self):
        explicacion = clasificar_tipo("Convocatoria Ciencia Básica 2026")["explicacion"]
        self.assertIn("por omisión", explicacion["tipo"])
        self.assertIn("se supone", explicacion["dirigido_a"])

    def test_explica_por_que_no_se_publica(self):
        resultado = clasificar_tipo("Resultados de la convocatoria de becas 2026")
        self.assertEqual(resultado["tipo"], "NO_APLICA")
        self.assertIn("resultados", resultado["explicacion"]["tipo"])

    def test_explica_la_categoria(self):
        raiz, motivo = explicar_categoria(None, "FINANCIAMIENTO", "Fondo de Aportaciones Múltiples 2027")
        self.assertEqual(raiz, "infraestruct")
        self.assertIn("fondo de aportaciones multiples", motivo)
        self.assertEqual(explicar_categoria(None, "FINANCIAMIENTO"), (None, None))


class HuellaListadoTest(unittest.TestCase):
    HTML = """
        <a href="/convocatorias/beca-2026">Beca 2026</a>
        <a href="https://www.ejemplo.mx/convocatorias/reto#bases">Reto</a>
        <a href="https://otro.mx/x">Otro sitio</a>
        <a href="mailto:a@ejemplo.mx">Correo</a>
    """

    def test_solo_cuenta_enlaces_del_mismo_sitio(self):
        enlaces = enlaces_del_sitio(self.HTML, "https://ejemplo.mx/convocatorias/")
        self.assertEqual(
            enlaces,
            {
                ("https://ejemplo.mx/convocatorias/beca-2026", "Beca 2026"),
                ("https://www.ejemplo.mx/convocatorias/reto", "Reto"),
            },
        )

    def fuente(self, huella="abc", dias=1):
        return {
            "id": 1,
            "nombre": "Prueba",
            "url_base": "https://ejemplo.mx/",
            "selector_config": None,
            "huella": huella,
            "lectura_completa_en": datetime.now(timezone.utc) - timedelta(days=dias) if dias is not None else None,
        }

    def test_se_omite_si_el_listado_no_cambio(self):
        with mock.patch("app.huella_fuente.calcular_huella", return_value="abc"):
            self.assertIsNone(ciclo.listado_sin_cambios(self.fuente()))

    def test_se_lee_si_cambio_o_paso_una_semana_o_no_se_pudo_calcular(self):
        with mock.patch("app.huella_fuente.calcular_huella", return_value="nueva"):
            self.assertEqual(ciclo.listado_sin_cambios(self.fuente()), "nueva")
        with mock.patch("app.huella_fuente.calcular_huella", return_value="abc"):
            self.assertEqual(ciclo.listado_sin_cambios(self.fuente(dias=8)), "abc")
            self.assertEqual(ciclo.listado_sin_cambios(self.fuente(dias=None)), "abc")
        with mock.patch("app.huella_fuente.calcular_huella", return_value=None):
            self.assertEqual(ciclo.listado_sin_cambios(self.fuente()), "")


if __name__ == "__main__":
    unittest.main()
