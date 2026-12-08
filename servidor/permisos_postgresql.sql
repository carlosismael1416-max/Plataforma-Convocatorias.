-- =====================================================================
-- Proyec Radar: un usuario de PostgreSQL por componente
-- =====================================================================
--
--   radar_web    Web (Laravel). Dueño de la base y de las tablas; es el
--                único que corre migraciones.
--   radar_motor  Extractor (ciclo cada 6 h, descarga inicial, API
--                interna). Solo las tablas que usa; de usuarios solo ve
--                id, rol y si está activo (nunca correos ni contraseñas).
--   radar_api    API de consulta /api/v1. Solo lectura de datos públicos.
--
-- Se corre como superusuario (postgres) dos veces:
--   1.ª vez: crea los usuarios y la base vacía (a nombre de radar_web).
--   Luego se restaura la base limpia con radar_web.
--   2.ª vez: da los permisos sobre las tablas.
-- Se puede volver a correr cuando se quiera (p. ej. después de una
-- migración nueva): no duplica nada y actualiza las contraseñas.
--
--   sudo -u postgres psql -v ON_ERROR_STOP=1 \
--        -v base=proyec_radar \
--        -v clave_web='...' -v clave_motor='...' -v clave_api='...' \
--        -f servidor/permisos_postgresql.sql
--
-- Las contraseñas NO se guardan en este archivo.
-- =====================================================================

\set ON_ERROR_STOP on

-- ---------------------------------------------------------------------
-- 1. Usuarios (se crean si faltan; si existen, se actualiza la contraseña)
-- ---------------------------------------------------------------------

SELECT format('CREATE ROLE %I LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE', r)
FROM unnest(ARRAY['radar_web', 'radar_motor', 'radar_api']) AS r
WHERE NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = r)
\gexec

ALTER ROLE radar_web   WITH LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE PASSWORD :'clave_web';
ALTER ROLE radar_motor WITH LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE PASSWORD :'clave_motor';
ALTER ROLE radar_api   WITH LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE PASSWORD :'clave_api';

-- Una consulta colgada de la API no puede tener ocupada la base.
ALTER ROLE radar_api SET statement_timeout = '15s';

-- ---------------------------------------------------------------------
-- 2. Base de datos y esquema
-- ---------------------------------------------------------------------

SELECT format('CREATE DATABASE %I OWNER radar_web ENCODING ''UTF8'' TEMPLATE template0', :'base')
WHERE NOT EXISTS (SELECT 1 FROM pg_database WHERE datname = :'base')
\gexec

\connect :base

REVOKE ALL ON DATABASE :"base" FROM PUBLIC;
GRANT CONNECT, TEMPORARY ON DATABASE :"base" TO radar_web;
GRANT CONNECT ON DATABASE :"base" TO radar_motor, radar_api;

REVOKE CREATE ON SCHEMA public FROM PUBLIC;
GRANT USAGE, CREATE ON SCHEMA public TO radar_web;
GRANT USAGE ON SCHEMA public TO radar_motor, radar_api;

SELECT EXISTS (SELECT 1 FROM pg_tables WHERE schemaname = 'public' AND tablename = 'convocatorias') AS hay_tablas
\gset

\if :hay_tablas
\else
    \echo ''
    \echo 'Usuarios y base listos. La base aún no tiene tablas: restaura la base limpia'
    \echo 'con radar_web y vuelve a correr este script para dar los permisos.'
    \quit
\endif

-- Por si algo se restauró con otro usuario: todo queda a nombre de radar_web.
SELECT format('ALTER TABLE public.%I OWNER TO radar_web', tablename)
FROM pg_tables WHERE schemaname = 'public' AND tableowner <> 'radar_web'
\gexec

SELECT format('ALTER SEQUENCE public.%I OWNER TO radar_web', sequencename)
FROM pg_sequences
WHERE schemaname = 'public' AND sequenceowner <> 'radar_web'
  -- Las secuencias de columnas identity cambian junto con su tabla.
  AND NOT EXISTS (
      SELECT 1 FROM pg_depend d JOIN pg_class s ON s.oid = d.objid
      WHERE s.relname = sequencename AND d.deptype = 'i'
  )
\gexec

SELECT format('ALTER FUNCTION public.%I(%s) OWNER TO radar_web', p.proname, pg_get_function_identity_arguments(p.oid))
FROM pg_proc p JOIN pg_namespace n ON n.oid = p.pronamespace
WHERE n.nspname = 'public' AND p.proname = 'itsva_sin_acentos'
\gexec

