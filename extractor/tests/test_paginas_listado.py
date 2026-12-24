import unittest

from app.descubrimiento.buscar_dof import es_convocatoria_relevante
from app.paginas_listado import es_pagina_de_listado


class PaginasListadoTest(unittest.TestCase):
    def test_categoria_de_secihti(self):
        self.assertTrue(es_pagina_de_listado(
            "https://www.secihti.mx/convocatoria_categoria/desarrollo-tecnologico-vinculacion-e-innovacion",
            "Desarrollo Tecnológico, Vinculación e Innovación archivos",
        ))

    def test_paginacion_y_etiquetas(self):
        self.assertTrue(es_pagina_de_listado("https://sitio.mx/convocatorias/page/2/"))
        self.assertTrue(es_pagina_de_listado("https://sitio.mx/tag/becas/"))

    def test_convocatoria_individual(self):
        self.assertFalse(es_pagina_de_listado(
            "https://www.secihti.mx/convocatoria/ciencias-y-humanidades/ecos-nord/convocatoria-ecos-nord-2026/",
            "Convocatoria ECOS Nord 2026",
        ))


class DofTest(unittest.TestCase):
    def test_solo_convocatorias_de_ciencia_y_educacion(self):
        self.assertTrue(es_convocatoria_relevante("Convocatoria 2027 para proyectos de investigación científica"))
        self.assertFalse(es_convocatoria_relevante("Convocatoria para la certificación en materia de prevención"))
        self.assertFalse(es_convocatoria_relevante("Convocatoria para ocupar la plaza de investigador"))


if __name__ == "__main__":
    unittest.main()
