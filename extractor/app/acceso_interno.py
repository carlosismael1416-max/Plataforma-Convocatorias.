"""
Separación entre la API pública de consulta y el control del motor.

La aplicación FastAPI tiene dos tipos de rutas en el mismo puerto
(127.0.0.1:8001):

- /api/v1/…  Consulta pública de solo lectura (app/api_consulta.py). Nginx
  la publica y pide su propio token (API_CONSULTA_TOKEN).
- Todo lo demás  Control del motor: lanzar la descarga inicial, procesar
  un descubrimiento, ejecutar una fuente, analizar un PDF o una URL,
  /health, /db-check y la documentación /docs. Solo para Laravel en el
  mismo servidor.

Para el control, este middleware exige que la petición venga
DIRECTAMENTE de la propia máquina:

1. El cliente debe ser 127.0.0.1 o ::1.
2. No debe traer encabezados de proxy (X-Forwarded-For, X-Real-IP,
   Forwarded). Nginx siempre los agrega, así que una petición que llegó
   desde internet a través de Nginx se rechaza aunque Nginx esté en la
   misma máquina, incluso si alguien lograra colar una ruta interna en la
   configuración del proxy.
3. Si EXTRACTOR_TOKEN_INTERNO está configurado (recomendado en
   producción), el encabezado X-Token-Interno debe coincidir. Debe ser
   DISTINTO del token de consulta: si son iguales, el control se bloquea.
"""

from __future__ import annotations

import os
import secrets

from starlette.middleware.base import BaseHTTPMiddleware
from starlette.requests import Request
from starlette.responses import JSONResponse

PREFIJO_PUBLICO = "/api/v1/"
CLIENTES_LOCALES = {"127.0.0.1", "::1"}
ENCABEZADOS_PROXY = ("x-forwarded-for", "x-real-ip", "forwarded")
ENCABEZADO_TOKEN = "x-token-interno"


def es_ruta_publica(ruta: str) -> bool:
    return ruta.startswith(PREFIJO_PUBLICO)


def motivo_rechazo(request: Request) -> tuple[int, str] | None:
    """None si la petición de control se permite; si no, (código HTTP, motivo)."""
    cliente = request.client.host if request.client else ""

    if cliente not in CLIENTES_LOCALES:
        return 403, "Ruta interna del motor: solo accesible desde el propio servidor."

    if any(request.headers.get(encabezado) for encabezado in ENCABEZADOS_PROXY):
        return 403, "Ruta interna del motor: no se atiende a través del proxy."

    esperado = os.getenv("EXTRACTOR_TOKEN_INTERNO", "").strip()
    if esperado:
        consulta = os.getenv("API_CONSULTA_TOKEN", "").strip()
        if consulta and secrets.compare_digest(esperado.encode(), consulta.encode()):
            return 503, "EXTRACTOR_TOKEN_INTERNO debe ser distinto de API_CONSULTA_TOKEN."

        recibido = request.headers.get(ENCABEZADO_TOKEN, "").strip()
        if not recibido or not secrets.compare_digest(recibido.encode(), esperado.encode()):
            return 401, "Falta o no coincide el token interno."

    return None


class SoloControlLocal(BaseHTTPMiddleware):
    async def dispatch(self, request: Request, call_next):
        if not es_ruta_publica(request.url.path):
            rechazo = motivo_rechazo(request)
            if rechazo is not None:
                codigo, motivo = rechazo
                return JSONResponse({"detail": motivo}, status_code=codigo)

        return await call_next(request)
