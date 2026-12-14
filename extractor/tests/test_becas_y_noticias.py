"""Becas de sitios oficiales y límite de noticias del descubridor."""

import unittest
from unittest import mock

from app import ejecutar_ciclo_automatico as ciclo
from app.descubrimiento.clasificar_objetivo import clasificar_objetivo_convocatoria
from app.evaluar_descubrimientos import evaluar_fila

BASE = {
    "titulo": "Convocatoria BEXT ET JICA 2026",
    "url_original": "https://secihti.mx/wp-content/uploads/2026/07/bext.pdf",
    "dominio": "secihti.mx",
    "tipo": "PDF",
    "relevancia_tematica": "MEDIA",
    "estado_temporal": "ACTUAL",
    "categoria_objetivo": "BECA",
    "decision_objetivo": "REVISION",
    "estado_fuente": "",
}


class BecasOficiales(unittest.TestCase):
    def test_beca_vigente_de_sitio_oficial_se_aprueba(self):
        self.assertEqual(evaluar_fila(BASE)["estado"], "APROBADO")

    def test_beca_de_investigacion_oficial_se_aprueba(self):
        fila = {**BASE, "categoria_objetivo": "BECA_INVESTIGACION"}
        self.assertEqual(evaluar_fila(fila)["estado"], "APROBADO")

    def test_beca_en_periodico_sigue_en_revision(self):
        fila = {**BASE, "dominio": "eluniversal.com.mx", "url_original": "https://www.eluniversal.com.mx/nota"}
        self.assertEqual(evaluar_fila(fila)["estado"], "REVISION")

    def test_beca_oficial_sin_fecha_va_a_buscar_la_fecha(self):
        # Se aprueba para que la publicación abra el documento oficial y
        # busque la fecha; validar_convocatoria no publica sin ella.
        fila = {**BASE, "estado_temporal": "SIN_FECHA"}
        self.assertEqual(evaluar_fila(fila)["estado"], "APROBADO")

    def test_proyecto_oficial_sin_fecha_va_a_buscar_la_fecha(self):
        fila = {**BASE, "estado_temporal": "SIN_FECHA", "categoria_objetivo": "PROYECTO_INVESTIGACION",
                "decision_objetivo": "ACEPTAR", "dominio": "yucatan.gob.mx",
                "url_original": "https://yucatan.gob.mx/saladeprensa/ver_nota.php?id=1"}
        self.assertEqual(evaluar_fila(fila)["estado"], "APROBADO")

    def test_periodico_sin_fecha_sigue_en_revision(self):
        fila = {**BASE, "estado_temporal": "SIN_FECHA", "categoria_objetivo": "PROYECTO_INVESTIGACION",
                "decision_objetivo": "ACEPTAR", "dominio": "eluniversal.com.mx",
                "url_original": "https://www.eluniversal.com.mx/nota"}
        self.assertEqual(evaluar_fila(fila)["estado"], "REVISION")

    def test_tema_general_sin_fecha_sigue_en_revision(self):
        fila = {**BASE, "estado_temporal": "SIN_FECHA", "categoria_objetivo": "CONVOCATORIA_GENERAL"}
        self.assertEqual(evaluar_fila(fila)["estado"], "REVISION")

    def test_beca_historica_no_se_aprueba(self):
        fila = {**BASE, "estado_temporal": "HISTORICA"}
        self.assertNotEqual(evaluar_fila(fila)["estado"], "APROBADO")

    def test_universidad_extranjera_no_se_publica_sola(self):
        # CALAS (noticias.unsam.edu.ar, Argentina): beca de investigación
        # vigente, pero de un sitio de otro país.
        fila = {**BASE, "categoria_objetivo": "BECA_INVESTIGACION", "dominio": "noticias.unsam.edu.ar",
                "url_original": "https://noticias.unsam.edu.ar/2026/11/05/convocatoria-calas"}
        resultado = evaluar_fila(fila)
        self.assertNotEqual(resultado["estado"], "APROBADO")
        self.assertFalse(resultado["condiciones"]["institucional"])

    def test_universidad_mexicana_si_cuenta_como_oficial(self):
        fila = {**BASE, "dominio": "posgrado.unam.edu.mx", "url_original": "https://posgrado.unam.edu.mx/becas"}
        self.assertEqual(evaluar_fila(fila)["estado"], "APROBADO")

    def test_eventos_se_siguen_descartando(self):
        fila = {**BASE, "categoria_objetivo": "EVENTO", "decision_objetivo": "DESCARTAR"}
        self.assertEqual(evaluar_fila(fila)["estado"], "DESCARTADO")

    def test_proyectos_no_cambian(self):
        fila = {**BASE, "categoria_objetivo": "PROYECTO_INVESTIGACION", "decision_objetivo": "ACEPTAR"}
        self.assertEqual(evaluar_fila(fila)["estado"], "APROBADO")

    def test_bext_se_reconoce_como_beca(self):
        resultado = clasificar_objetivo_convocatoria("Convocatoria BEXT ET JICA 2026", BASE["url_original"])
        self.assertEqual(resultado["categoria_objetivo"], "BECA")


class LimiteNoticias(unittest.TestCase):
    def test_el_ciclo_pasa_el_limite_al_descubridor(self):
        with mock.patch.object(ciclo.subprocess, "Popen", side_effect=RuntimeError("alto")) as popen:
            try:
                ciclo.ejecutar_descubridor(6, 5)
            except RuntimeError:
                pass
        comando = popen.call_args.args[0]
        self.assertIn("--max-noticias", comando)
        self.assertEqual(comando[comando.index("--max-noticias") + 1], str(ciclo.MAX_NOTICIAS))
        self.assertEqual(ciclo.MAX_NOTICIAS, 25)


if __name__ == "__main__":
    unittest.main()
