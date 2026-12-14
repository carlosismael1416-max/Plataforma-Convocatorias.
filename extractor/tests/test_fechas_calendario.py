"""Fecha de cierre en tablas de calendario (app/fechas_convocatoria.py)."""

import unittest
from datetime import date

from app.fechas_convocatoria import extraer_cierre_calendario

# Texto real del OCR de la convocatoria TecNM «Proyectos de Investigación
# Científica, Humanística, de Desarrollo Tecnológico e Innovación 2027»:
# la tabla sale con las celdas en renglones separados.
TECNM_2027 = """OCTAVA. Calendario
Actividad

Le Fechas:

Emisión de convocatoria 7 de diciembre de 2026.

¡1

Recepción de propuestas en Del 7 de diciembre de 2026
https://proyectos.dpiitecnm.mx | al 31 de enero de 2027.

31 de enero de 2027 a las
23:59 horas (centro de

Cierre de la plataforma de

proyectos México)
Publicación de resultados enel | A partir del 19 de marzo de
Portal Web TecNM 2027.
"""


def cierre(texto, anio=None):
    return extraer_cierre_calendario(texto.splitlines(), anio)[0]


class CalendarioTest(unittest.TestCase):
    def test_tecnm_2027_toma_el_final_del_rango_y_no_la_emision(self):
        self.assertEqual(cierre(TECNM_2027, 2027), date(2027, 1, 31))

    def test_enriquecimiento_tambien_une_el_rango_partido(self):
        # Fue el método que cerró la convocatoria con el 7-dic-2026.
        from app.enriquecer_convocatoria import extraer_fecha_cierre

        self.assertEqual(extraer_fecha_cierre(TECNM_2027, TECNM_2027.splitlines())[0], date(2027, 1, 31))

    def test_rango_partido_sin_otra_etiqueta_de_cierre(self):
        texto = "Recepción de propuestas Del 3 de marzo de 2026\nal 15 de abril de 2026.\n"
        self.assertEqual(cierre(texto), date(2026, 4, 15))

    def test_rango_en_un_renglon(self):
        self.assertEqual(cierre("Recepción de solicitudes: del 22 de abril al 15 de mayo de 2026"), date(2026, 5, 15))

    def test_actividad_partida_en_dos_renglones(self):
        texto = "Cierre de recepción de\nsolicitudes. 10 de abril del 2026\n"
        self.assertEqual(cierre(texto), date(2026, 4, 10))

    def test_la_fecha_de_resultados_no_es_el_cierre(self):
        texto = "Publicación de resultados: 30 de junio de 2026\nCierre de registro: 31 de mayo de 2026\n"
        self.assertEqual(cierre(texto), date(2026, 5, 31))

    def test_cierre_sin_fecha_no_toma_la_de_resultados_vecina(self):
        texto = "Cierre de la convocatoria\n\nPublicación de resultados: 19 de marzo de 2027\n"
        self.assertIsNone(cierre(texto))

    def test_rango_abierto_seguido_de_resultados_no_se_extiende(self):
        texto = "Recepción de propuestas Del 7 de diciembre de 2026\nResultados: 19 de marzo de 2027\n"
        self.assertEqual(cierre(texto), date(2026, 12, 7))


if __name__ == "__main__":
    unittest.main()
