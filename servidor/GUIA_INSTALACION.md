# Guía de instalación de Proyec Radar en un servidor

Plataforma de búsqueda de convocatorias del Instituto Tecnológico Superior
de Valladolid. Esta guía instala todo en **un solo servidor Ubuntu 24.04**,
paso a paso. Los comandos se copian tal cual; lo que va entre `<…>` se
cambia por el valor real.

> ¿Nunca has administrado un servidor? Usa [`GUIA_PRINCIPIANTES.md`](GUIA_PRINCIPIANTES.md):
> el mismo procedimiento explicado paso a paso, con las contraseñas generadas
> automáticamente y una comprobación al final de cada paso.

---

## 0. Qué se instala y cómo se conecta

```
 Navegador / otros sistemas
          │ HTTPS (443)
          ▼
        Nginx ──────────────► /api/v1/…  ──► API del extractor (FastAPI, 127.0.0.1:8001)
          │                                     │  usuario de BD: radar_api (solo lectura)
          │ todo lo demás                       │
          ▼                                     │
   Web Laravel (PHP-FPM)  ── HTTP interno ──►  extractor: control del motor
     usuario BD: radar_web    + X-Token-Interno (lanzar descargas, analizar PDF…)
                                                 solo desde 127.0.0.1, nunca vía Nginx
          │                                     │  usuario de BD: radar_motor
          ▼                                     ▼
      ┌───────────────── PostgreSQL 16 (127.0.0.1:5432) ─────────────────┐
      │ base: proyec_radar — nunca se abre a internet                     │
      └───────────────────────────────────────────────────────────────────┘
   Temporizadores: ciclo del motor cada 6 h y respaldo diario a las 03:30.
```

| Componente | Usuario de PostgreSQL | Puede |
|---|---|---|
| Web (Laravel) | `radar_web` | Todo sobre sus tablas; es el dueño y corre las migraciones. |
| Motor / extractor | `radar_motor` | Solo las tablas de convocatorias, fuentes, ejecuciones, bitácora y avisos. De los usuarios solo ve id, rol y si está activo; **no** ve correos, contraseñas ni propuestas. |
| API de consulta | `radar_api` | **Solo lectura** de convocatorias publicadas, categorías, organismos, fuentes, requisitos y archivos (sin rutas internas). |

Los permisos exactos están en [`permisos_postgresql.sql`](permisos_postgresql.sql).

---

## 1. Requisitos

- Ubuntu Server 24.04 LTS con acceso `sudo`.
- **Mínimo:** 2 vCPU, **2 GB de RAM + 2 GB de swap**, 20 GB de disco.
- Un dominio o subdominio que apunte a la IP del servidor (p. ej. `radar.itsva.edu.mx`) para el certificado HTTPS.
- El archivo de la base limpia: `convocatorias_itsva_instalacion_limpia_2026-12-14.sql` (carpeta **Base de Datos** del Drive del proyecto).
- La contraseña del administrador inicial (`admin@itsva.local`). Se entrega aparte; **no** está en el repositorio.

---

## 2. Paquetes del sistema

```bash
sudo apt update && sudo apt upgrade -y
sudo apt install -y git unzip curl nginx postgresql postgresql-contrib \
    php8.3-fpm php8.3-cli php8.3-pgsql php8.3-mbstring php8.3-xml php8.3-curl \
    php8.3-zip php8.3-intl php8.3-bcmath php8.3-gd \
    python3 python3-venv python3-dev build-essential \
    tesseract-ocr tesseract-ocr-spa \
    certbot python3-certbot-nginx ufw

# Composer (gestor de paquetes de PHP), instalador oficial
curl -sS https://getcomposer.org/installer | php
sudo mv composer.phar /usr/local/bin/composer
composer --version
```

> Si el servidor no puede salir a `getcomposer.org`, usa el paquete de Ubuntu: `sudo apt install -y composer` (versión 2.7, suficiente).

**Salida a internet (HTTPS, puerto 443) que necesita el servidor.** Muchas redes institucionales la restringen; pide que se permita:

| Destino | Cuándo | Para qué |
|---|---|---|
| `getcomposer.org` | Instalación | Instalador de Composer (o usar `apt`). |
| `repo.packagist.org`, `github.com`, `codeload.github.com` | Instalación y actualizaciones | Paquetes de PHP (`composer install`) y el código del proyecto (`git clone`/`pull`). |
| `pypi.org`, `files.pythonhosted.org` | Instalación y actualizaciones | Paquetes de Python (`pip install`). |
| Mirrors de Ubuntu | Siempre | `apt` y actualizaciones de seguridad. |
| Sitios oficiales de las fuentes (secihti.mx, tecnm.mx, ciencia.yucatan.gob.mx, comexus.org.mx, dgesui.ses.sep.gob.mx, dof.gob.mx…) y `news.google.com` | **Siempre** (cada 6 h) | El motor lee las convocatorias. Sin esta salida el ciclo corre pero no encuentra nada. |
| Servidor SMTP institucional | Siempre | Correos de «olvidé mi contraseña». |
| Let's Encrypt (`acme-v02.api.letsencrypt.org`) | Al crear y renovar el certificado | HTTPS (paso 9). |

Comprobación rápida:

```bash
for h in getcomposer.org repo.packagist.org github.com pypi.org files.pythonhosted.org www.secihti.mx news.google.com; do
  printf "%-26s " "$h"; curl -s -o /dev/null -m 10 -w "%{http_code}\n" "https://$h/" || echo "SIN SALIDA"; done
```

Cualquier código (200, 301, 403…) significa que hay salida; `000` o «SIN SALIDA» significa que está bloqueado.

Si el servidor no tiene swap (`free -h` muestra `Swap: 0B`):

```bash
sudo fallocate -l 2G /swapfile && sudo chmod 600 /swapfile
sudo mkswap /swapfile && sudo swapon /swapfile
echo '/swapfile none swap sw 0 0' | sudo tee -a /etc/fstab
```

---

## 3. Usuario del sistema y código

Todo corre con un usuario sin privilegios llamado `radar`.

```bash
sudo adduser --system --group --no-create-home --home /opt/proyec-radar --shell /bin/bash radar
sudo git clone https://github.com/carlosismael1416-max/Plataforma-Convocatorias. /opt/proyec-radar
sudo chown -R radar:radar /opt/proyec-radar
ls /opt/proyec-radar      # debe mostrar: extractor  servidor  web
```

> El **punto final** de la URL es parte del nombre del repositorio (`Plataforma-Convocatorias.`); no lleva `.git`. Sin ese punto GitHub responde *repository not found*. El repositorio es público; no pide usuario ni contraseña.

> La web y el extractor deben quedar **uno junto al otro** (`/opt/proyec-radar/web` y `/opt/proyec-radar/extractor`): la web lee el reporte del ciclo en `../extractor/`.

---

## 4. Base de datos

### 4.1 Contraseñas

Genera tres contraseñas (una por usuario de la base) y dos tokens, y guárdalos en un lugar seguro:

```bash
for u in CLAVE_WEB CLAVE_MOTOR CLAVE_API TOKEN_CONSULTA TOKEN_INTERNO; do
  echo "$u: $(openssl rand -base64 32 | tr -d '/+=')"; done
```

- `TOKEN_CONSULTA`: lo usan los sistemas externos para la API pública `/api/v1`.
- `TOKEN_INTERNO`: solo entre la web y el motor (lanzar descargas, analizar PDF…). **Debe ser distinto** del de consulta; si son iguales, el motor bloquea el control.

### 4.2 Crear usuarios y base (1.ª corrida del script)

```bash
sudo cat /opt/proyec-radar/servidor/permisos_postgresql.sql | sudo -u postgres psql -v ON_ERROR_STOP=1 \
     -v base=proyec_radar -v clave_web='<CLAVE_WEB>' -v clave_motor='<CLAVE_MOTOR>' -v clave_api='<CLAVE_API>' -f -
```

Debe terminar con: *«Usuarios y base listos. La base aún no tiene tablas…»*.

### 4.3 Restaurar la base limpia (con `radar_web`)

Sube el archivo `.sql` del Drive al servidor (por ejemplo a `/tmp/`) y:

