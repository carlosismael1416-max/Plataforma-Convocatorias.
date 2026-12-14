# Instalar Proyec Radar paso a paso (guía para principiantes)

Esta guía es para alguien que **nunca ha administrado un servidor**. No
necesitas saber programar: solo copiar, pegar y revisar que cada paso
salga bien antes de seguir.

Al terminar tendrás Proyec Radar funcionando en internet, con su
dirección propia (por ejemplo `https://radar.itsva.edu.mx`), con candado
de seguridad (HTTPS), respaldos diarios y el motor que busca
convocatorias cada 6 horas.

**Tiempo aproximado:** 1 hora, sin contar la descarga inicial de
convocatorias (opcional, unos 40 minutos que corren solos).

> Existe también una guía técnica, [`GUIA_INSTALACION.md`](GUIA_INSTALACION.md),
> con el mismo procedimiento explicado para personal de sistemas. Esta
> guía hace lo mismo, pero con más explicación y con los comandos ya
> preparados para que casi no tengas que escribir nada.

---

## Antes de empezar: lo que necesitas tener a la mano

Pide estos datos al área de sistemas (o a quien te dio el servidor) y
anótalos:

| Dato | Ejemplo | Para qué |
|---|---|---|
| **Dirección IP del servidor** | `148.208.10.25` | Para conectarte a él. |
| **Usuario y contraseña del servidor** | `itsva` / `********` | Para entrar. El usuario debe poder usar `sudo` (permisos de administrador). |
| **Dominio** ya apuntando a esa IP | `radar.itsva.edu.mx` | La dirección web del sistema. Sistemas debe crear un registro **DNS tipo A** del dominio hacia la IP del servidor. |
| **Archivo de la base limpia** | `convocatorias_itsva_instalacion_limpia_2026-12-14.sql` | Descárgalo del Drive del proyecto (carpeta *Base de Datos*) a tu computadora, en *Descargas*. |
| **Contraseña inicial del administrador** (`admin@itsva.local`) | — | Se entrega aparte. No está en esta guía ni en el repositorio. |
| *(Opcional)* Datos del correo institucional (SMTP) | servidor, puerto, usuario, contraseña | Para que funcione «olvidé mi contraseña». Se puede configurar después. |

**El servidor** debe ser **Ubuntu Server 24.04** recién instalado, con al
menos **2 GB de RAM**, 2 procesadores y 20 GB de disco.

---

## Cómo se usa esta guía

- Cada paso dice primero **qué hace** y luego trae un recuadro gris con
  los **comandos**. Copia el recuadro **completo** (todas sus líneas) y
  pégalo en la ventana negra del servidor. Luego presiona **Enter**.
- **Cómo pegar** en la ventana del servidor:
  - Windows (PowerShell o Terminal): **clic derecho** o `Ctrl + V`.
  - Mac: `Cmd + V`.
- Si un recuadro dice **«cambia …»**, cambia **solo** ese texto antes de
  presionar Enter. Salvo en el paso 7, **no tendrás que escribir
  contraseñas a mano**: la guía las crea y las guarda por ti.
