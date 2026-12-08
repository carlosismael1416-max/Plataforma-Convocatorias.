# Guía de instalación de Proyec Radar en un servidor

Plataforma de búsqueda de convocatorias del Instituto Tecnológico Superior
de Valladolid. Esta guía instala todo en **un solo servidor Ubuntu 24.04**,
paso a paso. Los comandos se copian tal cual; lo que va entre `<…>` se
cambia por el valor real.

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
   Web Laravel (PHP-FPM)  ── HTTP interno ──►  extractor: rutas internas
     usuario BD: radar_web                      (lanzar descargas, analizar PDF…)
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
- El archivo de la base limpia: `convocatorias_itsva_instalacion_limpia_2026-12-04.sql` (carpeta **Base de Datos** del Drive del proyecto).
- La contraseña del administrador inicial (`admin@itsva.local`). Se entrega aparte; **no** está en el repositorio.

---

## 2. Paquetes del sistema

```bash
sudo apt update && sudo apt upgrade -y
sudo apt install -y git unzip curl nginx postgresql postgresql-contrib \
    php8.3-fpm php8.3-cli php8.3-pgsql php8.3-mbstring php8.3-xml php8.3-curl \
    php8.3-zip php8.3-intl php8.3-bcmath \
    python3 python3-venv python3-dev build-essential \
    tesseract-ocr tesseract-ocr-spa \
    certbot python3-certbot-nginx ufw

# Composer (gestor de paquetes de PHP)
curl -sS https://getcomposer.org/installer | php
sudo mv composer.phar /usr/local/bin/composer
```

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
sudo git clone https://github.com/carlosismael1416-max/Plataforma-Convocatorias..git /opt/proyec-radar
sudo chown -R radar:radar /opt/proyec-radar
ls /opt/proyec-radar      # debe mostrar: extractor  servidor  web
```

> La web y el extractor deben quedar **uno junto al otro** (`/opt/proyec-radar/web` y `/opt/proyec-radar/extractor`): la web lee el reporte del ciclo en `../extractor/`.

---

## 4. Base de datos

### 4.1 Contraseñas

Genera tres contraseñas (una por usuario) y guárdalas en un lugar seguro:

```bash
for u in web motor api; do echo "$u: $(openssl rand -base64 24 | tr -d '/+=')"; done
```

### 4.2 Crear usuarios y base (1.ª corrida del script)

```bash
cd /opt/proyec-radar
sudo -u postgres psql -v ON_ERROR_STOP=1 -v base=proyec_radar \
     -v clave_web='<CLAVE_WEB>' -v clave_motor='<CLAVE_MOTOR>' -v clave_api='<CLAVE_API>' \
     -f servidor/permisos_postgresql.sql
```

Debe terminar con: *«Usuarios y base listos. La base aún no tiene tablas…»*.

### 4.3 Restaurar la base limpia (con `radar_web`)

Sube el archivo `.sql` del Drive al servidor (por ejemplo a `/tmp/`) y:

```bash
PGPASSWORD='<CLAVE_WEB>' psql -h 127.0.0.1 -U radar_web -d proyec_radar -v ON_ERROR_STOP=1 \
     -f /tmp/convocatorias_itsva_instalacion_limpia_2026-12-04.sql
rm /tmp/convocatorias_itsva_instalacion_limpia_2026-12-04.sql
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

# API de consulta (/api/v1). Genera el token con:
#   python3 -c "import secrets; print(secrets.token_urlsafe(32))"
API_CONSULTA_TOKEN=<TOKEN>
API_DB_USERNAME=radar_api
API_DB_PASSWORD=<CLAVE_API>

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

## 7. Servicios y temporizadores

```bash
sudo cp /opt/proyec-radar/servidor/systemd/* /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable --now proyec-radar-api.service
sudo systemctl enable --now proyec-radar-ciclo.timer proyec-radar-respaldo.timer
```

Comprueba:

```bash
systemctl status proyec-radar-api --no-pager          # active (running)
curl -s http://127.0.0.1:8001/health                  # {"status":"ok",...}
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

Nginx publica la web y **solo** `/api/v1/` del extractor. Las rutas internas del extractor (lanzar descargas, analizar archivos) siguen únicamente en `127.0.0.1`.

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
TOKEN='<TOKEN>'
curl -s -H "Authorization: Bearer $TOKEN" "https://<tu-dominio>/api/v1/convocatorias?q=innovacion&por_pagina=5"
```

| Ruta | Qué devuelve |
|---|---|
| `GET /api/v1/convocatorias` | Vigentes (lo mismo que ve el docente). Parámetros: `q` (texto, sin importar acentos), `estado=vigentes\|historial\|todas`, `categoria_id`, `organismo_id`, `pagina`, `por_pagina` (máx. 50). |
| `GET /api/v1/convocatorias/{id}` | Detalle con requisitos y documentos (solo publicadas). |
| `GET /api/v1/categorias` | Categorías activas. |
| `GET /api/v1/organismos` | Organismos activos. |
| `GET /api/v1/fuentes` | Fuentes oficiales activas. |

Respuestas: `401` sin token o con token incorrecto; `503` si `API_CONSULTA_TOKEN` está vacío (API apagada); máximo 10 peticiones por segundo por IP.

Para cambiar el token: edita `extractor/.env` y `sudo systemctl restart proyec-radar-api`.

---

## 12. Actualizar a una versión nueva

```bash
cd /opt/proyec-radar
sudo -u radar git pull
cd web && sudo -u radar composer install --no-dev --optimize-autoloader \
  && sudo -u radar php artisan migrate --force && sudo -u radar php artisan optimize
cd ../extractor && sudo -u radar .venv/bin/pip install -r requirements.txt
cd .. && sudo -u postgres psql -v ON_ERROR_STOP=1 -v base=proyec_radar \
     -v clave_web='<CLAVE_WEB>' -v clave_motor='<CLAVE_MOTOR>' -v clave_api='<CLAVE_API>' \
     -f servidor/permisos_postgresql.sql
sudo systemctl restart php8.3-fpm proyec-radar-api
```

> Volver a correr el script de permisos después de cada migración garantiza que el motor y la API sigan teniendo acceso a lo que necesitan (y a nada más).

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
| La API responde 401 | El encabezado debe ser exactamente `Authorization: Bearer <token>`. |