```bash
PGPASSWORD='<CLAVE_WEB>' psql -h 127.0.0.1 -U radar_web -d proyec_radar -v ON_ERROR_STOP=1 \
     -f /tmp/convocatorias_itsva_instalacion_limpia_2026-12-14.sql
rm /tmp/convocatorias_itsva_instalacion_limpia_2026-12-14.sql
```

### 4.4 Dar los permisos (2.ª corrida del script)

Repite **exactamente** el comando del paso 4.2. Ahora termina con un resumen:

```
 radar_api                 |  3
 radar_api (por columna)   |  6
 radar_motor               | 14
 radar_motor (por columna) | 19
```

> PostgreSQL de Ubuntu ya escucha solo en `localhost`. No cambies `listen_addresses` ni abras el puerto 5432.

---

## 5. Web (Laravel)

```bash
cd /opt/proyec-radar/web
sudo -u radar cp .env.example .env
sudo -u radar nano .env
```

Cambia estos valores en `web/.env`:

```ini
APP_NAME="Proyec Radar"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://<tu-dominio>
LOG_LEVEL=warning

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=proyec_radar
DB_USERNAME=radar_web
DB_PASSWORD=<CLAVE_WEB>

EXTRACTOR_API_URL=http://127.0.0.1:8001
EXTRACTOR_TOKEN_INTERNO=<TOKEN_INTERNO>

SESSION_SECURE_COOKIE=true

# Correo para «olvidé mi contraseña» (datos del correo institucional)
MAIL_MAILER=smtp
MAIL_HOST=<servidor-smtp>
MAIL_PORT=587
MAIL_USERNAME=<usuario>
MAIL_PASSWORD=<contraseña>
MAIL_FROM_ADDRESS=<no-responder@itsva.edu.mx>
```

Luego:

```bash
sudo -u radar composer install --no-dev --optimize-autoloader
sudo -u radar php artisan key:generate --force
sudo -u radar php artisan migrate --force        # con la base limpia no hay nada pendiente
sudo -u radar php artisan optimize
sudo chmod 600 .env
```

### PHP-FPM

```bash
sudo cp /opt/proyec-radar/servidor/php-fpm-proyec-radar.conf /etc/php/8.3/fpm/pool.d/proyec-radar.conf
sudo systemctl restart php8.3-fpm
```

---

## 6. Extractor (Python)

```bash
cd /opt/proyec-radar/extractor
sudo -u radar python3 -m venv .venv
sudo -u radar .venv/bin/pip install --upgrade pip
sudo -u radar .venv/bin/pip install -r requirements.txt
sudo -u radar cp .env.example .env
sudo -u radar nano .env
```

Valores de `extractor/.env`:

```ini
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=proyec_radar
DB_USERNAME=radar_motor
DB_PASSWORD=<CLAVE_MOTOR>

# API pública de consulta (/api/v1)
API_CONSULTA_TOKEN=<TOKEN_CONSULTA>
API_DB_USERNAME=radar_api
API_DB_PASSWORD=<CLAVE_API>

# Control del motor: el mismo valor que en web/.env (distinto del de consulta)
EXTRACTOR_TOKEN_INTERNO=<TOKEN_INTERNO>

# Respaldo diario: necesita leer todas las tablas
RESPALDO_DB_USERNAME=radar_web
RESPALDO_DB_PASSWORD=<CLAVE_WEB>
```

```bash
sudo chmod 600 .env
sudo chmod +x scripts/respaldar_bd.sh
sudo mkdir -p /var/backups/proyec-radar && sudo chown radar:radar /var/backups/proyec-radar
```

---

## 7. Permisos de archivos y servicios

### 7.1 Permisos de archivos (sin 777)

**Qué archivos hay y quién los usa:**

| Archivo | Lo escribe | Lo lee / sirve |
|---|---|---|
| PDF y anexos de las convocatorias | **Nadie los guarda en disco.** El motor solo guarda la dirección del documento oficial (`url_archivo`) y lee los PDF en memoria para analizarlos. | El usuario los abre desde el sitio oficial. |
| Archivos que suben los usuarios (evidencias, láminas, PDF de propuestas) en `web/storage/app/private` | Laravel (PHP-FPM) | Laravel los entrega con permisos de la aplicación (no Nginx directo). |
| Temporales de subida `web/storage/app/tmp` | Laravel | El mantenimiento del motor borra los de más de 24 h. |
| Reporte del ciclo `extractor/ciclo_automatico_ultimo.json` | Motor | El Dashboard del administrador. |
| `web/public` (CSS, JS, logos) | — | Nginx los sirve directo. |