- Después de cada paso hay un apartado **✅ Salió bien si…**. Si no ves
  eso, **no sigas**: ve a la sección [Si algo sale mal](#si-algo-sale-mal).
- Algunos comandos tardan varios minutos y muestran mucho texto. Es
  normal. Espera a que vuelva a aparecer la línea que termina en `#`
  (se llama *prompt* y significa «listo para el siguiente comando»).
- Cuando la guía te pida editar un archivo se usa **nano**, un editor muy
  sencillo dentro de la ventana negra:
  - Muévete con las **flechas** del teclado (el ratón no funciona).
  - Para **guardar**: `Ctrl + O` y luego **Enter**.
  - Para **salir**: `Ctrl + X`.

---

## Paso 1. Conectarte al servidor (SSH)

**Qué es:** SSH es una forma segura de controlar el servidor desde tu
computadora, escribiendo comandos en una ventana de texto. Todo lo que
escribas ahí se ejecuta **en el servidor**, no en tu computadora.

1. En tu computadora abre:
   - **Windows:** menú Inicio → escribe `PowerShell` → ábrelo.
   - **Mac:** abre la aplicación **Terminal**.
2. Escribe esto (cambia `usuario` y la IP por tus datos) y presiona Enter:

```bash
ssh usuario@148.208.10.25
```

3. La primera vez pregunta *«Are you sure you want to continue
   connecting?»*. Escribe `yes` y Enter.
4. Escribe la contraseña del servidor y Enter. **Mientras la escribes no
   se ve nada en pantalla** (ni asteriscos): es normal, escríbela completa.

✅ **Salió bien si** aparece un mensaje de bienvenida de Ubuntu y una
línea parecida a `usuario@servidor:~$`.

---

## Paso 2. Volverte administrador

**Qué es:** casi todos los pasos necesitan permisos de administrador
(«root»). Con este comando los obtienes para toda la sesión, y así no
tienes que escribir `sudo` en cada línea.

```bash
sudo -i
```

Te pide **otra vez la contraseña del servidor** (tampoco se ve al escribirla).

✅ **Salió bien si** la línea ahora termina en `#`, por ejemplo
`root@servidor:~#`.

> **Importante:** si cierras la ventana o se corta la conexión, al volver
> repite el **paso 1** y el **paso 2** y sigue donde te quedaste.

---

## Paso 3. Revisar que el servidor es el correcto

**Qué es:** confirmamos la versión de Ubuntu, la memoria y el disco.

```bash
lsb_release -d; free -h | head -2; df -h / | tail -1
```

✅ **Salió bien si:**
- Dice `Ubuntu 24.04` (cualquier `24.04.x`).
- En la fila `Mem:` la primera cifra es de al menos `1.9Gi`.
- En la última línea, la columna de disco libre (`Avail`) es de al menos `15G`.

---

## Paso 4. Instalar los programas que necesita el sistema

**Qué es:** Ubuntu instala programas con `apt` (como una tienda de
aplicaciones). Aquí se instalan:

- **Nginx:** recibe a los visitantes de la página.
- **PostgreSQL:** la base de datos.
- **PHP:** el lenguaje en que está hecha la página.
- **Python:** el lenguaje del motor que busca convocatorias.
- **Tesseract:** lee el texto de los PDF escaneados.
- **Certbot:** consigue el candado HTTPS gratis.
- **ufw:** el *firewall*, que cierra las puertas que no se usan.
- **Composer:** instala las piezas de PHP.

Tarda entre 3 y 10 minutos.

```bash
apt update && apt upgrade -y
apt install -y git unzip curl openssl nginx postgresql postgresql-contrib \
    php8.3-fpm php8.3-cli php8.3-pgsql php8.3-mbstring php8.3-xml php8.3-curl \
    php8.3-zip php8.3-intl php8.3-bcmath php8.3-gd \
    python3 python3-venv python3-dev build-essential \
    tesseract-ocr tesseract-ocr-spa \
    certbot python3-certbot-nginx ufw composer
```

> Si durante la instalación aparece una pantalla morada o azul
> preguntando qué servicios reiniciar, presiona **Enter** para aceptar.

Revisa que todo quedó instalado:

```bash
php -v | head -1; psql --version; python3 --version; nginx -v; composer --version 2>/dev/null | head -1; tesseract --list-langs 2>/dev/null | grep spa; php -m | grep -x gd
```

✅ **Salió bien si** ves, en este orden: `PHP 8.3…`, `psql (PostgreSQL) 16…`,
`Python 3.12…`, `nginx version…`, `Composer version 2…`, `spa` y `gd`.

---

## Paso 5. Revisar que el servidor puede salir a internet

**Qué es:** el servidor necesita descargar piezas del sistema y, sobre
todo, visitar los sitios oficiales de convocatorias. En muchas
instituciones la red bloquea sitios; este comando lo revisa.

```bash
for h in repo.packagist.org github.com pypi.org files.pythonhosted.org www.secihti.mx www.tecnm.mx news.google.com acme-v02.api.letsencrypt.org; do
  printf "%-32s " "$h"; curl -s -o /dev/null -m 10 -w "%{http_code}\n" "https://$h/" || echo "BLOQUEADO"; done
```

✅ **Salió bien si** cada sitio muestra un número (200, 301, 403, 404…).
Cualquier número sirve: significa que hay conexión.

❌ Si alguno dice `000` o `BLOQUEADO`, pide a sistemas que **permita la
salida HTTPS (puerto 443)** a esos sitios. Sin eso, la instalación
puede fallar o el motor no encontrará convocatorias.

---

## Paso 6. Memoria de respaldo (swap)

**Qué es:** el *swap* es espacio del disco que Ubuntu usa como memoria
extra si la RAM se llena. Con 2 GB de RAM evita que el sistema se caiga
durante la búsqueda de convocatorias. El comando solo lo crea si no existe.

```bash
if swapon --show | grep -q .; then echo "Ya había swap, no se cambia nada"; else
  fallocate -l 2G /swapfile && chmod 600 /swapfile && mkswap /swapfile && swapon /swapfile \
  && echo '/swapfile none swap sw 0 0' >> /etc/fstab && echo "Swap creado"; fi
free -h | grep -i swap
```

✅ **Salió bien si** la última línea dice `Swap:` con una cifra mayor a `0B`
(por ejemplo `2.0Gi`).

---

## Paso 7. Guardar tu dominio y crear las contraseñas internas

**Qué es:** el sistema usa tres usuarios dentro de la base de datos (uno
para la página, uno para el motor y uno de solo lectura para consultas
externas) y dos claves internas. En vez de inventarlas, el servidor las
genera al azar y las guarda en un archivo que **solo el administrador
puede leer**: `/root/proyec-radar-datos.env`. Los pasos siguientes las
leen de ahí, así que no tienes que copiarlas a mano.

**7.1** Escribe tu dominio. **Cambia `radar.itsva.edu.mx` por tu dominio
real** antes de presionar Enter (sin `https://` y sin `/` al final):

```bash
D='radar.itsva.edu.mx'
F=/root/proyec-radar-datos.env; touch $F; chmod 600 $F; sed -i '/^DOMINIO=/d' $F; echo "DOMINIO=$D" >> $F; cat $F
```

Solo cambia lo que está entre comillas en la primera línea. Si te
equivocaste, vuelve a pegar el bloque con el dominio correcto: solo se
reemplaza el dominio, nada más.

**7.2** Genera las contraseñas (si ya existían, no las cambia):

```bash
F=/root/proyec-radar-datos.env
grep -q '^CLAVE_WEB=' $F || for v in CLAVE_WEB CLAVE_MOTOR CLAVE_API TOKEN_CONSULTA TOKEN_INTERNO; do
  echo "$v=$(openssl rand -hex 24)" >> $F; done
cat $F
```

✅ **Salió bien si** ves 6 líneas: `DOMINIO=` con tu dominio y cinco
líneas más (`CLAVE_WEB`, `CLAVE_MOTOR`, `CLAVE_API`, `TOKEN_CONSULTA`,
`TOKEN_INTERNO`), cada una con 48 letras y números.

> **Guarda una copia de estas 6 líneas** en un lugar seguro (por ejemplo,
> el gestor de contraseñas de tu área). `TOKEN_CONSULTA` es la llave que
> se entrega a otros sistemas que quieran consultar las convocatorias.
> **No** las mandes por correo ni las pegues en documentos compartidos.

---

## Paso 8. Descargar el programa

**Qué es:** se crea un usuario del sistema llamado `radar` (sin
contraseña y sin poder entrar por SSH) que es el que hará funcionar todo.
Luego se descarga el programa desde GitHub a la carpeta `/opt/proyec-radar`.

```bash
adduser --system --group --no-create-home --home /opt/proyec-radar --shell /bin/bash radar
git clone https://github.com/carlosismael1416-max/Plataforma-Convocatorias. /opt/proyec-radar
chown -R radar:radar /opt/proyec-radar
ls /opt/proyec-radar
```

> El **punto al final** de `Plataforma-Convocatorias.` es parte del nombre
> del repositorio; cópialo tal cual. No lleva `.git` al final. El
> repositorio es público: no pide usuario ni contraseña.

✅ **Salió bien si** la última línea muestra: `extractor  servidor  web`.

---

## Paso 9. Crear la base de datos

**Qué es:** se crea la base de datos `proyec_radar` y sus tres usuarios,
cada uno con su contraseña del paso 7.

```bash
source /root/proyec-radar-datos.env
cat /opt/proyec-radar/servidor/permisos_postgresql.sql | sudo -u postgres psql -v ON_ERROR_STOP=1 \
  -v base=proyec_radar -v clave_web="$CLAVE_WEB" -v clave_motor="$CLAVE_MOTOR" -v clave_api="$CLAVE_API" -f -
```

✅ **Salió bien si** al final dice: *«Usuarios y base listos. La base aún
no tiene tablas…»*.

---

## Paso 10. Cargar la base de datos limpia

**Qué es:** el archivo `.sql` del Drive contiene la estructura completa
del sistema, los catálogos (categorías, organismos, fuentes oficiales,
partidas presupuestales) y el usuario administrador. Primero hay que
pasarlo de tu computadora al servidor.

**10.1 Desde TU computadora** (no desde el servidor): abre **otra**
ventana de PowerShell o Terminal, **sin** conectarte al servidor, y
escribe esto. Cambia `usuario` y la IP por tus datos. En Windows, si el
archivo no está en *Descargas*, cambia también la ruta:

Windows (PowerShell):

```powershell
scp "$HOME\Downloads\convocatorias_itsva_instalacion_limpia_2026-12-14.sql" usuario@148.208.10.25:/tmp/
```

Mac:

```bash
scp ~/Downloads/convocatorias_itsva_instalacion_limpia_2026-12-14.sql usuario@148.208.10.25:/tmp/
```

Te pide la contraseña del servidor. ✅ Salió bien si muestra
`100%` junto al nombre del archivo. Ya puedes cerrar esa ventana.

**10.2 En la ventana del servidor** (la que termina en `#`):

```bash
source /root/proyec-radar-datos.env
ls -lh /tmp/convocatorias_itsva_instalacion_limpia_2026-12-14.sql && \
PGPASSWORD="$CLAVE_WEB" psql -h 127.0.0.1 -U radar_web -d proyec_radar -q -v ON_ERROR_STOP=1 \
  -f /tmp/convocatorias_itsva_instalacion_limpia_2026-12-14.sql > /dev/null && \
PGPASSWORD="$CLAVE_WEB" psql -h 127.0.0.1 -U radar_web -d proyec_radar -Atc \
  "select 'migraciones: '||count(*) from migrations union all select 'usuarios: '||count(*) from users"
```

✅ **Salió bien si** las dos últimas líneas dicen `migraciones: 60` y
`usuarios: 1`.

Borra la copia del archivo:

```bash
rm /tmp/convocatorias_itsva_instalacion_limpia_2026-12-14.sql
```

---

## Paso 11. Dar permisos a cada usuario de la base

**Qué es:** ahora que la base tiene tablas, se le dice a cada usuario
qué puede ver y qué no (por ejemplo, el motor no puede ver correos ni
contraseñas). Es el **mismo comando del paso 9**, otra vez.

```bash
source /root/proyec-radar-datos.env
cat /opt/proyec-radar/servidor/permisos_postgresql.sql | sudo -u postgres psql -v ON_ERROR_STOP=1 \
  -v base=proyec_radar -v clave_web="$CLAVE_WEB" -v clave_motor="$CLAVE_MOTOR" -v clave_api="$CLAVE_API" -f -
```

✅ **Salió bien si** al final aparece una tablita con estas cuatro filas:

```
 radar_api                 |  3
 radar_api (por columna)   |  6
 radar_motor               | 14
 radar_motor (por columna) | 19
```

---

## Paso 12. Configurar la página web

**Qué es:** la página web lee su configuración de un archivo llamado
`.env`. Este bloque lo crea con tu dominio y tus contraseñas, y después
descarga las piezas de PHP (tarda 1–3 minutos).

```bash
source /root/proyec-radar-datos.env
cd /opt/proyec-radar/web
sudo -u radar cp .env.example .env
sed -i \
  -e 's|^APP_ENV=.*|APP_ENV=production|' \
  -e 's|^APP_DEBUG=.*|APP_DEBUG=false|' \
  -e "s|^APP_URL=.*|APP_URL=https://$DOMINIO|" \
  -e 's|^LOG_LEVEL=.*|LOG_LEVEL=warning|' \
  -e 's|^DB_DATABASE=.*|DB_DATABASE=proyec_radar|' \
  -e 's|^DB_USERNAME=.*|DB_USERNAME=radar_web|' \
  -e "s|^DB_PASSWORD=.*|DB_PASSWORD=$CLAVE_WEB|" \
  .env
printf '\nEXTRACTOR_TOKEN_INTERNO=%s\nSESSION_SECURE_COOKIE=true\n' "$TOKEN_INTERNO" >> .env
sudo -u radar composer install --no-dev --optimize-autoloader
sudo -u radar php artisan key:generate --force
sudo -u radar php artisan migrate --force
sudo -u radar php artisan optimize
chmod 600 .env
cp /opt/proyec-radar/servidor/php-fpm-proyec-radar.conf /etc/php/8.3/fpm/pool.d/proyec-radar.conf
systemctl restart php8.3-fpm
grep -E '^(APP_ENV|APP_URL|DB_USERNAME)=' .env; ls -l /run/php/proyec-radar.sock
```

✅ **Salió bien si:**
- `migrate` dice `Nothing to migrate` (la base ya estaba al día).
- Las últimas líneas muestran `APP_ENV=production`, `APP_URL=https://` con tu dominio y `DB_USERNAME=radar_web`.
- Aparece una línea que termina en `/run/php/proyec-radar.sock`.

> Si `composer install` termina con letras rojas que dicen `Could not
> resolve host` o `timed out`, es la red: revisa el paso 5.

---

## Paso 13. Configurar el motor de convocatorias

**Qué es:** el motor (también llamado *extractor*) está hecho en Python.
Este bloque crea su espacio de trabajo, descarga sus piezas (2–5
minutos) y crea su archivo `.env` con las contraseñas.

```bash
source /root/proyec-radar-datos.env
cd /opt/proyec-radar/extractor
sudo -u radar python3 -m venv .venv
sudo -u radar .venv/bin/pip install --upgrade pip
sudo -u radar .venv/bin/pip install -r requirements.txt
sudo -u radar cp .env.example .env
sed -i \
  -e 's|^DB_DATABASE=.*|DB_DATABASE=proyec_radar|' \
  -e 's|^DB_USERNAME=.*|DB_USERNAME=radar_motor|' \
  -e "s|^DB_PASSWORD=.*|DB_PASSWORD=$CLAVE_MOTOR|" \
  -e "s|^API_CONSULTA_TOKEN=.*|API_CONSULTA_TOKEN=$TOKEN_CONSULTA|" \
  -e "s|^EXTRACTOR_TOKEN_INTERNO=.*|EXTRACTOR_TOKEN_INTERNO=$TOKEN_INTERNO|" \
  -e 's|^API_DB_USERNAME=.*|API_DB_USERNAME=radar_api|' \
  -e "s|^API_DB_PASSWORD=.*|API_DB_PASSWORD=$CLAVE_API|" \
  -e 's|^RESPALDO_DB_USERNAME=.*|RESPALDO_DB_USERNAME=radar_web|' \
  -e "s|^RESPALDO_DB_PASSWORD=.*|RESPALDO_DB_PASSWORD=$CLAVE_WEB|" \
  .env
chmod 600 .env
chmod +x scripts/respaldar_bd.sh
mkdir -p /var/backups/proyec-radar && chown radar:radar /var/backups/proyec-radar
grep -cE '^(DB_USERNAME=radar_motor|API_DB_USERNAME=radar_api|RESPALDO_DB_USERNAME=radar_web)$' .env
```

✅ **Salió bien si** `pip install -r requirements.txt` termina con
`Successfully installed …` y el **último número es `3`**.

---

## Paso 14. Proteger los archivos

**Qué es:** se ajusta quién puede leer cada archivo. Solo el usuario
`radar` puede ver las contraseñas y los documentos que suben los
usuarios. Nginx (el que atiende a los visitantes) solo puede leer las
imágenes y estilos públicos de la página. **Nunca** uses `chmod 777`.

```bash
usermod -aG radar www-data
chown -R radar:radar /opt/proyec-radar
chmod -R u+rwX,go-rwx /opt/proyec-radar
chmod g+x /opt/proyec-radar /opt/proyec-radar/web
chmod -R g+rX /opt/proyec-radar/web/public
chmod 600 /opt/proyec-radar/web/.env /opt/proyec-radar/extractor/.env
systemctl restart nginx php8.3-fpm
sudo -u www-data cat /opt/proyec-radar/web/public/images/proyec-radar-icono.png > /dev/null && echo "1 OK: Nginx lee la carpeta pública"
sudo -u www-data cat /opt/proyec-radar/web/.env > /dev/null 2>&1 || echo "2 OK: Nginx NO lee las contraseñas"
sudo -u www-data ls /opt/proyec-radar/web/storage > /dev/null 2>&1 || echo "3 OK: Nginx NO entra a los documentos"
```

✅ **Salió bien si** ves las tres líneas `1 OK`, `2 OK` y `3 OK`.

---

## Paso 15. Encender el motor, la búsqueda automática y los respaldos

**Qué es:** se registran tres «servicios» que Ubuntu enciende solo
cada vez que el servidor arranca:

- La **API del motor**, siempre encendida.
- La **búsqueda de convocatorias**, cada 6 horas.
- El **respaldo de la base**, diario a las 3:30 a. m.

```bash
source /root/proyec-radar-datos.env
cp /opt/proyec-radar/servidor/systemd/* /etc/systemd/system/
systemctl daemon-reload
systemctl enable --now proyec-radar-api.service proyec-radar-ciclo.timer proyec-radar-respaldo.timer
sleep 8
systemctl is-active proyec-radar-api
curl -s -H "X-Token-Interno: $TOKEN_INTERNO" http://127.0.0.1:8001/health; echo
systemctl list-timers 'proyec-radar*' --no-pager | grep -c proyec-radar
```

✅ **Salió bien si:**
- La primera línea dice `active`.
- La segunda empieza con `{"status":"ok"` y contiene `"base_actualizada":true`.
- El último número es `2` (las dos tareas programadas).

---

## Paso 16. Publicar la página (Nginx)

**Qué es:** Nginx es la «puerta de entrada»: recibe a los visitantes y
les muestra la página. Se configura con tu dominio. Solo deja pasar la
página web y la consulta de convocatorias para otros sistemas; el
control del motor queda cerrado al exterior.

```bash
source /root/proyec-radar-datos.env
cp /opt/proyec-radar/servidor/nginx-proyec-radar.conf /etc/nginx/sites-available/proyec-radar
sed -i "s/radar.ejemplo.edu.mx/$DOMINIO/" /etc/nginx/sites-available/proyec-radar
ln -sf /etc/nginx/sites-available/proyec-radar /etc/nginx/sites-enabled/proyec-radar
rm -f /etc/nginx/sites-enabled/default
nginx -t && systemctl reload nginx && echo "NGINX LISTO"
```

✅ **Salió bien si** aparece `syntax is ok`, `test is successful` y al
final `NGINX LISTO`.

---

## Paso 17. Revisar el dominio y poner el candado HTTPS

**Qué es:** el candado (HTTPS) cifra lo que viaja entre el navegador y
el servidor, como las contraseñas. Lo da gratis *Let's Encrypt* y se
renueva solo. Para obtenerlo, el dominio **ya debe apuntar** a este servidor.

**17.1** Revisa que el dominio apunta aquí:

```bash
source /root/proyec-radar-datos.env
echo "El dominio apunta a:      $(getent ahostsv4 $DOMINIO | awk 'NR==1{print $1}')"
echo "La IP de este servidor es: $(curl -4 -s -m 10 https://api.ipify.org)"
```

✅ **Salió bien si** las dos IP son **iguales**. Si la primera sale
vacía o es distinta, pide a sistemas que revise el registro DNS del
dominio y espera (puede tardar hasta unas horas). No sigas hasta que coincidan.

> Si el servidor está detrás de la red interna del instituto, la
> segunda IP puede ser la pública del instituto. En ese caso, sistemas
> debe confirmar que los puertos 80 y 443 de esa IP llegan a este servidor.

**17.2** Pide el certificado:

```bash
source /root/proyec-radar-datos.env
certbot --nginx -d "$DOMINIO"
```

Certbot te hace unas preguntas en inglés:

1. *Enter email address*: escribe un correo institucional y Enter. Ahí
   avisan si algo falla con la renovación.
2. *Please read the Terms of Service…*: escribe `Y` y Enter.
3. *Would you be willing… to share your email…*: escribe `N` y Enter.

✅ **Salió bien si** dice `Successfully deployed certificate` y
`Congratulations!`.

---

## Paso 18. Cerrar las puertas que no se usan (firewall)

**Qué es:** el *firewall* bloquea todo excepto tres puertas: SSH (para
que tú sigas entrando), HTTP y HTTPS (para la página). La base de datos
y el motor quedan cerrados al exterior.

```bash
ufw allow OpenSSH
ufw allow 'Nginx Full'
ufw --force enable
ufw status
```

✅ **Salió bien si** dice `Status: active` y en la lista solo aparecen
`OpenSSH` y `Nginx Full` (cada uno puede salir dos veces: una normal y
otra con `(v6)`).

---

## Paso 19. Entrar al sistema por primera vez

1. En tu navegador abre `https://<tu dominio>/login` (por ejemplo
   `https://radar.itsva.edu.mx/login`). Debe verse el **candado** junto a
   la dirección.
2. Entra con `admin@itsva.local` y la contraseña inicial que te dieron.
3. **Cambia la contraseña de inmediato** en *Mi perfil*.
4. En el panel de inicio aparece la tarjeta **«Descarga inicial de
   convocatorias 2025 – 2026»**:
   - Marca las fuentes que quieras y pulsa **Iniciar descarga**. Corre
     sola en segundo plano (con las 4 fuentes oficiales tarda unos
     40 minutos) y te llega un aviso al terminar. Puedes cerrar el
     navegador mientras tanto.
   - O pulsa **Omitir**: el motor irá trayendo lo nuevo cada 6 horas.
5. Da de alta los departamentos y los usuarios (docentes y directivos).

✅ **Salió bien si** entras al panel y ves el menú con el logo de Proyec Radar.

---

## Paso 20 (opcional). Correo para «olvidé mi contraseña»

**Qué es:** para que el sistema pueda mandar correos necesita los datos
de una cuenta de correo. Pide a sistemas los datos **SMTP** (servidor,
puerto, usuario y contraseña).

1. Abre el archivo de configuración de la página:

```bash
nano /opt/proyec-radar/web/.env
```

2. Con las flechas baja hasta las líneas que empiezan con `MAIL_` y
   cámbialas así, con tus datos:

```ini
MAIL_MAILER=smtp
MAIL_HOST=smtp.tu-institucion.edu.mx
MAIL_PORT=587
MAIL_USERNAME=no-responder@itsva.edu.mx
MAIL_PASSWORD=la-contraseña-del-correo
MAIL_FROM_ADDRESS="no-responder@itsva.edu.mx"
```

3. Guarda con `Ctrl + O`, Enter, y sal con `Ctrl + X`.
4. Aplica el cambio:

```bash
cd /opt/proyec-radar/web && sudo -u radar php artisan optimize
```

✅ **Salió bien si**, en la página de inicio de sesión, «¿Olvidaste tu
contraseña?» con tu correo hace que te llegue un mensaje (revisa también
la carpeta de spam).

---

## ¡Listo!

Para salir del servidor escribe `exit` dos veces (la primera deja de ser
administrador y la segunda cierra la conexión).

**Lo que queda funcionando solo:**
- La búsqueda de convocatorias cada 6 horas.
- El respaldo diario en `/var/backups/proyec-radar/` (se guardan 7 diarios y 4 semanales).
- La renovación del candado HTTPS.
- Si el servidor se reinicia, todo vuelve a encender solo.

**Recomendación:** de vez en cuando copia los respaldos fuera del
servidor (por ejemplo, al Drive institucional). Para actualizar el
sistema a una versión nueva, sigue la sección 12 de
[`GUIA_INSTALACION.md`](GUIA_INSTALACION.md) o pídelo a sistemas.

---

## Si algo sale mal

| Lo que ves | Qué significa y qué hacer |
|---|---|
| `Permission denied` o `must be run as root` | No eres administrador. Haz el **paso 2** (`sudo -i`). |
| `command not found` | Falló el paso 4, o el comando se copió incompleto. Repite el paso 4 y copia el recuadro completo. |
| `Could not resolve host`, `timed out` o `000` | La red del instituto bloquea ese sitio. Revisa el **paso 5** con sistemas. |
| `repository not found` en el paso 8 | La dirección del repositorio se copió mal. Debe terminar en `Plataforma-Convocatorias.` (con el punto final). |
| `fatal: destination path '/opt/proyec-radar' already exists` | El programa ya se había descargado. Sigue con el paso 9. |
| En el paso 9 u 11: `password authentication failed` | Las contraseñas no coinciden con el archivo del paso 7. **No** vuelvas a hacer el paso 7.2. Vuelve a correr el **paso 9** (actualiza las contraseñas) y luego el paso donde estabas. |
| En el paso 10: `already exists` | La base ya se había cargado antes. Si el comando de revisión dice `migraciones: 60`, sigue al paso 11. |
| `column ... does not exist` o «Corre `php artisan migrate`» | La base no está al día. Ejecuta: `cd /opt/proyec-radar/web && sudo -u radar php artisan migrate --force` y luego el paso 11. |
| La página muestra **502 Bad Gateway** | PHP no está encendido. Ejecuta: `systemctl restart php8.3-fpm` y revisa con `systemctl status php8.3-fpm --no-pager`. |
| La página muestra **500** | Ejecuta `tail -n 30 /opt/proyec-radar/web/storage/logs/laravel-*.log` y manda ese texto a sistemas o al equipo de desarrollo. Si dice `Permission denied`, repite el **paso 14**. |
| En el panel: «Motor de extracción no disponible» | Ejecuta `systemctl restart proyec-radar-api` y espera 10 segundos. Si sigue igual: `journalctl -u proyec-radar-api -n 50 --no-pager` y manda el texto. |
| Certbot: `Timeout during connect` o `NXDOMAIN` | El dominio no apunta a este servidor o los puertos 80/443 están cerrados. Revisa el **paso 17.1** con sistemas. |
| Se cortó la conexión a mitad de un paso | Vuelve a conectarte (**pasos 1 y 2**) y repite **el paso completo** donde estabas. Todos los pasos se pueden repetir sin problema. **Nunca borres** `/root/proyec-radar-datos.env`: ahí están las contraseñas que ya usa el sistema. |

**Para pedir ayuda**, manda una foto o copia del texto que salió en
pantalla e indica en qué paso ibas. **Nunca** mandes el contenido de
`/root/proyec-radar-datos.env` ni de los archivos `.env`.
