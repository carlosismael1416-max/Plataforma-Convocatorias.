"""La carga inicial 2025-2026 es opcional y respeta las fuentes elegidas."""

import unittest
from unittest import mock

from app import carga_inicial, ejecutar_ciclo_automatico, main


class LanzamientoTest(unittest.TestCase):
    def test_la_api_ya_no_la_lanza_al_arrancar(self):
        self.assertFalse(hasattr(main, "ciclo_de_vida"))

    def lanzar(self, **kwargs):
        with mock.patch("app.carga_inicial.pendiente", return_value=True), \
             mock.patch.object(main, "motor_activo", return_value=True), \
             mock.patch.object(main.subprocess, "Popen") as popen, \
             mock.patch("builtins.open", mock.mock_open()):
            popen.return_value.pid = 4321
            pid = main.lanzar_carga_inicial_si_falta(**kwargs)
        return pid, popen.call_args.args[0]

    def test_pasa_las_fuentes_y_las_noticias_al_proceso(self):
        pid, comando = self.lanzar(forzar=True, fuentes=[4, 1], noticias=False)
        self.assertEqual(pid, 4321)
        self.assertIn("app.carga_inicial", comando)
        self.assertEqual(comando[comando.index("--fuentes") + 1], "4,1")
        self.assertIn("--sin-noticias", comando)

    def test_sin_seleccion_lee_todas(self):
        _, comando = self.lanzar(forzar=True)
        self.assertNotIn("--fuentes", comando)
        self.assertNotIn("--sin-noticias", comando)

    def test_corre_con_prioridad_baja(self):
        with mock.patch.object(main.shutil, "which", return_value="/usr/bin/nice"):
            _, comando = self.lanzar(forzar=True)
        self.assertEqual(comando[:3], ["nice", "-n", "10"])


class CicloTest(unittest.TestCase):
    def test_filtra_las_fuentes_elegidas_en_sql(self):
        cursor = mock.MagicMock()
        cursor.fetchall.return_value = []
        conexion = mock.MagicMock()
        conexion.cursor.return_value.__enter__.return_value = cursor

        ejecutar_ciclo_automatico.fuentes_pendientes(conexion, [3, 5])

        sql, parametros = cursor.execute.call_args.args
        self.assertIn("id = ANY(%(solo)s::bigint[])", sql)
        self.assertEqual(parametros, {"solo": [3, 5], "forzar": False})

    def test_la_cli_convierte_la_lista(self):
        with mock.patch.object(carga_inicial, "ejecutar", return_value={"estado": "COMPLETADA"}) as ejecutar, \
             mock.patch("sys.argv", ["carga_inicial", "--fuentes", "7, 2,7", "--sin-noticias"]):
            with self.assertRaises(SystemExit):
                carga_inicial.main()
        ejecutar.assert_called_once_with(forzar=False, fuentes=[2, 7], noticias=False, anios=None)


if __name__ == "__main__":
    unittest.main()


class RondaEnProcesoAparteTest(unittest.TestCase):
    def correr(self, escribir=None, **kwargs):
        argumentos = dict(
            cantidad_google=15, max_dominios=10, max_publicaciones=20, limite_fuentes=50,
            max_revalidaciones=30, solo_fuentes=[6, 1], con_descubrimiento=False,
        )
        argumentos.update(kwargs)

        def falso_run(comando, **_):
            if escribir is not None:
                from pathlib import Path
                Path(comando[comando.index("--resultado-json") + 1]).write_text(escribir)
            return mock.Mock(returncode=0)

        with mock.patch("subprocess.run", side_effect=falso_run) as run:
            resultado = carga_inicial.ronda_en_proceso_aparte(**argumentos)
        return resultado, run.call_args.args[0]

    def test_cada_ronda_es_un_proceso_con_la_seleccion(self):
        resultado, comando = self.correr(escribir='{"estado": "COMPLETADO"}')
        self.assertEqual(resultado, {"estado": "COMPLETADO"})
        self.assertIn("app.ejecutar_ciclo_automatico", comando)
        self.assertEqual(comando[comando.index("--solo-fuentes") + 1], "6,1")
        self.assertIn("--sin-descubrimiento", comando)

    def test_todas_las_fuentes_y_noticias(self):
        _, comando = self.correr(escribir='{"estado": "COMPLETADO"}', solo_fuentes=None, con_descubrimiento=True)
        self.assertNotIn("--solo-fuentes", comando)
        self.assertNotIn("--sin-descubrimiento", comando)

    def test_si_el_proceso_muere_sin_resultado_cuenta_como_fallido(self):
        resultado, _ = self.correr(escribir=None)
        self.assertEqual(resultado["estado"], "FALLIDO")


class AniosTest(unittest.TestCase):
    def test_normaliza_los_anios(self):
        self.assertEqual(carga_inicial.normalizar_anios(None), [2025, 2026])
        self.assertEqual(carga_inicial.normalizar_anios([]), [2025, 2026])
        self.assertEqual(carga_inicial.normalizar_anios([2026, 2026]), [2026])
        self.assertEqual(carga_inicial.normalizar_anios([2019, 2025]), [2025])

    def test_la_cli_pasa_los_anios(self):
        with mock.patch.object(carga_inicial, "ejecutar", return_value={"estado": "COMPLETADA"}) as ejecutar, \
             mock.patch("sys.argv", ["carga_inicial", "--anios", "2026"]):
            with self.assertRaises(SystemExit):
                carga_inicial.main()
        ejecutar.assert_called_once_with(forzar=False, fuentes=None, noticias=True, anios=[2026])

    def test_la_api_pasa_los_anios_al_proceso(self):
        _, comando = LanzamientoTest.lanzar(LanzamientoTest(), forzar=True, anios=[2025])
        self.assertEqual(comando[comando.index("--anios") + 1], "2025")

    def test_sin_anios_no_agrega_la_opcion(self):
        _, comando = LanzamientoTest.lanzar(LanzamientoTest(), forzar=True)
        self.assertNotIn("--anios", comando)

    def test_la_api_rechaza_anios_fuera_de_rango(self):
        from fastapi import HTTPException
        estado = {"en_curso": False, "completada": False, "iniciada_en": None}
        with mock.patch("app.carga_inicial.estado", return_value=estado), \
             mock.patch.object(main, "motor_activo", return_value=True), \
             mock.patch.object(main, "exigir_base_actualizada"):
            for anios in ([], [2024]):
                with self.assertRaises(HTTPException) as error:
                    main.iniciar_carga_inicial(datos=main.CargaInicialRequest(anios=anios))
                self.assertEqual(error.exception.status_code, 422)

    def test_solo_2025_descarta_lo_de_2026(self):
        from app.guardar_resultado_scrapy import es_posterior_al_rango
        self.assertTrue(es_posterior_al_rango("Convocatoria", "https://x.mx/a", "2026-03-01", anio_maximo=2025))
        self.assertTrue(es_posterior_al_rango("Becas 2026", "https://x.mx/a", None, anio_maximo=2025))
        self.assertFalse(es_posterior_al_rango("Convocatoria 2025-2026", "https://x.mx/a", None, anio_maximo=2025))
        self.assertFalse(es_posterior_al_rango("Convocatoria permanente", "https://x.mx/a", None, anio_maximo=2025))
        with mock.patch.dict("os.environ", {"ANIO_MAXIMO_CONVOCATORIAS": ""}):
            self.assertFalse(es_posterior_al_rango("Becas 2026", "https://x.mx/a", "2026-03-01"))
