"""
Avance del ciclo en curso (extractor/ciclo_en_curso.json) para la barra de
progreso del panel: fase actual (1-6) y, dentro de ella, el paso
(«Leyendo COMEXUS, 2 de 6»). Lo lee GET /ciclo/estado.

avance_paso() solo escribe si el archivo es del proceso actual: las mismas
funciones (publicar, revalidar…) también corren fuera del ciclo.
"""

from __future__ import annotations

import json
import os
from datetime import datetime
from pathlib import Path

ARCHIVO_EN_CURSO = Path(__file__).resolve().parent.parent / "ciclo_en_curso.json"


def _leer() -> dict:
    try:
        return json.loads(ARCHIVO_EN_CURSO.read_text(encoding="utf-8")) if ARCHIVO_EN_CURSO.exists() else {}
    except (OSError, ValueError):
        return {}


def _escribir(datos: dict) -> None:
    datos["actualizado"] = datetime.now().astimezone().isoformat()
    try:
        temporal = ARCHIVO_EN_CURSO.with_suffix(".tmp")
        temporal.write_text(json.dumps(datos, ensure_ascii=False, default=str), encoding="utf-8")
        temporal.replace(ARCHIVO_EN_CURSO)  # sin lecturas a medio escribir
    except OSError:
        pass


def marcar_avance(fase: int, nombre: str, **extra) -> None:
    """Nueva fase del ciclo (borra el paso de la fase anterior)."""
    datos = _leer()
    datos.update({
        "pid": os.getpid(),
        "fase": fase,
        "fase_nombre": nombre,
        "paso": None,
        "pasos": None,
        "detalle": None,
        **extra,
    })
    _escribir(datos)


def avance_paso(paso: int, pasos: int, detalle: str | None = None) -> None:
    """Paso dentro de la fase actual (1 de N). Fuera del ciclo no hace nada."""
    datos = _leer()
    if datos.get("pid") != os.getpid():
        return
    datos.update({"paso": paso, "pasos": pasos, "detalle": (detalle or "")[:140] or None})
    _escribir(datos)


def borrar_avance() -> None:
    ARCHIVO_EN_CURSO.unlink(missing_ok=True)
