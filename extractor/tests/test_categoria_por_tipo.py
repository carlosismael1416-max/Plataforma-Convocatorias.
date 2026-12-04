import unittest

from app.enriquecer_convocatoria import raiz_categoria
from app.tipo_convocatoria import clasificar_tipo


class CategoriaPorTipoTest(unittest.TestCase):
    def test_el_fam_es_infraestructura_aunque_sea_financiamiento(self):
        self.assertEqual(
            raiz_categoria("FINANCIAMIENTO_INVESTIGACION", "FINANCIAMIENTO", "Fondo de Aportaciones Múltiples 2027"),
            "infraestruct",
        )

    def test_cada_tipo_tiene_su_categoria(self):
        self.assertEqual(raiz_categoria(None, "CONCURSO", "Hackatón estatal"), "concurso")
        self.assertEqual(raiz_categoria(None, "BECA"), "beca")
        self.assertEqual(raiz_categoria(None, "FORMACION"), "formacion")
        self.assertEqual(raiz_categoria("PROYECTO_INVESTIGACION", "FINANCIAMIENTO"), "investig")
        self.assertIsNone(raiz_categoria(None, "FINANCIAMIENTO"))

    def test_hackaton_y_reto_para_estudiantes_son_concursos(self):
        for titulo in ("Hackathon Yucatán 2026 para estudiantes", "Reto de innovación para alumnos de nivel superior"):
            resultado = clasificar_tipo(titulo)
            self.assertEqual(resultado["tipo"], "CONCURSO", titulo)
            self.assertIn("ESTUDIANTES", resultado["dirigido_a"], titulo)


if __name__ == "__main__":
    unittest.main()


class AnteriorAlHistorialTest(unittest.TestCase):
    def test_omite_lo_anterior_a_2025(self):
        from app.guardar_resultado_scrapy import es_anterior_al_historial

        self.assertTrue(es_anterior_al_historial("Convocatoria Ciencia de Frontera 2019", "https://x.mx/conv-cdf-19", None))
        self.assertTrue(es_anterior_al_historial("Convocatoria", "https://x.mx/a", "2024-12-31"))
        self.assertFalse(es_anterior_al_historial("Convocatoria 2024-2025", "https://x.mx/a", None))
        self.assertFalse(es_anterior_al_historial("Becas 2026", "https://x.mx/2019/archivo", None))
        self.assertFalse(es_anterior_al_historial("Convocatoria permanente", "https://x.mx/a", None))
        self.assertFalse(es_anterior_al_historial("Convocatoria", "https://x.mx/a", "2025-01-15"))

    def test_las_carpetas_de_fecha_no_cuentan(self):
        from app.guardar_resultado_scrapy import es_anterior_al_historial

        self.assertFalse(es_anterior_al_historial("", "https://x.mx/wp-content/uploads/2024/11/convocatoria.pdf", None))
