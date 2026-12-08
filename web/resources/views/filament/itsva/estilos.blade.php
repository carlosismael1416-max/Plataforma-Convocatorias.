{{--
    Apariencia de los tres paneles según el diseño de Figma
    (Plataforma de Gestión de Convocatorias): sidebar azul marino de
    240 px a toda la altura, header blanco de 64 px, DM Sans en títulos
    e Inter en texto. Se carga después de los estilos de Filament.
--}}
{{-- Bunny Fonts (el proveedor que Filament usa por defecto; no rastrea). --}}
<link rel="preconnect" href="https://fonts.bunny.net">
<link href="https://fonts.bunny.net/css?family=dm-sans:400,500,600,700|inter:400,500,600,700&display=swap" rel="stylesheet">

<style>
    :root {
        --itsva-fondo: #F4F6FA;
        --itsva-texto: #1A2C4E;
        --itsva-texto-suave: #64748B;
        --itsva-borde: #DDE3EE;
        --itsva-primario: #1A4B8C;
        --itsva-acento: #2563EB;
        --itsva-sidebar: #0F2A57;
        --itsva-sidebar-activo: #1E3F7A;
        --itsva-sidebar-texto: #93B4D8;
        --itsva-docente: #3B82F6;
        --itsva-directivo: #7C3AED;
        --itsva-admin: #059669;
        --itsva-display: 'DM Sans', sans-serif;
        --itsva-cuerpo: 'Inter', sans-serif;
    }

    body.fi-body {
        background: var(--itsva-fondo);
        color: var(--itsva-texto);
        font-family: var(--itsva-cuerpo);
    }

    .fi-body h1,
    .fi-body h2,
    .fi-body h3,
    .fi-header-heading {
        font-family: var(--itsva-display);
    }

    /* ---------------- Sidebar ---------------- */

    .fi-sidebar.fi-main-sidebar {
        background: var(--itsva-sidebar);
        border-right: 1px solid rgba(255, 255, 255, .06);
    }

    .fi-sidebar .fi-sidebar-header-ctn,
    .fi-sidebar .fi-sidebar-header {
        /* Filament fija la altura de la barra (4 rem); la marca tiene dos filas. */
        height: auto;
        min-height: 96px;
        padding: 0 14px;
        border-bottom: 1px solid rgba(255, 255, 255, .08);
    }

    /* Marca: Proyec Radar arriba; la institución (escudo + nombre) debajo. */
    .itsva-logo {
        display: flex;
        flex-direction: column;
        gap: 8px;
        min-width: 0;
        padding: 14px 0;
    }

    .fi-sidebar-header .fi-logo { height: auto !important; margin: 0; }

    .itsva-logo-app,
    .itsva-logo-inst {
        display: flex;
        align-items: center;
        min-width: 0;
    }

    .itsva-logo-app { gap: 10px; }
    .itsva-logo-inst { gap: 8px; }

    /* El radar es azul marino: sobre el menú oscuro va en un mosaico blanco. */
    .itsva-logo-icono {
        display: grid;
        flex: none;
        place-items: center;
        width: 40px;
        height: 40px;
        border-radius: 11px;
        background: #fff;
        box-shadow: 0 4px 12px rgba(0, 0, 0, .28);
    }

    .itsva-logo-icono img {
        width: 32px;
        height: 32px;
        object-fit: contain;
    }

    .itsva-logo-nombre {
        color: #fff;
        font: 700 19px/1 var(--itsva-display);
        letter-spacing: -.01em;
        white-space: nowrap;
    }

    .itsva-logo-radar { color: #60A5FA; }

    .itsva-logo-escudo {
        flex: none;
        width: 22px;
        height: 22px;
        object-fit: contain;
        filter: drop-shadow(0 1px 3px rgba(0, 0, 0, .35));
    }

    .itsva-logo-sub {
        color: var(--itsva-sidebar-texto);
        font-size: 9.5px;
        line-height: 1.25;
        white-space: normal;
    }

    /* Pie de página de los paneles: Proyec Radar e instituciones. */
    .itsva-pie {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 12px 24px;
        margin: 8px 24px 20px;
        padding-top: 16px;
        border-top: 1px solid var(--itsva-borde);
        color: var(--itsva-texto-suave);
        font-size: 12px;
    }

    .itsva-pie-app,
    .itsva-pie-inst {
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .itsva-pie-app img { height: 18px; width: auto; }
    .itsva-pie-inst .tecnm { height: 22px; width: auto; }
    .itsva-pie-inst .escudo { height: 28px; width: 28px; object-fit: contain; }
    .itsva-pie-inst .separador { width: 1px; height: 22px; background: var(--itsva-borde); }

    @media (max-width: 640px) {
        .itsva-pie { justify-content: center; text-align: center; }
    }

    .itsva-rol {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        margin: 10px 16px 6px;
        padding: 3px 8px;
        border-radius: 6px;
        font: 500 12px var(--itsva-display);
    }

    .itsva-rol-punto {
        width: 6px;
        height: 6px;
        border-radius: 999px;
        background: currentColor;
    }

    .itsva-rol-docente { color: var(--itsva-docente); background: rgba(59, 130, 246, .13); }
    .itsva-rol-directivo { color: #A78BFA; background: rgba(124, 58, 237, .18); }
    .itsva-rol-admin { color: #34D399; background: rgba(5, 150, 105, .18); }

    .fi-sidebar .fi-sidebar-nav {
        padding: 4px 8px;
    }

    .fi-sidebar .fi-sidebar-group-label {
        color: rgba(147, 180, 216, .7);
        font-family: var(--itsva-display);
    }

    .fi-sidebar .fi-sidebar-item-btn {
        margin-bottom: 2px;
        padding: 10px 12px;
        border-left: 3px solid transparent;
        border-radius: 8px;
        background: transparent;
    }

    .fi-sidebar .fi-sidebar-item-btn .fi-sidebar-item-label,
    .fi-sidebar .fi-sidebar-item-btn .fi-sidebar-item-icon {
        color: var(--itsva-sidebar-texto);
        font: 500 14px var(--itsva-display);
    }

    .fi-sidebar .fi-sidebar-item-btn:hover {
        background: rgba(255, 255, 255, .06);
    }

    .fi-sidebar .fi-sidebar-item-btn:hover .fi-sidebar-item-label,
    .fi-sidebar .fi-sidebar-item-btn:hover .fi-sidebar-item-icon {
        color: #fff;
    }

    .fi-sidebar .fi-sidebar-item.fi-active > .fi-sidebar-item-btn {
        background: var(--itsva-sidebar-activo);
        border-left-color: var(--itsva-docente);
    }

    .fi-sidebar .fi-sidebar-item.fi-active > .fi-sidebar-item-btn .fi-sidebar-item-label,
    .fi-sidebar .fi-sidebar-item.fi-active > .fi-sidebar-item-btn .fi-sidebar-item-icon {
        color: #fff;
    }

    .fi-sidebar .fi-sidebar-item-badge-ctn .fi-badge {
        background: #DC2626;
        color: #fff;
    }

    /* Usuario abajo en el menú lateral, con el engrane de configuración. */
    .itsva-usuario-zona {
        position: relative;
        display: flex;
        align-items: center;
        margin-top: auto;
        border-top: 1px solid rgba(255, 255, 255, .08);
    }

    .itsva-usuario {
        display: flex;
        flex: 1;
        min-width: 0;
        align-items: center;
        gap: 8px;
        padding: 16px 6px 16px 16px;
        text-decoration: none;
    }

    .itsva-engrane {
        display: inline-flex;
        flex-shrink: 0;
        align-items: center;
        justify-content: center;
        width: 34px;
        height: 34px;
        margin-right: 12px;
        border: 0;
        border-radius: 9px;
        background: transparent;
        color: #94B8D8;
        cursor: pointer;
    }

    .itsva-engrane:hover,
    .itsva-engrane[aria-expanded="true"] {
        background: rgba(255, 255, 255, .1);
        color: #fff;
    }

    .itsva-menu-cuenta {
        position: absolute;
        right: 10px;
        bottom: calc(100% + 6px);
        left: 10px;
        z-index: 40;
        padding: 8px;
        border: 1px solid #DDE3EE;
        border-radius: 14px;
        background: #fff;
        box-shadow: 0 16px 40px rgba(15, 24, 39, .25);
    }

    .itsva-menu-titulo {
        padding: 8px 10px 4px;
        color: #94A3B8;
        font-size: 10px;
        font-weight: 700;
        letter-spacing: .05em;
        text-transform: uppercase;
    }

    .itsva-menu-actual {
        display: flex;
        flex-direction: column;
        padding: 2px 10px 8px;
        border-bottom: 1px solid #EEF2F7;
    }

    .itsva-menu-actual strong { color: #0F1827; font-size: 13px; }
    .itsva-menu-actual span { color: #64748B; font-size: 11px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

    .itsva-menu-opcion {
        display: flex;
        flex-direction: column;
        width: 100%;
        padding: 9px 10px;
        border: 0;
        border-radius: 9px;
        background: transparent;
        color: #1E293B;
        font: 600 13px var(--itsva-display, inherit);
        text-align: left;
        text-decoration: none;
        cursor: pointer;
    }

    .itsva-menu-opcion:hover { background: #F1F5F9; }
    .itsva-menu-cuenta-rol { color: #64748B; font-size: 11px; font-weight: 400; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .itsva-menu-salir { color: #B91C1C; border-top: 1px solid #EEF2F7; border-radius: 0 0 9px 9px; margin-top: 4px; }
    .itsva-menu-nota { padding: 4px 10px 6px; color: #94A3B8; font-size: 10px; }
    [x-cloak] { display: none !important; }

    .itsva-usuario-texto {
        display: flex;
        flex-direction: column;
        min-width: 0;
    }

    .itsva-usuario-nombre,
    .itsva-usuario-correo {
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .itsva-usuario-nombre {
        color: #fff;
        font: 500 12px var(--itsva-display);
    }

    .itsva-usuario-correo {
        color: #64A0C8;
        font-size: 10px;
    }

    .itsva-avatar {
        display: inline-flex;
        flex-shrink: 0;
        align-items: center;
        justify-content: center;
        width: 28px;
        height: 28px;
        border-radius: 999px;
        color: #fff;
        font: 700 11px var(--itsva-display);
    }

    .itsva-avatar-foto { object-fit: cover; background: #E2E8F0; }
    .itsva-avatar-docente { background: var(--itsva-docente); }
    .itsva-avatar-directivo { background: var(--itsva-directivo); }
    .itsva-avatar-admin { background: var(--itsva-admin); }

    /* ---------------- Header ---------------- */

    .itsva-header {
        position: sticky;
        top: 0;
        z-index: 20;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        height: 64px;
        padding: 0 24px;
        background: #fff;
        border-bottom: 1px solid var(--itsva-borde);
    }

    .itsva-header-titulo {
        margin: 0;
        color: var(--itsva-texto);
        font: 700 18px var(--itsva-display);
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .itsva-header-acciones {
        display: flex;
        align-items: center;
        gap: 12px;
    }

    /* Logo del TecNM antes de la búsqueda, separado por una línea fina. */
    .itsva-header-tecnm {
        height: 30px;
        width: auto;
        margin-right: 4px;
        padding-right: 16px;
        border-right: 1px solid rgba(26, 44, 78, .15);
        box-sizing: content-box;
    }

    .itsva-header-busqueda {
        position: relative;
        display: flex;
        align-items: center;
    }

    .itsva-header-busqueda svg {
        position: absolute;
        left: 11px;
        width: 15px;
        height: 15px;
        color: #94A3B8;
        pointer-events: none;
    }

    .itsva-header-busqueda input {
        width: 220px;
        padding: 7px 14px 7px 34px;
        border: 1px solid var(--itsva-borde);
        border-radius: 8px;
        background: var(--itsva-fondo);
        color: var(--itsva-texto);
        font: 400 14px var(--itsva-cuerpo);
        outline: none;
    }

    .itsva-header-busqueda input:focus {
        border-color: var(--itsva-acento);
        box-shadow: 0 0 0 2px rgba(37, 99, 235, .2);
    }

    .itsva-header-campana {
        position: relative;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 36px;
        height: 36px;
        border: 1px solid var(--itsva-borde);
        border-radius: 8px;
        color: var(--itsva-texto-suave);
    }

    .itsva-header-campana:hover {
        background: #F8FAFC;
    }

    .itsva-header-campana svg {
        width: 18px;
        height: 18px;
    }

    .itsva-header-contador {
        position: absolute;
        top: -5px;
        right: -5px;
        min-width: 16px;
        height: 16px;
        padding: 0 4px;
        border-radius: 999px;
        background: #DC2626;
        color: #fff;
        font: 700 9px/16px var(--itsva-display);
        text-align: center;
    }

    .itsva-header .fi-user-menu-trigger {
        padding: 4px 10px 4px 4px;
        border: 1px solid var(--itsva-borde);
        border-radius: 8px;
    }

    .itsva-header .fi-user-menu-trigger:hover {
        background: #F8FAFC;
    }

    .itsva-menu {
        position: relative;
    }

    .itsva-menu-boton {
        display: flex;
        align-items: center;
        gap: 8px;
        padding: 4px 10px 4px 4px;
        border: 1px solid var(--itsva-borde);
        border-radius: 8px;
        background: #fff;
        cursor: pointer;
    }

    .itsva-menu-boton:hover {
        background: #F8FAFC;
    }

    .itsva-menu-boton > svg {
        width: 14px;
        height: 14px;
        color: #94A3B8;
    }

    .itsva-menu-avatar {
        width: 28px;
        height: 28px;
        border-radius: 999px;
    }

    .itsva-menu-texto {
        display: flex;
        flex-direction: column;
        align-items: flex-start;
        line-height: 1.2;
    }

    .itsva-menu-nombre {
        margin: 0;
        color: var(--itsva-texto);
        font: 600 14px var(--itsva-display);
    }

    .itsva-menu-rol {
        font: 500 12px var(--itsva-display);
    }

    .itsva-menu-rol-docente { color: var(--itsva-acento); }
    .itsva-menu-rol-directivo { color: var(--itsva-directivo); }
    .itsva-menu-rol-admin { color: var(--itsva-admin); }

    .itsva-menu-panel {
        position: absolute;
        right: 0;
        z-index: 50;
        width: 208px;
        margin-top: 8px;
        padding-bottom: 4px;
        border: 1px solid var(--itsva-borde);
        border-radius: 12px;
        background: #fff;
        box-shadow: 0 20px 25px -5px rgba(15, 23, 42, .12);
    }

    .itsva-menu-cabecera {
        padding: 12px;
        margin-bottom: 4px;
        border-bottom: 1px solid var(--itsva-borde);
    }

    .itsva-menu-correo {
        margin: 2px 0 0;
        color: #94A3B8;
        font-size: 12px;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .itsva-menu-opcion {
        display: block;
        width: calc(100% - 8px);
        margin: 0 4px;
        padding: 8px 12px;
        border: 0;
        border-radius: 8px;
        background: none;
        color: var(--itsva-texto);
        font: 400 14px var(--itsva-display);
        text-align: left;
        text-decoration: none;
        cursor: pointer;
    }

    .itsva-menu-opcion:hover {
        background: #F8FAFC;
    }

    .itsva-menu-salir {
        color: #DC2626;
    }

    .itsva-menu-salir:hover {
        background: #FEF2F2;
    }

    @media (max-width: 1023px) {
        .itsva-menu-texto {
            display: none;
        }

        .itsva-header {
            padding-left: 64px;
        }

        .itsva-header-busqueda,
        .itsva-header-tecnm {
            display: none;
        }
    }

    /* ---------------- Contenido ---------------- */

    .fi-main {
        padding: 24px;
    }

    /* Filament reserva espacio para el título aunque esté vacío. */
    .fi-page-header-main-ctn {
        padding-block: 0;
        row-gap: 24px;
    }

    .fi-header-heading {
        color: var(--itsva-texto);
        font-size: 22px;
        font-weight: 700;
    }

    .fi-header-subheading {
        color: var(--itsva-texto-suave);
    }

    /* Sin título (lo pone la vista), las acciones del encabezado van a la derecha. */
    .fi-header-actions-ctn {
        margin-inline-start: auto;
    }

    /* Botón primario del diseño (Filament elegía un tono claro por contraste). */
    .fi-btn:not(.fi-outlined).fi-color.fi-color-primary:not(label) {
        --bg: #1A4B8C;
        --hover-bg: #163F78;
        --text: #fff;
        --hover-text: #fff;
    }


    /* ---------------- Tarjetas de estadística (StatCard de Figma) ----------------
       Las vistas usan .stat / .stat-card / .summary-card con el valor antes de la
       etiqueta; aquí se reacomodan como en el diseño: ícono a la izquierda,
       etiqueta, valor y ayuda. */

    .fi-main :is(.stat, .stat-card, .summary-card):has(> :is(.stat-value, .summary-value)) {
        display: grid !important;
        grid-template-areas: "etiqueta" "valor" "ayuda" "accion";
        grid-template-columns: minmax(0, 1fr);
        align-content: start;
        min-height: 0 !important;
        padding: 20px !important;
        border: 1px solid var(--itsva-borde) !important;
        border-radius: 12px !important;
        background: #fff;
        box-shadow: 0 1px 3px rgba(0, 0, 0, .04) !important;
        color: inherit;
        text-decoration: none;
        transition: border-color .15s, box-shadow .15s, transform .15s;
    }

    .fi-main :is(.stat, .stat-card):has(> :is(.stat-icon, .stat-header)) {
        grid-template-areas:
            "icono etiqueta"
            "icono valor"
            "icono ayuda"
            "accion accion";
        grid-template-columns: 44px minmax(0, 1fr);
        column-gap: 16px;
    }

    .fi-main a:is(.stat, .stat-card, .summary-card):hover {
        border-color: var(--itsva-primario) !important;
        box-shadow: 0 4px 12px rgba(26, 75, 140, .12) !important;
        transform: translateY(-1px);
    }

    .fi-main :is(.stat, .stat-card) > :is(.stat-icon, .stat-header) {
        grid-area: icono;
        align-self: start;
        margin: 0 !important;
    }

    .fi-main :is(.stat, .stat-card) .stat-icon {
        display: flex;
        align-items: center;
        justify-content: center;
        width: 44px !important;
        height: 44px !important;
        border-radius: 12px !important;
    }

    .fi-main :is(.stat, .stat-card) > .stat-label,
    .fi-main .summary-card > .summary-label {
        grid-area: etiqueta;
        margin: 0 0 4px !important;
        color: var(--itsva-texto-suave) !important;
        font: 400 14px var(--itsva-display) !important;
        text-transform: none !important;
        letter-spacing: 0 !important;
    }

    .fi-main :is(.stat, .stat-card) > .stat-value,
    .fi-main .summary-card > .summary-value {
        grid-area: valor;
        margin: 0 !important;
        color: var(--itsva-texto) !important;
        font: 700 24px/1.25 var(--itsva-display) !important;
    }

    .fi-main :is(.stat, .stat-card) > .stat-help,
    .fi-main .summary-card > .summary-help {
        grid-area: ayuda;
        margin: 2px 0 0 !important;
        color: #94A3B8 !important;
        font: 400 12px var(--itsva-cuerpo) !important;
    }

    .fi-main :is(.stat, .stat-card) > .stat-action {
        grid-area: accion;
        margin-top: 12px !important;
    }

    /* El rol ya aparece en el sidebar y en el menú del usuario: el diseño no
       repite la pastilla de rol junto al título de cada página. */
    .fi-main .page-header > .role-badge {
        display: none !important;
    }

    /* ---------------- Interruptor del motor ---------------- */

    .itsva-interruptor {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        margin-bottom: 24px;
        padding: 16px 20px;
        border: 1px solid var(--itsva-borde);
        border-radius: 12px;
        background: #fff;
    }

    .itsva-interruptor-off { border-color: #FECACA; background: #FEF2F2; }
    .itsva-interruptor-info { display: flex; align-items: flex-start; gap: 12px; }
    .itsva-interruptor-punto { flex-shrink: 0; width: 12px; height: 12px; margin-top: 4px; border-radius: 999px; background: #10B981; box-shadow: 0 0 0 4px rgba(16, 185, 129, .15); }
    .itsva-interruptor-off .itsva-interruptor-punto { background: #EF4444; box-shadow: 0 0 0 4px rgba(239, 68, 68, .15); }
    .itsva-interruptor-titulo { margin: 0; color: var(--itsva-texto); font: 700 15px var(--itsva-display); }
    .itsva-interruptor-sub { margin: 2px 0 0; color: var(--itsva-texto-suave); font-size: 13px; }
    .itsva-interruptor-btn { padding: 9px 18px; border: 0; border-radius: 10px; font: 700 14px var(--itsva-display); cursor: pointer; }
    .itsva-interruptor-apagar { background: #FEE2E2; color: #B91C1C; }
    .itsva-interruptor-apagar:hover { background: #FECACA; }
    .itsva-interruptor-encender { background: #059669; color: #fff; }
    .itsva-interruptor-encender:hover { background: #047857; }

    /* ---------------- Paginación ---------------- */

    .itsva-paginacion {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        margin-top: 16px;
    }

    .itsva-paginacion-info {
        color: var(--itsva-texto-suave);
        font-size: 13px;
    }

    .itsva-paginacion-botones {
        display: flex;
        flex-wrap: wrap;
        gap: 6px;
    }

    .itsva-pag-btn {
        min-width: 36px;
        height: 36px;
        padding: 0 12px;
        border: 1px solid var(--itsva-borde);
        border-radius: 8px;
        background: #fff;
        color: var(--itsva-texto);
        font: 600 13px var(--itsva-display);
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }

    .itsva-pag-btn:hover:not(.itsva-pag-off):not(.itsva-pag-actual) {
        border-color: var(--itsva-primario);
        color: var(--itsva-primario);
    }

    .itsva-pag-actual {
        border-color: var(--itsva-primario);
        background: var(--itsva-primario);
        color: #fff;
    }

    .itsva-pag-off {
        color: #CBD5E1;
        cursor: default;
    }

    /* Filas de tablas que llevan al detalle: toda la fila es el enlace. */
    [data-href] {
        cursor: pointer;
    }

    tr[data-href]:hover > td {
        background: #F5F8FD;
    }

    /* ---------- Vistas de detalle (infolists de Filament) ---------- */

    /* Secciones: tarjetas con encabezado marcado. */
    .fi-section {
        border-radius: 16px !important;
        border: 1px solid #DDE3EE !important;
        box-shadow: 0 1px 3px rgba(15, 23, 42, .05) !important;
        overflow: hidden;
    }

    .fi-section-header {
        background: linear-gradient(180deg, #F8FAFC 0%, #FFFFFF 100%);
        border-bottom: 1px solid #EEF2F7;
    }

    .fi-section-header-heading {
        color: #1A2C4E !important;
        font-weight: 700 !important;
    }

    .fi-section-header .fi-icon {
        color: #1A4B8C !important;
    }

    /* Etiquetas pequeñas en mayúsculas y valores destacados. */
    .fi-in-entry-label {
        color: #64748B !important;
        font-size: 11px !important;
        font-weight: 700 !important;
        letter-spacing: .04em;
        text-transform: uppercase;
    }

    .fi-in-entry-content .fi-in-text-item {
        color: #1A2C4E;
    }

    /* Vistas de detalle sin secciones: un solo panel blanco con los campos
       en cuadrícula y separadores suaves (antes, una tarjeta por campo). */
    .fi-resource-view-record-page .fi-page-content > .fi-sc > .fi-grid-col > .fi-sc-component > .fi-sc:has(> .fi-grid-col > .fi-sc-component > .fi-in-entry) {
        padding: 6px 4px;
        background: #FFFFFF;
        border: 1px solid #DDE3EE;
        border-radius: 16px;
        box-shadow: 0 1px 3px rgba(15, 23, 42, .05);
        row-gap: 0 !important;
    }

    .fi-resource-view-record-page .fi-page-content > .fi-sc > .fi-grid-col > .fi-sc-component > .fi-sc > .fi-grid-col > .fi-sc-component > .fi-in-entry {
        padding: 14px 20px;
        border-bottom: 1px solid #F1F5F9;
    }

    .fi-resource-view-record-page .fi-in-entry-content {
        font-size: 15px;
    }

    .fi-in-placeholder {
        color: #94A3B8 !important;
        font-style: italic;
    }

    /* Texto con formato (editor tipo Word), guardado como HTML saneado. */
    .rico-html { white-space: normal; }
    .rico-html p { margin: 0 0 .45em; }
    .rico-html p:last-child { margin-bottom: 0; }
    .rico-html ul, .rico-html ol { margin: 0 0 .45em; padding-left: 1.3em; }
    .rico-html ul { list-style: disc; }
    .rico-html ol { list-style: decimal; }
</style>

<script>
    // Clic (o Enter) en una fila con data-href abre su detalle, salvo que el
    // clic sea sobre un enlace, botón o campo de la propia fila.
    if (! window.itsvaFilasClicables) {
        window.itsvaFilasClicables = true;

        const abrir = (evento) => {
            const fila = evento.target.closest('[data-href]');

            if (! fila || evento.target.closest('a, button, input, select, textarea, label')) {
                return;
            }

            if (evento.ctrlKey || evento.metaKey || evento.button === 1) {
                window.open(fila.dataset.href, '_blank');
            } else {
                window.location.href = fila.dataset.href;
            }
        };

        document.addEventListener('click', abrir);
        document.addEventListener('keydown', (evento) => {
            if (evento.key === 'Enter' && evento.target.matches('[data-href]')) {
                window.location.href = evento.target.dataset.href;
            }
        });
    }
</script>

{{-- Luxury Glassmorphism de toda la plataforma (los tres perfiles). --}}
@include('filament.itsva.estilos-vidrio')