**Cómo se resuelve sin permisos abiertos:** PHP-FPM corre con un *pool* propio como el usuario `radar` (paso 5), **el mismo** que el motor. Así la web y el motor comparten los archivos de arriba sin abrir permisos a nadie más. Nginx (`www-data`) no ejecuta PHP: solo necesita leer `web/public` y conectarse al socket de PHP-FPM (que ya es de `www-data`, modo 660).

```bash
sudo usermod -aG radar www-data                        # Nginx entra al grupo radar…
sudo chown -R radar:radar /opt/proyec-radar
sudo chmod -R u+rwX,go-rwx /opt/proyec-radar           # todo: solo radar
sudo chmod g+x /opt/proyec-radar /opt/proyec-radar/web # …puede atravesar hasta web/
sudo chmod -R g+rX /opt/proyec-radar/web/public        # …y leer solo web/public
sudo chmod 600 /opt/proyec-radar/web/.env /opt/proyec-radar/extractor/.env
sudo systemctl restart nginx
```

Resultado: `.env`, `storage`, `bootstrap/cache` y todo el extractor quedan en `700/600` (solo `radar`); `web/public` en `750/640` (radar y Nginx); nadie más puede ni listar `/opt/proyec-radar` (`710`). Los servicios del motor usan `UMask=0027`, así que lo que creen después no queda visible para otros usuarios.

Comprueba:

```bash
sudo -u www-data cat /opt/proyec-radar/web/public/images/proyec-radar-icono.png > /dev/null && echo "Nginx lee public: OK"
sudo -u www-data cat /opt/proyec-radar/web/.env 2>/dev/null || echo "Nginx NO lee .env: OK"
sudo -u www-data ls /opt/proyec-radar/web/storage 2>/dev/null || echo "Nginx NO entra a storage: OK"
```

> Si tu servidor **obliga** a que PHP-FPM corra como `www-data`: no uses 777. Crea un grupo común (`sudo groupadd radar-archivos`, agrega `radar` y `www-data`), asígnalo a `web/storage`, `web/bootstrap/cache` y al reporte del ciclo con `chgrp -R radar-archivos …`, ponles `chmod -R g+rwX` y `chmod g+s` en las carpetas (los archivos nuevos heredan el grupo), y usa `UMask=0007` en los servicios.

### 7.2 Servicios y temporizadores

```bash
sudo cp /opt/proyec-radar/servidor/systemd/* /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable --now proyec-radar-api.service
sudo systemctl enable --now proyec-radar-ciclo.timer proyec-radar-respaldo.timer
```

Comprueba:

```bash
systemctl status proyec-radar-api --no-pager          # active (running)
curl -s -H "X-Token-Interno: <TOKEN_INTERNO>" http://127.0.0.1:8001/health   # {"status":"ok",...}
curl -s -o /dev/null -w '%{http_code}\n' http://127.0.0.1:8001/health            # 401: sin token interno no
systemctl list-timers 'proyec-radar*'                 # ciclo y respaldo programados
```

---

## 8. Nginx

```bash
sudo cp /opt/proyec-radar/servidor/nginx-proyec-radar.conf /etc/nginx/sites-available/proyec-radar
sudo sed -i 's/radar.ejemplo.edu.mx/<tu-dominio>/' /etc/nginx/sites-available/proyec-radar
sudo ln -s /etc/nginx/sites-available/proyec-radar /etc/nginx/sites-enabled/
sudo rm -f /etc/nginx/sites-enabled/default
sudo nginx -t && sudo systemctl reload nginx
```

### Qué publica Nginx y qué no