-- Se parte de cero en cada corrida: lo que no está abajo, no se permite.
REVOKE ALL ON ALL TABLES IN SCHEMA public FROM radar_motor, radar_api;
REVOKE ALL ON ALL SEQUENCES IN SCHEMA public FROM radar_motor, radar_api;

-- Columnas sueltas (users, roles…) también se revocan una por una.
SELECT format('REVOKE ALL (%I) ON public.%I FROM radar_motor, radar_api', column_name, table_name)
FROM information_schema.columns
WHERE table_schema = 'public'
  AND table_name IN ('users', 'roles', 'notificacion_preferencias', 'usuario_convocatorias',
                     'propuestas', 'fuentes', 'convocatoria_archivos', 'convocatorias')
\gexec

-- ---------------------------------------------------------------------
-- 3. radar_motor: extractor
-- ---------------------------------------------------------------------

-- Lo que el motor crea y actualiza.
GRANT SELECT, INSERT, UPDATE ON
    convocatorias,
    convocatoria_archivos,
    convocatoria_requisitos,
    convocatoria_revisions,
    convocatoria_seguimientos,
    fuentes,
    ejecuciones_scraping,
    ejecucion_fuentes,
    bitacora_errores
TO radar_motor;

-- Descubrimientos: el mantenimiento borra los viejos ya resueltos.
GRANT SELECT, INSERT, UPDATE, DELETE ON descubrimientos_web TO radar_motor;

-- Banderas del motor (interruptor, carga inicial, DOF…).
GRANT SELECT, INSERT, UPDATE, DELETE ON ajustes_sistema TO radar_motor;

-- Avisos a los usuarios; el mantenimiento borra los muy viejos.
GRANT SELECT, INSERT, DELETE ON notificaciones TO radar_motor;

-- Catálogos: lee categorías; puede registrar un organismo nuevo (FAM).
GRANT SELECT ON categorias TO radar_motor;
GRANT SELECT, INSERT ON organismos TO radar_motor;

-- A quién avisar: solo identificadores, nunca datos personales.
GRANT SELECT (id, role_id, estado) ON users TO radar_motor;
GRANT SELECT (id, nombre) ON roles TO radar_motor;
GRANT SELECT (user_id, convocatorias_revision) ON notificacion_preferencias TO radar_motor;
GRANT SELECT (user_id, convocatoria_id) ON usuario_convocatorias TO radar_motor;
GRANT SELECT (user_id, convocatoria_id) ON propuestas TO radar_motor;

-- Secuencias de los id de las tablas donde inserta.
SELECT format('GRANT USAGE, SELECT ON SEQUENCE %s TO radar_motor', pg_get_serial_sequence('public.' || t, 'id'))
FROM unnest(ARRAY[
    'convocatorias', 'convocatoria_archivos', 'convocatoria_requisitos', 'convocatoria_revisions',
    'convocatoria_seguimientos', 'fuentes', 'ejecuciones_scraping', 'ejecucion_fuentes',
    'bitacora_errores', 'descubrimientos_web', 'notificaciones', 'organismos'
]) AS t
WHERE pg_get_serial_sequence('public.' || t, 'id') IS NOT NULL
\gexec

-- ---------------------------------------------------------------------
-- 4. radar_api: API de consulta (solo lectura, solo datos públicos)
-- ---------------------------------------------------------------------

GRANT SELECT (
    id, titulo, descripcion, objetivo, tipo, estado, modalidad, ubicacion,
    fecha_publicacion, fecha_inicio, fecha_cierre,
    monto_minimo, monto_maximo, moneda, url_original, dirigido_a,
    categoria_id, organismo_id, busqueda
) ON convocatorias TO radar_api;

GRANT SELECT ON categorias, organismos, convocatoria_requisitos TO radar_api;

-- Archivos: la dirección pública, no la ruta interna del servidor.
GRANT SELECT (id, convocatoria_id, nombre, tipo_archivo, mime_type, url_archivo)
    ON convocatoria_archivos TO radar_api;

-- Fuentes: sin la configuración interna del extractor.
GRANT SELECT (id, nombre, url_base, activa) ON fuentes TO radar_api;

-- ---------------------------------------------------------------------
-- 5. Resumen
-- ---------------------------------------------------------------------

SELECT grantee AS usuario, COUNT(DISTINCT table_name) AS tablas
FROM information_schema.role_table_grants
WHERE grantee IN ('radar_motor', 'radar_api') AND table_schema = 'public'
GROUP BY grantee
UNION ALL
SELECT grantee || ' (por columna)', COUNT(DISTINCT table_name)
FROM information_schema.column_privileges
WHERE grantee IN ('radar_motor', 'radar_api') AND table_schema = 'public'
GROUP BY grantee
ORDER BY 1;
