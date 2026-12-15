import unittest
from unittest import mock

from app import limpiar_descubrimientos as l


class LimpiarDescubrimientosTest(unittest.TestCase):
    def _conexion(self, filas, tabla=True):
        cursor = mock.MagicMock()
        cursor.fetchall.return_value = filas
        cursor.fetchone.return_value = (tabla,)
        conexion = mock.MagicMock()
        conexion.cursor.return_value = cursor
        return conexion, cursor

    def test_borra_y_recuerda_el_enlace(self):
        conexion, cursor = self._conexion([(7, "abc", "Prensa", "DESCARTADO", 0)])
        filas = l.borrar_descartados(6, aplicar=True, conexion=conexion)

        self.assertEqual(filas[0]["id"], 7)
        sql_borrado = cursor.execute.call_args_list[0].args[0]
        self.assertIn("DELETE FROM descubrimientos_web", sql_borrado)
        self.assertIn("convocatoria_id IS NULL", sql_borrado)
        self.assertEqual(cursor.execute.call_args_list[0].args[1]["dias"], 6)
        self.assertTrue(any("INSERT INTO descubrimientos_borrados" in c.args[0] for c in cursor.execute.call_args_list))
        conexion.commit.assert_called_once()

    def test_sin_aplicar_no_borra(self):
        conexion, cursor = self._conexion([])
        l.borrar_descartados(6, aplicar=False, conexion=conexion)
        self.assertNotIn("DELETE", cursor.execute.call_args_list[0].args[0])
        conexion.rollback.assert_called_once()

    def test_dias_desde_el_env(self):
        with mock.patch.dict("os.environ", {"DESCUBRIMIENTOS_DIAS_BORRADO": "5"}):
            self.assertEqual(l.dias_borrado(), 5)
        with mock.patch.dict("os.environ", {"DESCUBRIMIENTOS_DIAS_BORRADO": "x"}):
            self.assertEqual(l.dias_borrado(), 6)


if __name__ == "__main__":
    unittest.main()