- **Publica** la web y, del extractor, **solo** `/api/v1/` (consulta de solo lectura, solo `GET`, con su token).
- **No publica** el control del motor (descarga inicial, ejecutar una fuente, procesar un descubrimiento, analizar PDF/URL, `/health`, `/docs`). Ese control tiene **tres candados**:
  1. Nginx no tiene ninguna `location` hacia esas rutas: van a Laravel.
  2. El motor rechaza (403) cualquier petición de control que no venga directo de `127.0.0.1` o que traiga encabezados de proxy (`X-Forwarded-For`…), es decir, todo lo que pasa por Nginx.
  3. El motor exige `X-Token-Interno` (`EXTRACTOR_TOKEN_INTERNO`), distinto del token de consulta. Nginx borra ese encabezado si un cliente lo manda.

### Límite de peticiones a `/api/v1/`

Solo la API se limita; la navegación de la web no:

| Límite | Valor | Para qué |
|---|---|---|
| Por IP | 5 peticiones/s, ráfagas de hasta 10 | Un cliente no puede acaparar la base. |
| Conexiones simultáneas por IP | 5 | Evita muchas consultas lentas a la vez. |
| Total (todos los clientes) | 30 peticiones/s | Tope para PostgreSQL aunque sean muchas IP. |
| Tiempo máximo por consulta | 15 s (`statement_timeout` de `radar_api`) | Una consulta pesada no se queda ocupando la base. |

Al pasarse, la API responde **429**. Para ajustarlos, cambia `rate`, `burst` y `limit_conn` en `/etc/nginx/sites-available/proyec-radar` y luego `sudo nginx -t && sudo systemctl reload nginx`.

Comprueba desde **otra computadora**:

```bash
curl -s -o /dev/null -w '%{http_code}\n' -X POST https://<tu-dominio>/carga-inicial          # nunca llega al motor
curl -s -o /dev/null -w '%{http_code}\n' https://<tu-dominio>/docs                           # nunca llega al motor
for i in $(seq 30); do curl -s -o /dev/null -w '%{http_code}\n' -H "Authorization: Bearer <TOKEN_CONSULTA>" \
  https://<tu-dominio>/api/v1/categorias; done | sort | uniq -c                               # algunos 200 y el resto 429
```

---

## 9. HTTPS y firewall

```bash
sudo certbot --nginx -d <tu-dominio>        # certificado gratuito; se renueva solo

sudo ufw allow OpenSSH
sudo ufw allow 'Nginx Full'
sudo ufw enable
sudo ufw status                               # solo 22, 80 y 443
```

---

## 10. Primer ingreso

1. Abre `https://<tu-dominio>/login` y entra con `admin@itsva.local` y la contraseña inicial.
2. **Cambia la contraseña de inmediato** en *Mi perfil*.
3. En el **Dashboard** aparece la tarjeta **Descarga inicial de convocatorias 2025 – 2026**:
   - Marca las fuentes que quieras y pulsa **Iniciar descarga**. Corre en segundo plano (con las 4 fuentes oficiales tardó unos 40 min en la prueba) y llega una notificación al terminar.
   - O pulsa **Omitir**: el ciclo de cada 6 h irá trayendo lo nuevo.
4. Da de alta los departamentos y los usuarios (docentes y directivos).

---

## 11. Usar la API de consulta

Todas las peticiones llevan el token:

```bash
TOKEN='<TOKEN_CONSULTA>'
curl -s -H "Authorization: Bearer $TOKEN" "https://<tu-dominio>/api/v1/convocatorias?q=innovacion&por_pagina=5"
```

| Ruta | Qué devuelve |
|---|---|
| `GET /api/v1/convocatorias` | Vigentes (lo mismo que ve el docente). Parámetros: `q` (texto, sin importar acentos), `estado=vigentes\|historial\|todas`, `categoria_id`, `organismo_id`, `pagina`, `por_pagina` (máx. 50). |
| `GET /api/v1/convocatorias/{id}` | Detalle con requisitos y documentos (solo publicadas). |
| `GET /api/v1/categorias` | Categorías activas. |
| `GET /api/v1/organismos` | Organismos activos. |
| `GET /api/v1/fuentes` | Fuentes oficiales activas. |

Respuestas: `401` sin token o con token incorrecto; `503` si `API_CONSULTA_TOKEN` está vacío (API apagada); `429` al pasar el límite (5 por segundo por IP, ver paso 8); `403` con cualquier método que no sea `GET`.

Para cambiar el token: edita `extractor/.env` y `sudo systemctl restart proyec-radar-api`.

