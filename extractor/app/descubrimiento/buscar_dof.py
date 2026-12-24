"""
Convocatorias de ciencia, tecnología y educación publicadas en el Diario
Oficial de la Federación. Usa las notas que app/programas_anuales.py ya
descarga del SIDOF para el FAM (app/dof.py): no hace peticiones extra.

Las que pasan el filtro entran como descubrimientos y siguen el camino de
siempre (evaluación, extracción, validación de fecha antes de publicar).
"""

from __future__ import annotations

from app.dof import normalizar

# El título debe decir «convocatoria» y alguno de estos temas.
TEMAS = (
    "investigacion",
    "ciencia",
    "cientific",
    "tecnolog",
    "innovacion",
    "humanidades",
    "educacion superior",
    "posgrado",
    "beca",
    "estimulo",
    "premio nacional de ciencias",
    "secihti",
    "tecnologico nacional",
)

# Convocatorias del DOF que no son para el ITSVA: plazas, licitaciones,
# certificaciones, consejos y convenciones.
EXCLUIR = (
    "licitacion",
    "plaza",
    "puesto",
    "servicio profesional de carrera",
    "certificacion",
    "consejer",
    "convencion",
    "contrato ley",
    "resultado",
    "fiscalia",
    "asamblea",
)


def es_convocatoria_relevante(titulo: str) -> bool:
    texto = normalizar(titulo)
    return (
        "convocatoria" in texto
        and any(tema in texto for tema in TEMAS)
        and not any(palabra in texto for palabra in EXCLUIR)
    )


def candidatos_dof(notas: list[dict]) -> list[dict]:
    from app.descubrimiento.clasificar_objetivo import clasificar_objetivo_convocatoria
    from app.ejecutar_descubrimiento import clasificar_url_descubierta

    candidatos = []

    for nota in notas:
        if not es_convocatoria_relevante(nota.get("titulo") or ""):
            continue

        candidato = clasificar_url_descubierta(
            url=nota["url"],
            titulo=nota["titulo"],
            metodo="DOF",
            pagina_origen="https://www.dof.gob.mx/",
        )
        candidato.update(clasificar_objetivo_convocatoria(nota["titulo"], nota["url"]))
        candidato["estado_fuente"] = "INSTITUCIONAL_DIRECTA"
        candidatos.append(candidato)

    return candidatos


def registrar_convocatorias_dof(notas: list[dict]) -> dict:
    """Guarda como descubrimientos las convocatorias relevantes del DOF."""
    candidatos = candidatos_dof(notas)

    if not candidatos:
        return {"revisadas": len(notas), "candidatas": 0, "insertadas": 0}

    from app.descubrimiento.guardar_descubrimientos import guardar_descubrimientos

    resumen = guardar_descubrimientos(candidatos)

    return {
        "revisadas": len(notas),
        "candidatas": len(candidatos),
        "insertadas": resumen["insertados"],
        "errores": resumen["errores"][:5],
    }
