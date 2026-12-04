"""
Regla única de visibilidad del lado del extractor.

Es la misma que web/app/Models/Convocatoria.php (scopes visibles(),
historial() y publicadas()); la prueba web/tests/Feature/
ReglaVisibilidadTest.php ejecuta estas condiciones en PostgreSQL y
comprueba que den exactamente las mismas convocatorias que Laravel. Si
cambias una, cambia la otra.

Las funciones devuelven fragmentos de SQL para un WHERE. «alias» es el
alias de la tabla convocatorias en la consulta (por ejemplo "c"), si tiene.
"""

from __future__ import annotations

# Abierta para participar.
ESTADOS_VIGENTES = ("PUBLICADA", "ACTIVA")

# Se publicó alguna vez (abierta o ya cerrada).
ESTADOS_PUBLICADOS = ("PUBLICADA", "ACTIVA", "CERRADA")


def _columna(alias: str, nombre: str) -> str:
    return f"{alias}.{nombre}" if alias else nombre


def _lista(estados: tuple[str, ...]) -> str:
    return ", ".join(f"'{estado}'" for estado in estados)


def no_oculta(alias: str = "") -> str:
    """No es NO_APLICA (resultados, vacantes, no elegibles)."""
    return f"COALESCE({_columna(alias, 'tipo')}, '') <> 'NO_APLICA'"


def visible(alias: str = "") -> str:
    """Vigente: lo que ve el docente en el buscador."""
    cierre = _columna(alias, "fecha_cierre")
    return (
        f"{_columna(alias, 'estado')} IN ({_lista(ESTADOS_VIGENTES)})"
        f" AND {no_oculta(alias)}"
        f" AND ({cierre} IS NULL OR {cierre} >= CURRENT_DATE)"
    )


def en_historial(alias: str = "") -> str:
    """Cerrada, o publicada cuya fecha de cierre ya pasó."""
    estado = _columna(alias, "estado")
    return (
        f"{no_oculta(alias)}"
        f" AND ({estado} = 'CERRADA'"
        f" OR ({estado} IN ({_lista(ESTADOS_VIGENTES)}) AND {_columna(alias, 'fecha_cierre')} < CURRENT_DATE))"
    )


def publicada(alias: str = "") -> str:
    """Vigentes más historial."""
    return f"{_columna(alias, 'estado')} IN ({_lista(ESTADOS_PUBLICADOS)}) AND {no_oculta(alias)}"