---

## 12. Actualizar a una versión nueva

```bash
sudo -u radar bash -c 'cd /opt/proyec-radar && git pull \
  && cd web && composer install --no-dev --optimize-autoloader && php artisan migrate --force && php artisan optimize \
  && cd ../extractor && .venv/bin/pip install -r requirements.txt'
# Vuelve a aplicar los permisos de archivos (bloque del paso 7.1).
sudo cat /opt/proyec-radar/servidor/permisos_postgresql.sql | sudo -u postgres psql -v ON_ERROR_STOP=1 \
     -v base=proyec_radar -v clave_web='<CLAVE_WEB>' -v clave_motor='<CLAVE_MOTOR>' -v clave_api='<CLAVE_API>' -f -
sudo systemctl restart php8.3-fpm proyec-radar-api
```

> Volver a correr el script de permisos después de cada migración garantiza que el motor y la API sigan teniendo acceso a lo que necesitan (y a nada más).

> **Servidores instalados antes del 14-dic-2026:** instala una vez la extensión GD de PHP (la usan los PDF con imágenes, como los logos de las propuestas): `sudo apt install -y php8.3-gd && sudo systemctl restart php8.3-fpm`.

---

## 13. Respaldos

- Diario a las 03:30 en `/var/backups/proyec-radar/diario/` (7 días) y `semanal/` (4 semanas).
- Respaldo manual: `sudo systemctl start proyec-radar-respaldo`.
- Restaurar en una base vacía:

```bash
PGPASSWORD='<CLAVE_WEB>' pg_restore -h 127.0.0.1 -U radar_web --clean --if-exists --no-owner \
     -d proyec_radar /var/backups/proyec-radar/diario/<archivo>.dump
# y vuelve a correr el script de permisos
```

Copia los respaldos fuera del servidor de vez en cuando (Drive institucional o disco externo).

---

## 14. Consumo medido (8-dic-2026)

| Situación | CPU | Memoria |
|---|---|---|
| Web en uso normal | bajo | ~40–60 MB por proceso de PHP (máx. 8) |
| Ciclo cada 6 h | ~15–20 % de un núcleo | hasta ~600 MB durante el ciclo |
| Descarga inicial (4 fuentes) | ~17 % de un núcleo en promedio | pico ~630 MB; se libera entre rondas |

Con 2 GB de RAM + swap alcanza. El motor corre con prioridad baja (`nice`) para que la web siempre responda primero.

---

## 15. Problemas comunes

| Síntoma | Revisa |
|---|---|
| Error 502 en la web | `sudo systemctl status php8.3-fpm` y que exista `/run/php/proyec-radar.sock`. |
| «Motor de extracción no disponible» | `systemctl status proyec-radar-api` y `journalctl -u proyec-radar-api -n 50`. |
| El Dashboard dice que el ciclo no corre | `systemctl list-timers 'proyec-radar*'` y `journalctl -u proyec-radar-ciclo -n 100`. |
| `permission denied for table …` en la bitácora | Se agregó una tabla en una migración nueva: vuelve a correr el script de permisos (y, si el motor la necesita, agrégala al script). |
| No llegan los correos de «olvidé mi contraseña» | Los datos `MAIL_*` de `web/.env`; luego `php artisan optimize`. |
| La API responde 401 | El encabezado debe ser exactamente `Authorization: Bearer <TOKEN_CONSULTA>`. |
| La API responde 429 | Se pasó el límite de peticiones (paso 8). Espera un segundo o ajusta los límites. |
| Botones del motor dicen «no disponible» y el log del motor muestra 401 | `EXTRACTOR_TOKEN_INTERNO` debe ser idéntico en `web/.env` y `extractor/.env` (luego `php artisan optimize` y reiniciar `proyec-radar-api`). |
| El motor responde 503 «debe ser distinto» | `EXTRACTOR_TOKEN_INTERNO` y `API_CONSULTA_TOKEN` son iguales: genera uno nuevo. |
| Error 500 «Permission denied» en `storage` | Vuelve a correr el bloque de permisos del paso 7.1 (algo se creó con otro usuario, p. ej. con `sudo php artisan`). Usa siempre `sudo -u radar`. |
