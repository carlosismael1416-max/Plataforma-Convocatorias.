import unittest
from unittest import mock

from app.es_oportunidad import motivo_no_oportunidad
from app.tipo_convocatoria import clasificar_tipo


class EsOportunidadTest(unittest.TestCase):
    def test_secciones_del_menu_no_son_oportunidades(self):
        # Caso real: fuente apuntando a gob.mx/amexcid.
        for titulo, url in [
            ("Blog", "https://www.gob.mx/amexcid/archivo/articulos"),
            ("Prensa", "https://www.gob.mx/amexcid/archivo/prensa"),
            ("Agenda", "https://www.gob.mx/amexcid/archivo/agenda"),
            ("Álbum de fotos", "https://www.gob.mx/amexcid/archivo/galerias"),
            ("Sitio de Agencia Mexicana de Cooperación Internacional para el Desarrollo", "https://www.gob.mx/amexcid"),
            ("Transparencia", "https://www.gob.mx/amexcid/transparencia"),
        ]:
            self.assertIsNotNone(motivo_no_oportunidad(titulo, url), titulo)

    def test_oportunidades_pasan(self):
        for titulo, url in [
            ("Convocatoria Ciencia de Frontera 2026", "https://secihti.mx/convocatoria/x"),
            ("Becas de posgrado en el extranjero", "https://ejemplo.mx/becas"),
            ("Programa Delfín de movilidad", "https://ejemplo.mx/delfin"),
            ("Hackatón estatal de innovación", "https://ejemplo.mx/h"),
            ("Congreso Internacional de Ingeniería", "https://ejemplo.mx/c"),
            ("Capítulo Ciencia Básica y de Frontera 2026", "https://secihti.mx/capitulo-ciencia-basica-y-de-frontera-2026"),
            ("Agenda 2030: convocatoria de proyectos", "https://ejemplo.mx/a"),
        ]:
            self.assertIsNone(motivo_no_oportunidad(titulo, url), titulo)

    def test_titulo_sin_pistas_pasa_si_el_texto_es_de_convocatoria(self):
        self.assertIsNone(motivo_no_oportunidad("SECIHTI-OEA", "https://ejemplo.mx/oea", "Bases de participación y fecha límite de registro."))
        self.assertIsNotNone(motivo_no_oportunidad("SECIHTI-OEA", "https://ejemplo.mx/oea", "Mensaje del director."))


class TipoProgramaTest(unittest.TestCase):
    def test_programa(self):
        self.assertEqual(clasificar_tipo("Programa Delfín de movilidad")["tipo"], "PROGRAMA")

    def test_programa_de_becas_es_beca_y_de_proyectos_es_financiamiento(self):
        self.assertEqual(clasificar_tipo("Programa de Becas Elisa Acuña")["tipo"], "BECA")
        self.assertEqual(clasificar_tipo("Programa de apoyo a proyectos de investigación")["tipo"], "FINANCIAMIENTO")

    def test_seccion_del_sitio_queda_no_aplica(self):
        resultado = clasificar_tipo("Prensa", "https://www.gob.mx/amexcid/archivo/prensa")
        self.assertEqual(resultado["tipo"], "NO_APLICA")
        self.assertIn("no es una oportunidad", resultado["motivo"])


class GuardarNoOportunidadTest(unittest.TestCase):
    def test_no_inserta_secciones_del_sitio(self):
        from app import guardar_resultado_scrapy as g

        cursor = mock.MagicMock()
        conexion = mock.MagicMock()
        conexion.__enter__.return_value = conexion
        conexion.cursor.return_value.__enter__.return_value = cursor

        with mock.patch.object(g, "conectar", return_value=conexion), \
                mock.patch.object(g, "buscar_convocatoria", return_value=None), \
                mock.patch.object(g, "buscar_misma", return_value=None), \
                mock.patch.object(g, "es_anterior_al_historial", return_value=False), \
                mock.patch.object(g, "es_posterior_al_rango", return_value=False):
            resultado = g.guardar_resultado_scrapy(
                {"titulo": "Álbum de fotos", "url_original": "https://www.gob.mx/amexcid/archivo/galerias"},
                fuente_id=1,
            )

        self.assertEqual(resultado["estado"], "NO_ES_OPORTUNIDAD")
        cursor.execute.assert_not_called()


if __name__ == "__main__":
    unittest.main()
