"""Con la base sin las migraciones nuevas, el motor avisa con la solución en vez de fallar a media ejecución."""

import json
import tempfile
import unittest
from pathlib import Path
from unittest import mock

from app import carga_inicial, ejecutar_ciclo_automatico, esquema


class CursorColumnas:
    def __init__(self, columnas):
        self.columnas = columnas

    def execute(self, *_):
        pass

    def fetchall(self):
        return self.columnas

    def close(self):
        pass


class ConexionColumnas:
    def __init__(self, columnas):
        self.columnas = columnas

    def cursor(self):
        return CursorColumnas(self.columnas)

    def close(self):
        pass

    def __enter__(self):
        return self

    def __exit__(self, *_):
        return False


def base_completa(quitar=()):
    filas = [(t, c) for t, cs in esquema.COLUMNAS_REQUERIDAS.items() for c in cs]
    return [f for f in filas if f"{f[0]}.{f[1]}" not in quitar and f[0] not in quitar]


class EsquemaTest(unittest.TestCase):
    def test_base_al_dia_no_reporta_nada(self):
        self.assertEqual(esquema.faltantes(ConexionColumnas(base_completa())), [])

    def test_detecta_columnas_y_tablas_que_faltan(self):
        conexion = ConexionColumnas(base_completa(quitar=("fuentes.huella_listado", "ajustes_sistema")))
        self.assertEqual(esquema.faltantes(conexion), ["fuentes.huella_listado", "ajustes_sistema"])

    def test_el_mensaje_dice_como_arreglarlo(self):
        with self.assertRaises(esquema.BaseDesactualizada) as error:
            esquema.verificar_esquema(ConexionColumnas(base_completa(quitar=("fuentes.huella_listado",))))
        self.assertIn("fuentes.huella_listado", str(error.exception))
        self.assertIn("php artisan migrate", str(error.exception))


class ArranqueTest(unittest.TestCase):
    def test_el_ciclo_no_arranca_y_deja_el_aviso_para_el_dashboard(self):
        vieja = ConexionColumnas(base_completa(quitar=("fuentes.huella_listado",)))
        with tempfile.TemporaryDirectory() as carpeta, \
             mock.patch.object(ejecutar_ciclo_automatico, "BASE_DIR", Path(carpeta)), \
             mock.patch.object(ejecutar_ciclo_automatico, "motor_activo", return_value=True), \
             mock.patch.object(ejecutar_ciclo_automatico, "conectar", return_value=vieja), \
             mock.patch.object(ejecutar_ciclo_automatico, "adquirir_lock") as candado:
            resultado = ejecutar_ciclo_automatico.ejecutar_ciclo(cantidad_google=1, max_dominios=1, max_publicaciones=1)
            reporte = json.loads((Path(carpeta) / "ciclo_automatico_ultimo.json").read_text(encoding="utf-8"))

        self.assertEqual(resultado["estado"], "FALLIDO")
        self.assertIn("php artisan migrate", reporte["mensaje"])
        candado.assert_not_called()  # ni siquiera empieza

    def test_la_descarga_inicial_tampoco(self):
        vieja = ConexionColumnas(base_completa(quitar=("convocatorias.busqueda",)))
        with mock.patch.object(carga_inicial, "conectar", return_value=vieja):
            resultado = carga_inicial.ejecutar()
        self.assertEqual(resultado["estado"], "BASE_DESACTUALIZADA")
        self.assertIn("convocatorias.busqueda", resultado["mensaje"])


if __name__ == "__main__":
    unittest.main()
