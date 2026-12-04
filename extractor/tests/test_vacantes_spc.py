"""
Las vacantes del Servicio Profesional de Carrera (SPC) no son
convocatorias de financiamiento, aunque una fuente oficial les dé puntos.

Caso real (12-nov-2026): la página
gob.mx/sep/acciones-y-programas/convocatorias-servicio-profesional-de-carrera-2026
se clasificaba FINANCIAMIENTO para DOCENTES con 65 puntos; con la fuente
asociada (+15) se habría publicado.

Ejecutar desde extractor/:
    ./.venv/bin/python -m unittest tests.test_vacantes_spc -v
"""

import unittest
from datetime import date, timedelta

from app.descubrimiento.elegibilidad import evaluar_elegibilidad
from app.tipo_convocatoria import clasificar_tipo
from app.validar_convocatoria import evaluar_convocatoria


URL_SPC = (
    "https://www.gob.mx/sep/acciones-y-programas/"
    "convocatorias-servicio-profesional-de-carrera-2026"
)
URL_PDF_SPC = "https://www.gob.mx/cms/uploads/attachment/file/1115759/C472026.pdf"

# Texto tal como sale del PDF real: espacios rotos dentro de las palabras.
CUERPO_PDF_SPC = (
    "CONVOCATORIA EXCLUSIVA A SERVIDORES(AS) PÚBLICOS(AS) EN GENERAL 04 /202 6 "
    "Los Comité s Técnico s de Selección de la Secretaría de Educación Pública "
    "con fundamento en los artículos 21, 25, 26, 28, 37 y 75 de la Ley ... "
    "Registro de aspirantes en www.trabajaen.gob.mx"
)


def convocatoria(titulo, url, descripcion):
    return {
        "titulo": titulo,
        "url_original": url,
        "descripcion": descripcion,
        "fecha_cierre": date.today() + timedelta(days=7),
        "organismo_id": 1,
        "fuente_id": 3,
    }


class VacantesServicioProfesionalDeCarrera(unittest.TestCase):

    def test_pagina_del_spc_no_aplica_ni_se_publica(self):
        resultado = evaluar_convocatoria(
            convocatoria("Convocatorias Servicio Profesional de Carrera 2026", URL_SPC, CUERPO_PDF_SPC)
        )
        self.assertFalse(resultado["publicable"])
        self.assertEqual(resultado["tipo"], "NO_APLICA")

    def test_pdf_con_titulo_generico_se_detecta_por_el_cuerpo(self):
        tipo = clasificar_tipo(
            "CONVOCATORIA PÚBLICA Y ABIERTA 47/2026", URL_PDF_SPC, None, CUERPO_PDF_SPC
        )
        self.assertEqual(tipo["tipo"], "NO_APLICA")

        resultado = evaluar_convocatoria(
            convocatoria("CONVOCATORIA PÚBLICA Y ABIERTA 47/2026", URL_PDF_SPC, CUERPO_PDF_SPC)
        )
        self.assertFalse(resultado["publicable"])

    def test_descubrimiento_descarta_el_spc_por_titulo(self):
        self.assertFalse(
            evaluar_elegibilidad("Convocatorias Servicio Profesional de Carrera 2026", URL_SPC)["elegible"]
        )

    def test_financiamiento_con_comite_de_evaluacion_sigue_aplicando(self):
        # Un fondo real menciona comités, pero no los «Técnicos de Selección» del SPC.
        tipo = clasificar_tipo(
            "Convocatoria Fondo para proyectos de investigación 2026",
            "https://secihti.mx/convocatoria/fondo-proyectos-2026",
            None,
            "Las propuestas serán revisadas por un Comité Técnico y de Administración "
            "y un Comité de Evaluación integrado por investigadores.",
        )
        self.assertEqual(tipo["tipo"], "FINANCIAMIENTO")

    def test_apoyo_a_estudiantes_de_ciencias_no_se_confunde_con_vacante(self):
        tipo = clasificar_tipo(
            "Presidenta anuncia apoyos a estudiantes de ciencias: financiamiento, "
            "beca Gertrudis Bocanegra y más recursos a La Escuela es Nuestra",
            "https://www.gob.mx/presidencia/prensa/presidenta-anuncia-apoyos-a-estudiantes-de-ciencias",
            None,
            "Convocatoria permanente para viáticos, transporte y estancia en competencias "
            "nacionales e internacionales; fondo de 100 millones de pesos.",
        )
        self.assertNotEqual(tipo["tipo"], "NO_APLICA")
        self.assertIn("ESTUDIANTES", tipo["dirigido_a"])


if __name__ == "__main__":
    unittest.main()
