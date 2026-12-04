{{--
    Luxury Glassmorphism de toda la plataforma (Docente, Directivo y Administrador).

    Se incluye al final de filament/itsva/estilos.blade.php, que ya cargan los
    tres paneles: un único archivo central, sin tocar PHP, rutas ni lógica.

    Solo cambia presentación: transparencias, desenfoque, bordes, sombras,
    radios y animaciones. Los colores son los de la plataforma:
      fondo #F4F6FA / #E8EEF8, sidebar #0F2A57, azules #1A4B8C #2563EB #3B82F6
      #93B4D8, y el color principal de cada panel (Docente #1A4B8C,
      Directivo #7C3AED, Administrador #059669) para halos y foco.

    Todo va dentro de @media screen: la impresión y los PDF no cambian.

    Especificidad:
      - Fondos y bordes usan "html .clase" (0,1,1): ganan a la regla base de
        cada vista (.clase) y pierden ante sus variantes (.clase.activa,
        .clase:disabled), que conservan su color de estado.
      - :where() se usa para exclusiones que no deben sumar peso.

    Escala de radios: paneles 24 · tarjetas y KPI 20 · tablas 18 ·
    formularios 16 · inputs 14 · botones, badges y avatares: círculo/pastilla.
--}}
<style>
@media screen {

    /* =====================================================================
       Variables
       ===================================================================== */

    html body.fi-body {
        /* Vidrio claro: paneles (capa 2) y tarjetas internas (capa 3, más opacas). */
        --vidrio-panel: rgba(255, 255, 255, .78);
        --vidrio-tarjeta: rgba(255, 255, 255, .85);
        --vidrio-hover: rgba(255, 255, 255, .95);
        --vidrio-flotante: rgba(255, 255, 255, .88);
        --vidrio-borde: rgba(255, 255, 255, .85);
        --vidrio-borde-hover: rgba(255, 255, 255, .95);
        --vidrio-contorno: 0 0 0 1px rgba(26, 75, 140, .09);
        --vidrio-contorno-hover: 0 0 0 1px rgba(26, 75, 140, .16);
        --vidrio-separador: rgba(26, 75, 140, .07);

        /* Filo luminoso: luz arriba, media a la izquierda, sombra tenue abajo. */
        --vidrio-brillo:
            inset 0 1px 0 rgba(255, 255, 255, .95),
            inset 1px 0 0 rgba(255, 255, 255, .55),
            inset 0 -1px 0 rgba(26, 75, 140, .04);

        /* Sombras en capas con el azul marino del diseño. */
        --vidrio-sombra:
            0 1px 2px rgba(15, 42, 87, .04),
            0 8px 24px -6px rgba(15, 42, 87, .10),
            0 24px 48px -16px rgba(15, 42, 87, .12);
        --vidrio-sombra-tarjeta:
            0 1px 2px rgba(15, 42, 87, .04),
            0 6px 18px -6px rgba(15, 42, 87, .09),
            0 18px 36px -14px rgba(15, 42, 87, .10);
        --vidrio-sombra-hover:
            0 2px 4px rgba(15, 42, 87, .05),
            0 16px 32px -8px rgba(15, 42, 87, .16),
            0 32px 64px -18px rgba(26, 75, 140, .20);
        --vidrio-sombra-flotante:
            0 2px 6px rgba(15, 42, 87, .06),
            0 24px 60px -12px rgba(15, 42, 87, .28);

        /* Reflejos e iluminación ambiental dentro del vidrio. */
        --vidrio-reflejo: linear-gradient(180deg, rgba(255, 255, 255, .6) 0%, rgba(255, 255, 255, .12) 36%, rgba(255, 255, 255, 0) 62%);
        --vidrio-luz-panel:
            radial-gradient(140% 90% at 0% 0%, rgba(59, 130, 246, .075), rgba(59, 130, 246, 0) 55%),
            radial-gradient(120% 90% at 100% 100%, rgba(26, 75, 140, .055), rgba(26, 75, 140, 0) 60%);
        --vidrio-luz-tarjeta:
            radial-gradient(130% 100% at 0% 0%, rgba(59, 130, 246, .09), rgba(59, 130, 246, 0) 52%),
            radial-gradient(110% 90% at 100% 100%, rgba(26, 75, 140, .06), rgba(26, 75, 140, 0) 58%);
        --boton-reflejo: linear-gradient(180deg, rgba(255, 255, 255, .30) 0%, rgba(255, 255, 255, .08) 50%, rgba(255, 255, 255, 0) 51%, rgba(255, 255, 255, 0) 80%, rgba(255, 255, 255, .06) 100%);
        --boton-destello: linear-gradient(115deg, transparent 38%, rgba(255, 255, 255, .32) 50%, transparent 62%);

        --vidrio-blur: blur(24px) saturate(140%);
        --vidrio-blur-suave: blur(18px) saturate(140%);

        /* Vidrio oscuro: sidebar y banners. */
        --vidrio-marino: rgba(15, 42, 87, .82);
        --vidrio-borde-oscuro: rgba(255, 255, 255, .14);
        --vidrio-brillo-oscuro: inset 0 1px 0 rgba(255, 255, 255, .15);

        /* Color de acento del panel (halos, foco, botones principales). */
        --acento-rgb: 37, 99, 235;
        --vidrio-halo-hover: 0 0 0 1px rgba(var(--acento-rgb), .14), 0 22px 44px -16px rgba(var(--acento-rgb), .28);

        /* Movimiento. */
        --mov-salida: cubic-bezier(.22, 1, .36, 1);
        --mov-resorte: cubic-bezier(.34, 1.56, .64, 1);
        --mov-rapido: 250ms;
        --mov-medio: 280ms;

        /* Escala de radios. */
        --radio-panel: 24px;
        --radio-tarjeta: 20px;
        --radio-tabla: 18px;
        --radio-form: 16px;
        --radio-input: 14px;
    }

    html body.fi-panel-directivo { --acento-rgb: 124, 58, 237; }
    html body.fi-panel-admin { --acento-rgb: 5, 150, 105; }

    /* =====================================================================
       Capa 1: fondo global
       ===================================================================== */

    /* Degradado azul de la paleta: marino #0F2A57 → #1A4B8C → #2563EB →
       #3B82F6 → azul claro #93B4D8 / #E8EEF8, con luces blancas difusas. */
    html body.fi-body {
        background-color: #2563EB;
        background-image:
            /* Luz blanca cenital, difusa. */
            radial-gradient(60rem 28rem at 58% -8rem, rgba(255, 255, 255, .38), rgba(255, 255, 255, 0) 70%),
            /* Claridad abajo a la derecha (#E8EEF8). */
            radial-gradient(52rem 40rem at 105% 105%, rgba(232, 238, 248, .70), rgba(232, 238, 248, 0) 70%),
            /* Azul suave del sidebar a media altura (#93B4D8). */
            radial-gradient(44rem 34rem at 30% 62%, rgba(147, 180, 216, .55), rgba(147, 180, 216, 0) 70%),
            /* Profundidad en la esquina superior izquierda (#0F2A57). */
            radial-gradient(50rem 40rem at -6% -8%, rgba(15, 42, 87, .80), rgba(15, 42, 87, 0) 68%),
            /* Base. */
            linear-gradient(135deg, #1A4B8C 0%, #2563EB 34%, #3B82F6 60%, #93B4D8 88%, #B9CDEE 100%);
        background-attachment: fixed;
    }

    /* Luces difuminadas que se desplazan muy lento (como el ejemplo). */
    html body.fi-body::before {
        content: "";
        position: fixed;
        inset: -15%;
        z-index: -1;
        pointer-events: none;
        background:
            radial-gradient(30rem 22rem at 72% 26%, rgba(255, 255, 255, .22), rgba(255, 255, 255, 0) 70%),
            radial-gradient(26rem 20rem at 22% 30%, rgba(59, 130, 246, .45), rgba(59, 130, 246, 0) 70%),
            radial-gradient(28rem 22rem at 46% 82%, rgba(147, 180, 216, .40), rgba(147, 180, 216, 0) 70%),
            /* Haz de luz diagonal. */
            linear-gradient(115deg, rgba(255, 255, 255, 0) 32%, rgba(255, 255, 255, .16) 46%, rgba(255, 255, 255, 0) 60%);
        filter: blur(20px);
        animation: vidrio-luces 38s ease-in-out infinite alternate;
    }

    /* Patrón de puntos de luz muy sutil, más visible arriba. */
    html body.fi-body::after {
        content: "";
        position: fixed;
        inset: 0;
        z-index: -1;
        pointer-events: none;
        background-image: radial-gradient(circle, rgba(255, 255, 255, .20) 1px, transparent 1.6px);
        background-size: 26px 26px;
        -webkit-mask-image: radial-gradient(120% 90% at 50% 0%, #000 0%, rgba(0, 0, 0, .45) 50%, transparent 90%);
        mask-image: radial-gradient(120% 90% at 50% 0%, #000 0%, rgba(0, 0, 0, .45) 50%, transparent 90%);
    }

    /* =====================================================================
       Sidebar
       ===================================================================== */

    html body.fi-body .fi-sidebar.fi-main-sidebar {
        background: var(--vidrio-marino);
        background-image:
            linear-gradient(180deg, rgba(255, 255, 255, .06) 0%, rgba(255, 255, 255, 0) 22%),
            radial-gradient(120% 45% at 0% 0%, rgba(59, 130, 246, .24), rgba(59, 130, 246, 0) 62%),
            radial-gradient(110% 38% at 100% 100%, rgba(37, 99, 235, .18), rgba(37, 99, 235, 0) 62%),
            linear-gradient(180deg, rgba(30, 63, 122, 0) 40%, rgba(30, 63, 122, .35) 100%);
        -webkit-backdrop-filter: var(--vidrio-blur);
        backdrop-filter: var(--vidrio-blur);
        border-right: 1px solid var(--vidrio-borde-oscuro);
        box-shadow: var(--vidrio-brillo-oscuro), 0 8px 32px rgba(15, 42, 87, .25);
    }

    /* Escritorio: panel flotante separado 12 px de los bordes. */
    @media (min-width: 64rem) {
        html body.fi-body .fi-sidebar.fi-main-sidebar {
            top: 12px;
            height: calc(100dvh - 24px);
            margin: 12px 0 12px 12px;
            border: 1px solid var(--vidrio-borde-oscuro);
            border-radius: var(--radio-panel);
            overflow: hidden;
            animation: vidrio-lateral .55s var(--mov-salida) backwards;
        }
    }

    /* Móvil: conserva el cajón de Filament; solo se redondea el borde visible. */
    @media (max-width: 63.98rem) {
        html body.fi-body .fi-sidebar.fi-main-sidebar {
            border-radius: 0 var(--radio-panel) var(--radio-panel) 0;
        }
    }

    html body.fi-body .fi-sidebar-close-overlay,
    html body.fi-body .fi-modal-close-overlay {
        -webkit-backdrop-filter: blur(6px);
        backdrop-filter: blur(6px);
    }

    html body.fi-body .fi-sidebar .fi-sidebar-header {
        border-bottom-color: rgba(255, 255, 255, .07);
    }

    html body.fi-body .itsva-logo-marca {
        border-radius: 12px;
        box-shadow: inset 0 1px 0 rgba(255, 255, 255, .25), 0 4px 14px rgba(37, 99, 235, .45);
    }

    html body.fi-body .itsva-rol {
        border-radius: 999px;
        padding: 3px 10px;
        border: 1px solid rgba(255, 255, 255, .12);
    }

    html body.fi-body .fi-sidebar .fi-sidebar-item-btn {
        border: 1px solid transparent;
        border-radius: 14px;
        transition:
            background-color var(--mov-rapido) var(--mov-salida),
            border-color var(--mov-rapido) var(--mov-salida),
            box-shadow var(--mov-rapido) var(--mov-salida);
    }

    html body.fi-body .fi-sidebar .fi-sidebar-item-btn :is(.fi-sidebar-item-label, .fi-sidebar-item-icon) {
        transition: color var(--mov-rapido) var(--mov-salida), transform var(--mov-medio) var(--mov-resorte);
    }

    html body.fi-body .fi-sidebar .fi-sidebar-item-btn:hover {
        background: rgba(255, 255, 255, .06);
        border-color: rgba(255, 255, 255, .06);
    }

    @media (hover: hover) {
        html body.fi-body .fi-sidebar .fi-sidebar-item-btn:hover .fi-sidebar-item-icon {
            transform: translateX(2px);
        }
    }

    /* Activo: vidrio más claro y el indicador azul de siempre. */
    html body.fi-body .fi-sidebar .fi-sidebar-item.fi-active > .fi-sidebar-item-btn {
        background: rgba(255, 255, 255, .11);
        border-color: rgba(255, 255, 255, .16);
        box-shadow:
            inset 3px 0 0 #3B82F6,
            inset 0 1px 0 rgba(255, 255, 255, .12),
            0 4px 16px rgba(0, 0, 0, .18);
    }

    html body.fi-body .fi-sidebar .fi-sidebar-item-badge-ctn .fi-badge {
        box-shadow: 0 2px 8px rgba(220, 38, 38, .45);
    }

    html body.fi-body .fi-sidebar .fi-sidebar-item {
        animation: vidrio-subir .45s var(--mov-salida) backwards;
        animation-delay: calc(120ms + var(--vi, 0) * 40ms);
    }

    html body.fi-body .itsva-usuario-zona {
        border-top-color: rgba(255, 255, 255, .07);
    }

    html body.fi-body .itsva-avatar {
        border-radius: 999px;
        box-shadow: 0 0 0 2px rgba(255, 255, 255, .14);
    }

    html body.fi-body .itsva-engrane {
        border-radius: 999px;
        transition: background-color var(--mov-rapido) var(--mov-salida), color var(--mov-rapido) var(--mov-salida), transform var(--mov-medio) var(--mov-salida);
    }

    html body.fi-body :is(.itsva-engrane:hover, .itsva-engrane[aria-expanded="true"]) {
        transform: rotate(45deg);
    }

    /* =====================================================================
       Encabezado
       ===================================================================== */

    html body.fi-body .itsva-header {
        top: 12px;
        margin: 12px 12px 0 16px;
        border: 1px solid var(--vidrio-borde);
        border-radius: var(--radio-panel);
        background: var(--vidrio-panel);
        background-image: var(--vidrio-reflejo), var(--vidrio-luz-panel);
        -webkit-backdrop-filter: var(--vidrio-blur);
        backdrop-filter: var(--vidrio-blur);
        box-shadow: var(--vidrio-brillo), var(--vidrio-contorno), var(--vidrio-sombra);
        animation: vidrio-bajar .5s var(--mov-salida) backwards;
    }

    @media (max-width: 63.98rem) {
        html body.fi-body .itsva-header {
            top: 8px;
            margin: 8px 8px 0;
        }
    }

    /* Buscador del encabezado: pastilla de cristal. */
    html body.fi-body .itsva-header-busqueda input {
        border-radius: 999px;
        border-color: rgba(255, 255, 255, .9);
        background: rgba(244, 246, 250, .7);
        box-shadow: inset 0 1px 2px rgba(15, 42, 87, .06), var(--vidrio-contorno);
        transition: background-color var(--mov-rapido) var(--mov-salida), box-shadow var(--mov-rapido) var(--mov-salida);
    }

    html body.fi-body .itsva-header-busqueda input:focus {
        background: #fff;
        box-shadow: 0 0 0 4px rgba(var(--acento-rgb), .15);
    }

    html body.fi-body :is(.itsva-header-campana, .itsva-menu-boton) {
        border-radius: 999px;
        border-color: rgba(255, 255, 255, .9);
        background: rgba(255, 255, 255, .55);
        box-shadow: var(--vidrio-brillo), var(--vidrio-contorno);
        transition: background-color var(--mov-rapido) var(--mov-salida), box-shadow var(--mov-rapido) var(--mov-salida), transform var(--mov-rapido) var(--mov-salida);
    }

    html body.fi-body :is(.itsva-header-campana, .itsva-menu-boton):hover {
        background: rgba(255, 255, 255, .92);
        transform: translateY(-1px);
        box-shadow: var(--vidrio-brillo), var(--vidrio-contorno-hover), 0 6px 18px rgba(15, 42, 87, .10);
    }

    html body.fi-body :is(.itsva-header-campana, .itsva-menu-boton):active {
        transform: scale(.97);
    }

    html body.fi-body :is(.itsva-header-contador, .itsva-menu-avatar) {
        border-radius: 999px;
    }

    html body.fi-body .itsva-header-contador {
        box-shadow: 0 0 0 2px #fff, 0 2px 8px rgba(220, 38, 38, .4);
    }

    /* =====================================================================
       Menús desplegables (propios y de Filament)
       ===================================================================== */

    html body.fi-body :is(.itsva-menu-panel, .itsva-menu-cuenta, .fi-dropdown-panel) {
        border: 1px solid var(--vidrio-borde);
        border-radius: var(--radio-form);
        background: var(--vidrio-flotante);
        -webkit-backdrop-filter: var(--vidrio-blur);
        backdrop-filter: var(--vidrio-blur);
        box-shadow: var(--vidrio-brillo), var(--vidrio-contorno), var(--vidrio-sombra-flotante);
    }

    html body.fi-body :is(.itsva-menu-panel, .itsva-menu-cuenta) {
        animation: vidrio-emerger .22s var(--mov-salida);
    }

    html body.fi-body :is(.itsva-menu-opcion, .fi-dropdown-list-item) {
        border-radius: 10px;
        transition: background-color var(--mov-rapido) var(--mov-salida), padding-left var(--mov-rapido) var(--mov-salida);
    }

    html body.fi-body .itsva-menu-opcion:hover {
        padding-left: 16px;
    }

    /* =====================================================================
       Contenido: espaciado y entrada escalonada
       ===================================================================== */

    html body.fi-body .fi-main {
        padding: 16px 12px 24px 16px;
    }

    @media (max-width: 63.98rem) {
        html body.fi-body .fi-main {
            padding: 12px 8px 20px;
        }
    }

    /* Índice de cada elemento entre sus hermanos (máx. 12) para escalonar 50 ms. */
    html body.fi-body :is(.fi-main, .fi-sidebar-nav) * { --vi: 12; }
    html body.fi-body :is(.fi-main, .fi-sidebar-nav) :nth-child(1) { --vi: 0; }
    html body.fi-body :is(.fi-main, .fi-sidebar-nav) :nth-child(2) { --vi: 1; }
    html body.fi-body :is(.fi-main, .fi-sidebar-nav) :nth-child(3) { --vi: 2; }
    html body.fi-body :is(.fi-main, .fi-sidebar-nav) :nth-child(4) { --vi: 3; }
    html body.fi-body :is(.fi-main, .fi-sidebar-nav) :nth-child(5) { --vi: 4; }
    html body.fi-body :is(.fi-main, .fi-sidebar-nav) :nth-child(6) { --vi: 5; }
    html body.fi-body :is(.fi-main, .fi-sidebar-nav) :nth-child(7) { --vi: 6; }
    html body.fi-body :is(.fi-main, .fi-sidebar-nav) :nth-child(8) { --vi: 7; }
    html body.fi-body :is(.fi-main, .fi-sidebar-nav) :nth-child(9) { --vi: 8; }
    html body.fi-body :is(.fi-main, .fi-sidebar-nav) :nth-child(10) { --vi: 9; }
    html body.fi-body :is(.fi-main, .fi-sidebar-nav) :nth-child(11) { --vi: 10; }
    html body.fi-body :is(.fi-main, .fi-sidebar-nav) :nth-child(12) { --vi: 11; }

    html body.fi-body .fi-main :is(
        .page-top, .page-header, .editor-top, .preview-top, .detalle-top, .inf-top,
        .search-intro, .mis-intro, .gp-intro, .hist-hero, .dd-seccion, .fi-header
    ) {
        animation: vidrio-subir .5s var(--mov-salida) backwards;
    }

    /* =====================================================================
       Encabezados de página sobre cristal
       Con el fondo azul, los títulos y textos que estaban directamente sobre
       el fondo se apoyan en un panel de cristal claro: conservan su color y
       se leen bien. (.hist-hero ya es un banner oscuro y no se toca.)
       ===================================================================== */

    html :is(
        .page-header, .page-top, .search-intro, .editor-top, .preview-top, .inf-top,
        .mis-intro, .gp-intro, .notifications-top, .profile-heading, .prop-head,
        .desc-cab, .bit-cab, .gp-cab, .hac-cab, .ppr-cabecera, .mov-ayuda, .section-title,
        .itsva-paginacion
    ),
    html .fi-main .fi-header:has(.fi-header-heading:not(:empty)),
    html .fi-main .dd-seccion {
        padding: 16px 20px;
        border: 1px solid var(--vidrio-borde);
        border-radius: var(--radio-panel);
        background-color: var(--vidrio-panel);
        background-image: var(--vidrio-reflejo), var(--vidrio-luz-panel);
        -webkit-backdrop-filter: var(--vidrio-blur);
        backdrop-filter: var(--vidrio-blur);
        box-shadow: var(--vidrio-brillo), var(--vidrio-contorno), var(--vidrio-sombra-tarjeta);
    }

    html .fi-main .dd-seccion {
        padding: 12px 18px;
        border-radius: var(--radio-form);
    }

    html .itsva-paginacion {
        padding: 10px 14px;
        border-radius: var(--radio-form);
    }

    /* Enlaces de regreso sobre el fondo: pastilla de cristal. */
    html .fi-main .rv-volver {
        display: inline-flex;
        padding: 6px 14px;
        border-radius: 999px;
        background: rgba(255, 255, 255, .7);
        box-shadow: var(--vidrio-brillo), var(--vidrio-contorno);
    }

    /* =====================================================================
       Capa 2: paneles principales (24 px)
       ===================================================================== */

    html :is(
        .card, .panel, .hero, .header-card, .side-card, .sidebar, .side-panel,
        .notifications-panel, .search-panel, .detalle-card, .editor-card, .sidebar-card,
        .detalle-tabs, .mov-lista, .workflow, .bit-lista, .hac-lista, .rv-cab,
        .user-summary-card
    ),
    html .fi-main .fi-section {
        border-color: var(--vidrio-borde);
        border-radius: var(--radio-panel);
        background-color: var(--vidrio-panel);
        background-image: var(--vidrio-reflejo), var(--vidrio-luz-panel);
        -webkit-backdrop-filter: var(--vidrio-blur);
        backdrop-filter: var(--vidrio-blur);
        box-shadow: var(--vidrio-brillo), var(--vidrio-contorno), var(--vidrio-sombra);
        transition: border-color var(--mov-medio) var(--mov-salida), box-shadow var(--mov-medio) var(--mov-salida);
        animation: vidrio-subir .5s var(--mov-salida) backwards;
        animation-delay: calc(var(--vi, 0) * 50ms);
    }

    /* Las secciones de Filament traen !important desde los estilos comunes. */
    html .fi-main .fi-section {
        border-color: var(--vidrio-borde) !important;
        border-radius: var(--radio-panel) !important;
        box-shadow: var(--vidrio-brillo), var(--vidrio-contorno), var(--vidrio-sombra) !important;
    }

    html .fi-main .fi-section-header {
        background: rgba(255, 255, 255, .35);
        background-image: linear-gradient(90deg, rgba(26, 75, 140, .055) 0%, rgba(59, 130, 246, .025) 45%, rgba(26, 75, 140, 0) 80%);
        border-bottom-color: var(--vidrio-separador);
    }

    /* Vistas de detalle sin secciones (panel blanco de los estilos comunes). */
    html .fi-resource-view-record-page .fi-page-content > .fi-sc > .fi-grid-col > .fi-sc-component > .fi-sc:has(> .fi-grid-col > .fi-sc-component > .fi-in-entry) {
        border-color: var(--vidrio-borde);
        border-radius: var(--radio-panel);
        background: var(--vidrio-panel);
        background-image: var(--vidrio-reflejo), var(--vidrio-luz-panel);
        -webkit-backdrop-filter: var(--vidrio-blur);
        backdrop-filter: var(--vidrio-blur);
        box-shadow: var(--vidrio-brillo), var(--vidrio-contorno), var(--vidrio-sombra);
    }

    html .fi-resource-view-record-page .fi-in-entry {
        border-bottom-color: var(--vidrio-separador) !important;
    }

    /* =====================================================================
       Tablas y contenedores (18 px)
       ===================================================================== */

    html :is(
        .table-wrap, .budget-table-wrap, .dd-tabla-ctn, .table-card, .preview-table-wrap,
        .gp-tabla, .desc-tabla
    ),
    html .fi-main .fi-ta-ctn {
        border-color: var(--vidrio-borde);
        border-radius: var(--radio-tabla);
        background-color: var(--vidrio-panel);
        background-image: var(--vidrio-reflejo), var(--vidrio-luz-panel);
        -webkit-backdrop-filter: var(--vidrio-blur);
        backdrop-filter: var(--vidrio-blur);
        box-shadow: var(--vidrio-brillo), var(--vidrio-contorno), var(--vidrio-sombra);
        animation: vidrio-subir .5s var(--mov-salida) backwards;
        animation-delay: calc(var(--vi, 0) * 50ms);
    }

    /* Tablas y secciones de Filament: sin desenfoque. Sus menús desplegables se
       colocan dentro del contenedor y un backdrop-filter los encerraría. */
    html .fi-main :is(.fi-ta-ctn, .fi-section) {
        -webkit-backdrop-filter: none;
        backdrop-filter: none;
    }

    /* Encabezados translúcidos. */
    html .fi-main :is(
        .budget-table, .preview-table, .inf-tabla, .dd-tabla, .api-table, .fuentes-table,
        .organism-table, .ppr-tabla, .source-table, .fi-ta-table
    ) th {
        background-color: rgba(232, 238, 248, .55);
        -webkit-backdrop-filter: blur(8px);
        backdrop-filter: blur(8px);
        border-bottom: 1px solid rgba(26, 75, 140, .10);
    }

    html .fi-main .fi-ta-header,
    html .fi-main .fi-ta-header-toolbar {
        background: transparent;
    }

    /* Separadores delicados y hover discreto en filas. */
    html .fi-main :is(
        .budget-table, .preview-table, .inf-tabla, .dd-tabla, .api-table, .fuentes-table,
        .organism-table, .ppr-tabla, .source-table, .fi-ta-table
    ) :is(td, tr) {
        border-color: var(--vidrio-separador);
    }

    html .fi-main :is(
        .budget-table, .preview-table, .inf-tabla, .dd-tabla, .api-table, .fuentes-table,
        .organism-table, .ppr-tabla, .source-table, .fi-ta-table
    ) tbody tr > td {
        transition: background-color var(--mov-rapido) var(--mov-salida), box-shadow var(--mov-rapido) var(--mov-salida);
    }

    html .fi-main :is(
        .budget-table, .preview-table, .inf-tabla, .dd-tabla, .api-table, .fuentes-table,
        .organism-table, .ppr-tabla, .source-table, .fi-ta-table
    ) tbody tr:hover > td {
        background-color: rgba(26, 75, 140, .04);
    }

    /* Filas que abren un detalle: indicador a la izquierda al pasar el cursor. */
    html .fi-main tr:is([data-href], .fi-clickable) > td:first-child {
        box-shadow: inset 0 0 0 rgba(var(--acento-rgb), 1);
    }

    html .fi-main tr:is([data-href], .fi-clickable):hover > td:first-child {
        box-shadow: inset 3px 0 0 rgba(var(--acento-rgb), 1);
    }

    /* =====================================================================
       Formularios y filtros (16 px)
       ===================================================================== */

    html :is(.mis-toolbar, .hist-filtros, .prop-filtros, .bit-filtros, .hac-filtros, .ppr-filtros, .filter) {
        border-color: var(--vidrio-borde);
        border-radius: var(--radio-form);
        background-color: var(--vidrio-panel);
        background-image: var(--vidrio-reflejo), var(--vidrio-luz-panel);
        -webkit-backdrop-filter: var(--vidrio-blur);
        backdrop-filter: var(--vidrio-blur);
        box-shadow: var(--vidrio-brillo), var(--vidrio-contorno), var(--vidrio-sombra-tarjeta);
        animation: vidrio-subir .5s var(--mov-salida) backwards;
        animation-delay: calc(var(--vi, 0) * 50ms);
    }

    html .fi-main :is(.fi-fo-repeater-item, .fi-fo-builder-item, .fi-fo-file-upload .filepond--panel-root, .fi-ta-filters, .fi-fo-rich-editor, .fi-fo-markdown-editor) {
        border-radius: var(--radio-form);
    }

    /* =====================================================================
       Capa 3: tarjetas de contenido y KPI (20 px)
       ===================================================================== */

    html :is(
        .dd-card, .conv-card, .mis-card, .hist-card, .gp-card, .inf-card, .cal-card,
        .mis-stat, .prop-stat, .prop-item, .meta-box, .detail-box, .evidence-row,
        .upload-box, .empty-state, .mis-empty, .prop-empty, .gp-empty, .hist-vacio,
        .ar-tarjeta, .bit-tarjeta, .desc-tarjeta, .hac-tarjeta, .ppr-card, .role-card,
        .rv-tarjeta, .fuente-stat, .gp-stat, .preview-stat, .ppr-resumen-item
    ),
    html .fi-main .fi-wi-stats-overview-stat {
        border-color: var(--vidrio-borde);
        border-radius: var(--radio-tarjeta);
        background-color: var(--vidrio-tarjeta);
        background-image: var(--vidrio-reflejo), var(--vidrio-luz-tarjeta);
        -webkit-backdrop-filter: var(--vidrio-blur);
        backdrop-filter: var(--vidrio-blur);
        box-shadow: var(--vidrio-brillo), var(--vidrio-contorno), var(--vidrio-sombra-tarjeta);
        transition:
            transform 420ms var(--mov-resorte),
            border-color var(--mov-medio) var(--mov-salida),
            box-shadow var(--mov-medio) var(--mov-salida),
            background-color var(--mov-medio) var(--mov-salida);
        animation: vidrio-subir .5s var(--mov-salida) backwards;
        animation-delay: calc(80ms + var(--vi, 0) * 50ms);
    }

    /* Tarjetas de estadística comunes: sus estilos base traen !important. */
    html .fi-main :is(.stat, .stat-card, .summary-card) {
        border-color: var(--vidrio-borde) !important;
        border-radius: var(--radio-tarjeta) !important;
        background-color: var(--vidrio-tarjeta);
        background-image: var(--vidrio-reflejo), var(--vidrio-luz-tarjeta);
        -webkit-backdrop-filter: var(--vidrio-blur);
        backdrop-filter: var(--vidrio-blur);
        box-shadow: var(--vidrio-brillo), var(--vidrio-contorno), var(--vidrio-sombra-tarjeta) !important;
        transition:
            transform 420ms var(--mov-resorte),
            border-color var(--mov-medio) var(--mov-salida),
            box-shadow var(--mov-medio) var(--mov-salida),
            background-color var(--mov-medio) var(--mov-salida);
        animation: vidrio-subir .5s var(--mov-salida) backwards;
        animation-delay: calc(80ms + var(--vi, 0) * 50ms);
    }

    /* Tarjetas de convocatoria con el color de su tipo (Financiamiento azul,
       Beca morado, Premio ámbar, Concurso rosa, Evento turquesa, Formación
       verde). Cada tarjeta trae --tipo y --tipo-suave
       (Convocatoria::estiloTipo()): franja superior del color y un tinte
       suave que se desvanece hacia abajo. */
    html .fi-main .con-tipo {
        border-top: 4px solid var(--tipo, #1D4ED8);
        background-image:
            linear-gradient(180deg, color-mix(in srgb, var(--tipo-suave, #DBEAFE) 85%, transparent) 0%, transparent 55%),
            var(--vidrio-reflejo), var(--vidrio-luz-tarjeta);
    }

    html .fi-main .con-tipo:hover {
        border-top-color: var(--tipo, #1D4ED8);
        box-shadow:
            var(--vidrio-brillo), var(--vidrio-contorno-hover), var(--vidrio-sombra-hover),
            0 12px 28px -12px color-mix(in srgb, var(--tipo, #1D4ED8) 55%, transparent);
    }

    /* Las no disponibles (Mis convocatorias) se ven apagadas aunque tengan tipo. */
    html .fi-main .con-tipo.unavailable {
        border-top-color: #CBD5E1;
        background-image: var(--vidrio-reflejo), var(--vidrio-luz-tarjeta);
    }

    /* Las propuestas conservan su borde izquierdo con el color del estado. */
    html .prop-item {
        border-left-color: var(--color-estado, #CBD5E1);
    }

    /* Hover: las tarjetas suben 4 px; las filas 2 px. Las que tienen estado
       (.activo, .unavailable, .selected) conservan su borde y anillo. */
    @media (hover: hover) {
        html .fi-main :is(
            .dd-stat, .dd-conv, .conv-card, .mis-card, .hist-card, .gp-card, .cal-card,
            .mis-stat, .prop-stat, .ar-tarjeta, .bit-tarjeta, .desc-tarjeta, .hac-tarjeta,
            .ppr-card, .role-card, .rv-tarjeta, .fuente-stat, .gp-stat, .preview-stat,
            .stat, .stat-card, .summary-card, .fi-wi-stats-overview-stat
        ):hover {
            transform: translateY(-4px);
        }

        html .fi-main :is(
            .dd-stat, .dd-conv, .conv-card, .mis-card, .hist-card, .gp-card, .cal-card,
            .mis-stat, .prop-stat, .ar-tarjeta, .bit-tarjeta, .desc-tarjeta, .hac-tarjeta,
            .ppr-card, .role-card, .rv-tarjeta, .fuente-stat, .gp-stat, .preview-stat,
            .fi-wi-stats-overview-stat
        ):where(:not(.activo, .activa, .active, .selected, .unavailable)):hover {
            border-color: var(--vidrio-borde-hover);
            background-color: var(--vidrio-hover);
            box-shadow: var(--vidrio-brillo), var(--vidrio-contorno-hover), var(--vidrio-sombra-hover), var(--vidrio-halo-hover);
        }

        html .fi-main :is(.stat, .stat-card, .summary-card):hover {
            border-color: var(--vidrio-borde-hover) !important;
            background-color: var(--vidrio-hover);
            box-shadow: var(--vidrio-brillo), var(--vidrio-contorno-hover), var(--vidrio-sombra-hover), var(--vidrio-halo-hover) !important;
        }

        html .fi-main :is(.prop-item, .evidence-row, .notification-item):hover {
            transform: translateY(-2px);
            box-shadow: var(--vidrio-brillo), var(--vidrio-contorno-hover), 0 10px 28px rgba(15, 42, 87, .12);
        }
    }

    html .notification-item {
        transition: transform 420ms var(--mov-resorte), box-shadow var(--mov-medio) var(--mov-salida), background-color var(--mov-medio) var(--mov-salida);
    }

    /* KPI: íconos de cristal y cifras destacadas (mismo tamaño y color). */
    html .fi-main :is(.dd-stat-icono, .stat-icon, .prop-stat-icono, .fi-wi-stats-overview-stat-icon) {
        border-radius: 14px !important;
        background-image: linear-gradient(180deg, rgba(255, 255, 255, .45), rgba(255, 255, 255, 0) 70%);
        box-shadow:
            inset 0 1px 0 rgba(255, 255, 255, .7),
            inset 0 0 0 1px rgba(255, 255, 255, .35),
            0 6px 14px -6px rgba(15, 42, 87, .25);
        transition: transform 420ms var(--mov-resorte), box-shadow var(--mov-medio) var(--mov-salida);
    }

    html .fi-main :is(.dd-stat-valor, .stat-value, .summary-value, .mis-stat-value, .prop-stat-number, .fi-wi-stats-overview-stat-value) {
        letter-spacing: -.015em;
        font-variant-numeric: tabular-nums;
        text-shadow: 0 1px 0 rgba(255, 255, 255, .9), 0 6px 18px rgba(26, 75, 140, .12);
    }

    @media (hover: hover) {
        html .fi-main :is(.dd-stat, .stat, .stat-card, .mis-stat, .prop-stat):hover :is(.dd-stat-icono, .stat-icon, .prop-stat-icono) {
            transform: scale(1.08) translateY(-1px);
        }
    }

    /* Resplandor del color del ícono en las tarjetas de estadística del dashboard. */
    html .fi-main .dd-stat:has(.dd-azul) { background-image: var(--vidrio-reflejo), radial-gradient(120% 110% at 0% 0%, rgba(26, 75, 140, .13), rgba(26, 75, 140, 0) 55%); }
    html .fi-main .dd-stat:has(.dd-morado) { background-image: var(--vidrio-reflejo), radial-gradient(120% 110% at 0% 0%, rgba(124, 58, 237, .11), rgba(124, 58, 237, 0) 55%); }
    html .fi-main .dd-stat:has(.dd-verde) { background-image: var(--vidrio-reflejo), radial-gradient(120% 110% at 0% 0%, rgba(5, 150, 105, .11), rgba(5, 150, 105, 0) 55%); }
    html .fi-main .dd-stat:has(.dd-ambar) { background-image: var(--vidrio-reflejo), radial-gradient(120% 110% at 0% 0%, rgba(217, 119, 6, .11), rgba(217, 119, 6, 0) 55%); }

    @media (hover: hover) {
        html .fi-main .dd-stat:has(.dd-morado):hover { box-shadow: var(--vidrio-brillo), var(--vidrio-sombra-hover), 0 0 0 1px rgba(124, 58, 237, .16), 0 22px 44px -16px rgba(124, 58, 237, .28); }
        html .fi-main .dd-stat:has(.dd-verde):hover { box-shadow: var(--vidrio-brillo), var(--vidrio-sombra-hover), 0 0 0 1px rgba(5, 150, 105, .16), 0 22px 44px -16px rgba(5, 150, 105, .26); }
        html .fi-main .dd-stat:has(.dd-ambar):hover { box-shadow: var(--vidrio-brillo), var(--vidrio-sombra-hover), 0 0 0 1px rgba(217, 119, 6, .16), 0 22px 44px -16px rgba(217, 119, 6, .26); }
    }

    /* Áreas internas de información: solo se superpone luz, conservan su color. */
    html .fi-main :is(.dd-dato, .summary-box, .summary-item, .info-box, .readonly, .progress-info) {
        border-radius: 12px;
        background-image: linear-gradient(180deg, rgba(255, 255, 255, .75) 0%, rgba(255, 255, 255, 0) 70%);
        box-shadow:
            inset 0 1px 0 rgba(255, 255, 255, .9),
            inset 0 0 0 1px rgba(26, 75, 140, .05),
            0 2px 8px -4px rgba(15, 42, 87, .08);
    }

    html .fi-main .dd-dato-alerta {
        box-shadow:
            inset 0 1px 0 rgba(255, 255, 255, .8),
            inset 0 0 0 1px rgba(217, 119, 6, .12),
            0 4px 12px -6px rgba(217, 119, 6, .25);
    }

    html .fi-main .card-header {
        background-image: linear-gradient(90deg, rgba(26, 75, 140, .055) 0%, rgba(59, 130, 246, .025) 45%, rgba(26, 75, 140, 0) 80%);
        border-bottom-color: var(--vidrio-separador);
    }

    html .fi-main :is(.notification-item, .sidebar-row, .summary-row, .total-row, .security-row) {
        border-bottom-color: var(--vidrio-separador);
    }

    /* ---------- Administrador y Directivo: cajas internas de información ----------
       Avisos, notas, cifras, permisos, pasos del flujo y estados. Solo se
       superpone luz y se redondean: cada caja conserva su color de fondo y borde. */
    html .fi-main :is(
        .amount-box, .ar-fila, .ar-vacio, .check-item, .config-empty, .config-item,
        .context-box, .desc-aviso, .det-cifra, .det-permiso, .empty-activity, .empty-box,
        .engine-box, .imp-res, .info-item, .notice, .permission, .preview, .proposal-state,
        .protected-box, .readonly-value, .resolved-box, .small-stat, .state-box, .status-box,
        .ultimo-acceso, .visual-note, .warning-box, .workflow-step, .bit-contexto,
        .readonly-warning, .fuentes-summary .stat
    ) {
        border-radius: 14px;
        background-image: linear-gradient(180deg, rgba(255, 255, 255, .7) 0%, rgba(255, 255, 255, 0) 70%);
        box-shadow:
            inset 0 1px 0 rgba(255, 255, 255, .9),
            inset 0 0 0 1px rgba(255, 255, 255, .35),
            0 2px 10px -4px rgba(15, 42, 87, .10);
        transition: box-shadow var(--mov-medio) var(--mov-salida), transform var(--mov-medio) var(--mov-salida);
    }

    /* Avisos sueltos sobre el fondo azul (fuera de una tarjeta): un poco más de presencia. */
    html .fi-main :is(.notice, .desc-aviso, .context-box, .bit-contexto, .readonly-warning) {
        border-radius: var(--radio-form);
        box-shadow:
            inset 0 1px 0 rgba(255, 255, 255, .9),
            inset 0 0 0 1px rgba(255, 255, 255, .4),
            var(--vidrio-sombra-tarjeta);
    }

    /* Opciones seleccionables (tipos de reporte, formatos, modos de importación):
       tarjetas de cristal. "html body" pesa (0,1,2): gana a su regla base
       (button.report-type) y pierde ante su estado activo, que conserva su color. */
    html body :is(.report-type, .format-option, .imp-modo) {
        border-color: var(--vidrio-borde);
        border-radius: var(--radio-form);
        background-color: var(--vidrio-tarjeta);
        background-image: var(--vidrio-reflejo), var(--vidrio-luz-tarjeta);
        box-shadow: var(--vidrio-brillo), var(--vidrio-contorno), var(--vidrio-sombra-tarjeta);
        transition:
            transform var(--mov-rapido) var(--mov-salida),
            border-color var(--mov-rapido) var(--mov-salida),
            box-shadow var(--mov-rapido) var(--mov-salida),
            background-color var(--mov-rapido) var(--mov-salida);
    }

    @media (hover: hover) {
        html body :is(.report-type, .format-option, .imp-modo):hover {
            transform: translateY(-3px);
        }

        html body :is(.report-type, .format-option, .imp-modo):where(:not(.active, .activo)):hover {
            background-color: var(--vidrio-hover);
            box-shadow: var(--vidrio-brillo), var(--vidrio-contorno-hover), var(--vidrio-sombra-hover), var(--vidrio-halo-hover);
        }
    }

    html body :is(.report-type, .format-option, .imp-modo):active {
        transform: scale(.98);
    }

    /* Íconos redondos de actividad reciente y casillas de permisos. */
    html .fi-main .ar-icono {
        border-radius: 999px;
        box-shadow: inset 0 1px 0 rgba(255, 255, 255, .7), 0 4px 10px -4px rgba(15, 42, 87, .25);
    }

    /* =====================================================================
       Banner de los dashboards
       ===================================================================== */

    html .fi-main .dd-hero {
        border: 1px solid var(--vidrio-borde-oscuro);
        border-radius: var(--radio-panel);
        box-shadow:
            var(--vidrio-brillo-oscuro),
            inset 0 -40px 60px -40px rgba(var(--acento-rgb), .25),
            0 8px 32px rgba(15, 42, 87, .25),
            0 28px 60px -24px rgba(var(--acento-rgb), .45);
        animation: vidrio-subir .55s var(--mov-salida) backwards;
    }

    html .fi-main .dd-hero-deco {
        animation: vidrio-respirar 7s ease-in-out infinite;
    }

    html .fi-main .dd-hero-btn {
        -webkit-backdrop-filter: blur(12px) saturate(140%);
        backdrop-filter: blur(12px) saturate(140%);
    }

    /* =====================================================================
       Botones (pastilla)
       ===================================================================== */

    /* Todos: pastilla, reflejo de cristal, destello al pasar el cursor, 250 ms. */
    html .fi-main :is(
        .btn, .btn-primary, .btn-secondary, .btn-clear, .btn-detail, .btn-official,
        .btn-save, .btn-itsva, .mini-btn, .tiny-btn, .save-btn, .secondary-btn,
        .cancel-btn, .action-button, .action-btn, .primary-button, .primary-btn,
        .secondary-button, .clear-button, .disabled-button, .remove-button, .remove-btn,
        .order-btn, .filter-btn, .notification-btn, .item-btn, .gp-button, .inf-btn,
        .cal-btn, .prop-btn, .detalle-btn, .dd-btn, .dd-hero-btn, .edit-link, .file-btn,
        .back-link, .button, .edit-btn, .edit-button, .fp-btn, .generate-btn, .imp-btn,
        .ppr-btn, .reciente-btn, .rv-boton, .security-btn, .itsva-pag-btn,
        .itsva-interruptor-btn, .fi-btn, .fi-icon-btn, .fi-pagination-item-btn
    ) {
        border-radius: 999px !important;
        background-image: var(--boton-destello), var(--boton-reflejo);
        background-size: 260% 100%, 100% 100%;
        background-position: 130% 0, 0 0;
        background-repeat: no-repeat;
        transition:
            background-color var(--mov-rapido) var(--mov-salida),
            background-position 700ms var(--mov-salida),
            border-color var(--mov-rapido) var(--mov-salida),
            color var(--mov-rapido) var(--mov-salida),
            box-shadow var(--mov-rapido) var(--mov-salida),
            opacity var(--mov-rapido) var(--mov-salida),
            transform var(--mov-rapido) var(--mov-salida);
    }

    /* Secundarios (blancos): cristal translúcido. Sus variantes de color
       (.primary, .active, .rv-verde, .imp-btn-azul…) no se tocan. */
    html :is(
        .btn, .mini-btn, .edit-link, .file-btn, .back-link, .btn-clear, .btn-official,
        .btn-secondary, .cal-btn, .clear-button, .detalle-btn-secondary, .filter-btn,
        .gp-button, .inf-btn, .notification-btn, .item-btn, .order-btn, .prop-btn,
        .secondary-btn, .cancel-btn, .secondary-button, .tiny-btn, .itsva-pag-btn,
        .action-btn, .action-button, .button, .edit-btn, .edit-button, .fp-btn,
        .imp-btn-blanco, .imp-btn-gris, .rv-boton, .security-btn
    ):where(:not(
        .btn-primary, .inf-btn-azul, .inf-btn-rojo, .prop-btn-main, .cal-btn-primary,
        .primary-button, .primary-btn, .btn-itsva:not(.btn-secondary), .btn-save, .save-btn, .generate-btn,
        .detalle-btn-primary, .dd-btn-primario, .dd-hero-btn-primario,
        .imp-btn-azul, .imp-btn-ambar, .fp-btn-quitar, .rv-verde, .rv-rojo,
        .itsva-pag-actual, .itsva-pag-off, .active, .activa, .primary, .warning, .saved,
        .dictamen-rechazar, :disabled, [disabled]
    )) {
        border-color: rgba(255, 255, 255, .95);
        background-color: rgba(255, 255, 255, .62);
        -webkit-backdrop-filter: blur(14px) saturate(140%);
        backdrop-filter: blur(14px) saturate(140%);
        box-shadow:
            inset 0 1px 0 rgba(255, 255, 255, .95),
            0 0 0 1px rgba(26, 75, 140, .08),
            0 4px 12px -4px rgba(15, 42, 87, .18);
    }

    /* Principales: su color sólido de siempre, brillo interior y halo del acento. */
    html .fi-main :is(
        .btn-primary, .btn-save:not(.saved), .btn-itsva, .cal-btn-primary, .detalle-btn-primary,
        .dd-btn-primario, .dd-btn-morado, .dd-btn-verde, .dd-hero-btn-primario, .inf-btn-azul,
        .prop-btn-main, .primary-button, .primary-btn, .save-btn, .generate-btn, .imp-btn-azul,
        .action-btn.primary, .action-button.primary, .button.primary, .filter-btn.active,
        .itsva-pag-actual, .fi-btn.fi-color-primary:not(.fi-outlined)
    ) {
        box-shadow:
            inset 0 1px 0 rgba(255, 255, 255, .35),
            inset 0 0 0 1px rgba(255, 255, 255, .18),
            inset 0 -2px 4px rgba(0, 0, 0, .12),
            0 2px 4px rgba(15, 42, 87, .14),
            0 8px 22px -4px rgba(var(--acento-rgb), .60),
            0 0 18px -2px rgba(var(--acento-rgb), .35);
    }

    /* Hover: sube 2 px (principales 3 px) y cruza el destello. */
    html .fi-main :is(
        .btn, .btn-primary, .btn-secondary, .btn-clear, .btn-detail, .btn-official,
        .btn-save, .btn-itsva, .mini-btn, .tiny-btn, .save-btn, .secondary-btn,
        .cancel-btn, .action-button, .action-btn, .primary-button, .primary-btn,
        .secondary-button, .clear-button, .remove-button, .remove-btn,
        .order-btn, .filter-btn, .notification-btn, .item-btn, .gp-button, .inf-btn,
        .cal-btn, .prop-btn, .detalle-btn, .dd-btn, .dd-hero-btn, .edit-link, .file-btn,
        .back-link, .button, .edit-btn, .edit-button, .fp-btn, .generate-btn, .imp-btn,
        .ppr-btn, .reciente-btn, .rv-boton, .security-btn, .itsva-pag-btn,
        .itsva-interruptor-btn, .fi-btn, .fi-icon-btn, .fi-pagination-item-btn
    ):not(:disabled, [disabled], .fi-disabled, .itsva-pag-off):hover {
        transform: translateY(-2px);
        background-position: -30% 0, 0 0;
        box-shadow:
            inset 0 1px 0 rgba(255, 255, 255, .9),
            0 0 0 1px rgba(26, 75, 140, .08),
            0 10px 22px -8px rgba(15, 42, 87, .22);
    }

    html .fi-main :is(
        .btn-primary, .btn-save:not(.saved), .btn-itsva, .cal-btn-primary, .detalle-btn-primary,
        .dd-btn-primario, .dd-btn-morado, .dd-btn-verde, .dd-hero-btn-primario, .inf-btn-azul,
        .prop-btn-main, .primary-button, .primary-btn, .save-btn, .generate-btn, .imp-btn-azul,
        .action-btn.primary, .action-button.primary, .button.primary, .filter-btn.active,
        .fi-btn.fi-color-primary:not(.fi-outlined)
    ):not(:disabled, [disabled], .fi-disabled):hover {
        transform: translateY(-3px);
        box-shadow:
            inset 0 1px 0 rgba(255, 255, 255, .4),
            inset 0 0 0 1px rgba(255, 255, 255, .22),
            inset 0 -2px 4px rgba(0, 0, 0, .12),
            0 4px 8px rgba(15, 42, 87, .14),
            0 14px 30px -6px rgba(var(--acento-rgb), .65),
            0 0 28px 0 rgba(var(--acento-rgb), .45);
    }

    /* El botón translúcido del banner oscuro conserva su sombra oscura. */
    html .fi-main .dd-hero-btn:not(.dd-hero-btn-primario):hover {
        box-shadow: inset 0 1px 0 rgba(255, 255, 255, .22), 0 10px 24px rgba(0, 0, 0, .25);
    }

    /* Clic: presión. */
    html .fi-main :is(
        .btn, .btn-primary, .btn-secondary, .btn-clear, .btn-detail, .btn-official,
        .btn-save, .btn-itsva, .mini-btn, .tiny-btn, .save-btn, .secondary-btn,
        .cancel-btn, .action-button, .action-btn, .primary-button, .primary-btn,
        .secondary-button, .clear-button, .remove-button, .remove-btn,
        .order-btn, .filter-btn, .notification-btn, .item-btn, .gp-button, .inf-btn,
        .cal-btn, .prop-btn, .detalle-btn, .dd-btn, .dd-hero-btn, .edit-link, .file-btn,
        .back-link, .button, .edit-btn, .edit-button, .fp-btn, .generate-btn, .imp-btn,
        .ppr-btn, .reciente-btn, .rv-boton, .security-btn, .itsva-pag-btn,
        .itsva-interruptor-btn, .fi-btn, .fi-icon-btn, .fi-pagination-item-btn
    ):not(:disabled, [disabled], .fi-disabled):active {
        transform: translateY(0) scale(.97);
        box-shadow: inset 0 1px 2px rgba(15, 42, 87, .14), 0 1px 2px rgba(15, 42, 87, .10);
        transition-duration: 90ms;
    }

    /* Deshabilitados: claramente diferenciados (atenuados, sin relieve ni movimiento). */
    html .fi-main :is(
        .btn, .btn-primary, .btn-secondary, .btn-clear, .btn-detail, .btn-official,
        .btn-save, .btn-itsva, .mini-btn, .tiny-btn, .save-btn, .secondary-btn,
        .cancel-btn, .action-button, .action-btn, .primary-button, .primary-btn,
        .secondary-button, .clear-button, .disabled-button, .remove-button, .remove-btn,
        .order-btn, .filter-btn, .notification-btn, .item-btn, .gp-button, .inf-btn,
        .cal-btn, .prop-btn, .detalle-btn, .dd-btn, .edit-link, .file-btn,
        .button, .edit-btn, .edit-button, .fp-btn, .generate-btn, .imp-btn,
        .ppr-btn, .reciente-btn, .rv-boton, .security-btn, .itsva-pag-btn, .fi-btn
    ):is(:disabled, [disabled], [aria-disabled="true"], .fi-disabled, .itsva-pag-off) {
        opacity: .55;
        filter: saturate(.6);
        cursor: not-allowed;
        background-image: none;
        box-shadow: none !important;
        transform: none !important;
    }

    /* Acciones de las filas en las tablas de Filament (Ver, Editar, Eliminar…):
       mismo lenguaje que los demás botones, con el color de cada acción. */
    html .fi-main .fi-ta-actions :is(.fi-link, .fi-icon-btn) {
        padding: 4px 10px;
        border-radius: 999px;
        background-color: rgba(255, 255, 255, .62);
        box-shadow: inset 0 1px 0 rgba(255, 255, 255, .95), 0 0 0 1px rgba(26, 75, 140, .08), 0 2px 6px -2px rgba(15, 42, 87, .12);
        transition: transform var(--mov-rapido) var(--mov-salida), box-shadow var(--mov-rapido) var(--mov-salida), background-color var(--mov-rapido) var(--mov-salida);
    }

    html .fi-main .fi-ta-actions .fi-icon-btn {
        padding: 6px;
    }

    html .fi-main .fi-ta-actions :is(.fi-link, .fi-icon-btn):hover {
        transform: translateY(-2px);
        background-color: rgba(255, 255, 255, .95);
        box-shadow: inset 0 1px 0 rgba(255, 255, 255, .95), 0 0 0 1px rgba(26, 75, 140, .12), 0 8px 16px -6px rgba(15, 42, 87, .22);
    }

    html .fi-main .fi-ta-actions :is(.fi-link, .fi-icon-btn):active {
        transform: scale(.97);
    }

    /* Botones de ícono (favoritos): círculos con latido al marcarse. */
    html .fi-main :is(.btn-fav, .dd-fav, .detalle-btn-fav, .favorite-button) {
        border-radius: 999px !important;
        transition: background-color var(--mov-rapido) var(--mov-salida), border-color var(--mov-rapido) var(--mov-salida), color var(--mov-rapido) var(--mov-salida), transform 380ms var(--mov-resorte);
    }

    html .fi-main :is(.btn-fav, .dd-fav, .detalle-btn-fav, .favorite-button):hover { transform: scale(1.08); }
    html .fi-main :is(.btn-fav, .dd-fav, .detalle-btn-fav, .favorite-button):active { transform: scale(.9); }

    html .fi-main :is(.btn-fav.activa, .dd-fav-activo) svg {
        animation: vidrio-latido .45s var(--mov-resorte);
    }

    /* Foco accesible con el color del panel. */
    html body.fi-body :is(button, a, [role="button"], [data-href], [tabindex]):focus-visible {
        outline: 2px solid rgba(var(--acento-rgb), .9);
        outline-offset: 3px;
    }

    /* Pestañas: pastilla. */
    html body.fi-body :is(.mis-tab, .prop-tab, .itsva-pestana, .ppr-pestana, .fi-tabs-item) {
        border-radius: 999px !important;
        transition: background-color var(--mov-rapido) var(--mov-salida), color var(--mov-rapido) var(--mov-salida), border-color var(--mov-rapido) var(--mov-salida), box-shadow var(--mov-rapido) var(--mov-salida);
    }

    /* Grupos de pestañas propios (Mis propuestas, Mis convocatorias, Propuestas
       por revisar, pestañas del Administrador): selector segmentado de cristal.
       La barra es una pastilla de cristal claro y la pestaña activa una
       pastilla blanca brillante; cada pestaña conserva su color de texto. */
    html :is(.prop-tabs, .mis-tabs, .ppr-pestanas, .itsva-pestanas) {
        display: flex;
        gap: 4px;
        width: fit-content;
        max-width: 100%;
        overflow-x: auto;
        padding: 5px;
        border: 1px solid var(--vidrio-borde);
        border-radius: 999px;
        background-color: var(--vidrio-panel);
        background-image: var(--vidrio-reflejo);
        -webkit-backdrop-filter: var(--vidrio-blur);
        backdrop-filter: var(--vidrio-blur);
        box-shadow: var(--vidrio-brillo), var(--vidrio-contorno), var(--vidrio-sombra-tarjeta);
        scrollbar-width: none;
    }

    html :is(.prop-tab, .mis-tab, .ppr-pestana, .itsva-pestana) {
        margin: 0;
        padding: 9px 18px;
        border: 0;
        border-radius: 999px;
        background-color: transparent;
        white-space: nowrap;
        transition:
            background-color var(--mov-rapido) var(--mov-salida),
            color var(--mov-rapido) var(--mov-salida),
            box-shadow var(--mov-rapido) var(--mov-salida),
            transform var(--mov-rapido) var(--mov-salida);
    }

    html :is(.prop-tab, .mis-tab, .ppr-pestana, .itsva-pestana):not(.activa, .active):hover {
        background-color: rgba(255, 255, 255, .6);
    }

    html :is(.prop-tab, .mis-tab, .ppr-pestana, .itsva-pestana):is(.activa, .active) {
        border: 0;
        background-color: #fff;
        background-image: linear-gradient(180deg, rgba(255, 255, 255, 1), rgba(244, 246, 250, .9));
        box-shadow:
            inset 0 1px 0 rgba(255, 255, 255, 1),
            0 0 0 1px rgba(var(--acento-rgb), .12),
            0 6px 16px -6px rgba(var(--acento-rgb), .45);
    }

    html :is(.prop-tab, .mis-tab, .ppr-pestana, .itsva-pestana):active {
        transform: scale(.97);
    }

    html .fi-main .fi-tabs {
        border-radius: 999px;
        background-color: var(--vidrio-panel);
        -webkit-backdrop-filter: var(--vidrio-blur);
        backdrop-filter: var(--vidrio-blur);
        box-shadow: var(--vidrio-brillo), var(--vidrio-contorno), var(--vidrio-sombra-tarjeta);
    }

    html body.fi-body .step {
        transition: background-color var(--mov-rapido) var(--mov-salida), color var(--mov-rapido) var(--mov-salida), border-color var(--mov-rapido) var(--mov-salida), box-shadow var(--mov-rapido) var(--mov-salida);
    }

    /* =====================================================================
       Paginación
       ===================================================================== */

    html .fi-main .fi-pagination-items {
        border-radius: 999px;
        overflow: hidden;
        background-color: var(--vidrio-panel);
        -webkit-backdrop-filter: var(--vidrio-blur);
        backdrop-filter: var(--vidrio-blur);
        box-shadow: var(--vidrio-brillo), var(--vidrio-contorno);
    }

    /* =====================================================================
       Badges, estados y avatares (círculo / pastilla)
       ===================================================================== */

    html body.fi-body :is(
        .dd-badge, .dd-categoria, .status-badge, .section-badge, .status, .estado-envio,
        .badge, .bit-chip, .chip, .count-badge, .dd-actividad-etiqueta, .dd-pastilla,
        .det-chip, .hac-chip, .ppr-chip, .result-badge, .role-badge, .rv-chip, .fi-badge
    ) {
        border-radius: 999px !important;
        background-image: linear-gradient(180deg, rgba(255, 255, 255, .35), rgba(255, 255, 255, 0));
        box-shadow: inset 0 1px 0 rgba(255, 255, 255, .55), inset 0 0 0 1px rgba(255, 255, 255, .25);
    }

    html body.fi-body :is(.fi-avatar, .itsva-avatar, .itsva-menu-avatar, .fp-foto, .avatar) {
        border-radius: 999px;
    }

    /* =====================================================================
       Inputs (14 px; áreas de texto 16 px)
       ===================================================================== */

    /* Radio. */
    html .fi-main :is(
        .input, .select, .form-input, .itsva-input, .itsva-select, .mis-input, .mis-select,
        .gp-input, .gp-select, .priority-select
    ),
    html .fi-main :is(.field, .inf-campo, .hist-filtros, .prop-filtros, .bit-filtros, .hac-filtros, .ppr-filtros, .imp-fila, .rv-campo) :is(input:not([type="checkbox"], [type="radio"], [type="file"], [type="range"]), select) {
        border-radius: var(--radio-input) !important;
    }

    html .fi-main :is(.textarea, .itsva-textarea, .notes-textarea),
    html .fi-main :is(.field, .inf-campo, .dictamen, .rv-campo) textarea {
        border-radius: var(--radio-form) !important;
    }

    /* Fondo de cristal con especificidad baja: los deshabilitados y de solo
       lectura conservan su gris. */
    html :is(
        .input, .select, .form-input, .textarea, .itsva-input, .itsva-select, .itsva-textarea,
        .mis-input, .mis-select, .gp-input, .gp-select, .priority-select, .notes-textarea
    ) {
        background-color: rgba(255, 255, 255, .74);
        box-shadow: inset 0 1px 2px rgba(15, 42, 87, .05);
        transition: background-color var(--mov-rapido) var(--mov-salida), border-color var(--mov-rapido) var(--mov-salida), box-shadow var(--mov-rapido) var(--mov-salida);
    }

    /* Enfoque: fondo blanco y anillo del color del panel (el borde de cada
       vista se conserva). */
    html .fi-main :is(
        .input, .select, .form-input, .textarea, .itsva-input, .itsva-select, .itsva-textarea,
        .mis-input, .mis-select, .gp-input, .gp-select, .priority-select, .notes-textarea
    ):focus,
    html .fi-main :is(.field, .inf-campo, .dictamen, .hist-filtros, .prop-filtros, .bit-filtros, .hac-filtros, .ppr-filtros, .imp-fila, .rv-campo) :is(input, select, textarea):focus {
        background-color: #fff;
        box-shadow: 0 0 0 4px rgba(var(--acento-rgb), .14) !important;
        outline: none;
    }

    html .fi-main :is(.field, .inf-campo, .rv-campo):focus-within > label {
        color: rgb(var(--acento-rgb));
        transition: color var(--mov-rapido) var(--mov-salida);
    }

    html .fi-main :is(input, textarea)::placeholder,
    html body.fi-body .itsva-header-busqueda input::placeholder {
        opacity: .7;
        transition: opacity var(--mov-rapido) var(--mov-salida);
    }

    html .fi-main :is(input, textarea):focus::placeholder,
    html body.fi-body .itsva-header-busqueda input:focus::placeholder {
        opacity: .45;
    }

    html .fi-main :is(.field-error, .fi-fo-field-wrp-error-message) {
        animation: vidrio-subir .3s var(--mov-salida) backwards;
    }

    /* Campos de Filament (formularios de recursos, filtros y buscadores de tablas). */
    html .fi-input-wrp {
        border-radius: var(--radio-input);
        background-color: rgba(255, 255, 255, .74);
        transition: box-shadow var(--mov-rapido) var(--mov-salida), background-color var(--mov-rapido) var(--mov-salida);
    }

    html body.fi-body .fi-input-wrp:has(textarea) {
        border-radius: var(--radio-form);
    }

    html body.fi-body .fi-input-wrp:focus-within {
        background-color: #fff;
        box-shadow: 0 0 0 4px rgba(var(--acento-rgb), .14);
    }


    /* =====================================================================
       Selectores (<select>) y su lista desplegable
       ===================================================================== */

    /* Selectores propios de las vistas (no los de Filament, que van dentro de
       .fi-input-wrp y tienen su propio fondo). */
    html .fi-main select:not([multiple], [size], .fi-select-input) {
        padding-right: 38px;
        cursor: pointer;
        transition:
            background-color var(--mov-rapido) var(--mov-salida),
            border-color var(--mov-rapido) var(--mov-salida),
            box-shadow var(--mov-rapido) var(--mov-salida),
            transform var(--mov-rapido) var(--mov-salida);
    }

    html .fi-main select:not([multiple], [size], .fi-select-input):not(:disabled):hover {
        background-color: rgba(255, 255, 255, .92);
        box-shadow: inset 0 1px 0 rgba(255, 255, 255, .95), 0 0 0 1px rgba(26, 75, 140, .10), 0 6px 14px -6px rgba(15, 42, 87, .18);
    }

    /* Navegadores sin lista personalizable: flecha propia a juego. */
    @supports not (appearance: base-select) {
        html .fi-main select:not([multiple], [size], .fi-select-input) {
            -webkit-appearance: none;
            appearance: none;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%2364748B' stroke-width='2.2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 14px center;
            background-size: 14px 14px;
        }
    }

    /* Chrome y Edge: la lista desplegable también se vuelve de cristal. */
    @supports (appearance: base-select) {
        html .fi-main select:not([multiple], [size]),
        html .fi-main select:not([multiple], [size])::picker(select) {
            appearance: base-select;
        }

        html .fi-main select:not([multiple], [size]) {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        /* Filament dibuja su flecha como imagen de fondo: la sustituye la propia. */
        html .fi-main select.fi-select-input:not([multiple], [size]) {
            background-image: none;
        }

        html .fi-main select:not([multiple], [size])::picker-icon {
            margin-left: auto;
            color: rgba(var(--acento-rgb), .85);
            transition: rotate var(--mov-medio) var(--mov-salida);
        }

        html .fi-main select:not([multiple], [size]):open::picker-icon {
            rotate: 180deg;
        }

        /* Panel de la lista: cristal flotante, 16 px. */
        html .fi-main select:not([multiple], [size])::picker(select) {
            margin-block: 6px;
            padding: 6px;
            border: 1px solid var(--vidrio-borde);
            border-radius: var(--radio-form);
            background: var(--vidrio-flotante);
            background-image: var(--vidrio-reflejo);
            -webkit-backdrop-filter: var(--vidrio-blur);
            backdrop-filter: var(--vidrio-blur);
            box-shadow: var(--vidrio-brillo), var(--vidrio-contorno), var(--vidrio-sombra-flotante);
            opacity: 0;
            translate: 0 -6px;
            transition:
                opacity 200ms var(--mov-salida),
                translate 200ms var(--mov-salida),
                display 200ms allow-discrete,
                overlay 200ms allow-discrete;
        }

        html .fi-main select:not([multiple], [size]):open::picker(select) {
            opacity: 1;
            translate: 0 0;
        }

        @starting-style {
            html .fi-main select:not([multiple], [size]):open::picker(select) {
                opacity: 0;
                translate: 0 -6px;
            }
        }

        /* Opciones: redondeadas, con hover suave y la elegida en el color del panel
           (como el resaltado azul que ya tenía la lista). */
        html .fi-main select:not([multiple], [size]) option {
            padding: 8px 12px;
            border-radius: 10px;
            transition: background-color var(--mov-rapido) var(--mov-salida), color var(--mov-rapido) var(--mov-salida);
        }

        html .fi-main select:not([multiple], [size]) option:hover,
        html .fi-main select:not([multiple], [size]) option:focus-visible {
            background-color: rgba(var(--acento-rgb), .09);
            outline: none;
        }

        html .fi-main select:not([multiple], [size]) option:checked {
            background-color: rgb(var(--acento-rgb));
            background-image: linear-gradient(180deg, rgba(255, 255, 255, .22), rgba(255, 255, 255, 0) 60%);
            color: #fff;
            box-shadow: 0 6px 14px -6px rgba(var(--acento-rgb), .6);
        }

        html .fi-main select:not([multiple], [size]) option::checkmark {
            display: none;
        }
    }

    /* Selectores de Filament con búsqueda (menú propio): opciones redondeadas. */
    html body.fi-body .fi-select-input-option {
        border-radius: 10px;
        transition: background-color var(--mov-rapido) var(--mov-salida);
    }

    html body.fi-body .fi-select-input-options-ctn {
        padding: 4px;
    }

    /* =====================================================================
       Progreso
       ===================================================================== */

    html .fi-main :is(.progress-track, .dd-barra, .dd-barra-gruesa) {
        border-radius: 999px !important;
        overflow: hidden;
    }

    html .fi-main :is(.progress-track, .dd-barra, .dd-barra-gruesa) > * {
        border-radius: 999px !important;
        transform-origin: left center;
        animation: vidrio-llenar .9s var(--mov-salida) .25s backwards;
    }

    html .fi-main .step.active .step-number {
        animation: vidrio-halo 2.4s ease-in-out infinite;
    }

    /* =====================================================================
       Modales y notificaciones
       ===================================================================== */

    html .fi-main .modal-backdrop {
        -webkit-backdrop-filter: blur(6px);
        backdrop-filter: blur(6px);
        animation: vidrio-aparecer .2s var(--mov-salida) backwards;
    }

    html .fi-main :is(.modal-card, .event-modal) {
        border-radius: var(--radio-panel) !important;
        box-shadow: var(--vidrio-brillo), var(--vidrio-contorno), var(--vidrio-sombra-flotante) !important;
        animation: vidrio-emerger .32s var(--mov-resorte) backwards;
    }

    /* Modales de Filament: ya animan su entrada; aquí solo radio y cristal. */
    html body.fi-body .fi-modal-window {
        border-radius: var(--radio-panel);
        background-color: var(--vidrio-flotante);
        background-image: var(--vidrio-reflejo), var(--vidrio-luz-panel);
        -webkit-backdrop-filter: var(--vidrio-blur);
        backdrop-filter: var(--vidrio-blur);
        box-shadow: var(--vidrio-brillo), var(--vidrio-contorno), var(--vidrio-sombra-flotante);
    }

    /* Notificaciones emergentes de Filament. */
    html body.fi-body .fi-no-notification {
        border-radius: var(--radio-tarjeta);
        background-color: var(--vidrio-flotante);
        background-image: var(--vidrio-reflejo);
        -webkit-backdrop-filter: var(--vidrio-blur);
        backdrop-filter: var(--vidrio-blur);
        box-shadow: var(--vidrio-brillo), var(--vidrio-contorno), var(--vidrio-sombra-flotante);
    }

    /* Interruptor del motor y paginación propia. */
    html .fi-main .itsva-interruptor {
        border-radius: var(--radio-tarjeta);
        background-image: var(--vidrio-reflejo);
        -webkit-backdrop-filter: var(--vidrio-blur);
        backdrop-filter: var(--vidrio-blur);
        box-shadow: var(--vidrio-brillo), var(--vidrio-contorno), var(--vidrio-sombra-tarjeta);
    }

    /* =====================================================================
       Tipografía y armonía de color
       Fuentes de la plataforma: DM Sans (títulos, botones, etiquetas) e Inter
       (texto). Se equilibran pesos (la fuente está cargada hasta 700: los
       800/850/900 se veían engrosados artificialmente), se ajusta la escala
       por jerarquía y se refina el interlineado y el espaciado entre letras.
       No cambia ningún color de texto asignado.
       ===================================================================== */

    /* Base: Inter con sus variantes más legibles y suavizado. */
    html body.fi-body {
        font-family: 'Inter', sans-serif;
        font-feature-settings: "cv11", "ss01", "ss03";
        font-optical-sizing: auto;
        -webkit-font-smoothing: antialiased;
        -moz-osx-font-smoothing: grayscale;
        text-rendering: optimizeLegibility;
        /* Controles nativos (casillas, radios, rangos) y cursor con el color del panel. */
        accent-color: rgb(var(--acento-rgb));
        caret-color: rgb(var(--acento-rgb));
    }

    html body.fi-body ::selection {
        background: rgba(var(--acento-rgb), .18);
        color: inherit;
    }

    /* ---------- Títulos ---------- */

    html body.fi-body :is(h1, h2, h3, h4) {
        text-wrap: balance;
    }

    /* Título de página (encabezados de cada módulo y de Filament). */
    html body.fi-body .fi-main :is(
        .page-title, .fi-header-heading, .page-header h1, .page-top h1, .search-intro h1,
        .mis-intro h1, .gp-intro h1, .notifications-top h1, .profile-heading h1, .prop-head h1,
        .editor-top h1, .preview-top h1, .inf-top h1, .detalle-top h1, .desc-cab h1,
        .bit-cab h1, .gp-cab h1, .hac-cab h1, .ppr-cabecera h1, .hist-hero h1, .dd-hero h1, .hero h1
    ) {
        font-family: 'DM Sans', sans-serif;
        font-weight: 700;
        letter-spacing: -.022em;
        line-height: 1.18;
    }

    html body.fi-body .itsva-header-titulo {
        font-weight: 700;
        letter-spacing: -.015em;
    }

    /* Títulos de sección y de tarjeta. */
    html body.fi-body .fi-main :is(
        h2, h3, .card-title, .section-title, .summary-title, .fi-section-header-heading,
        .dd-seccion h2, .dd-tabla-titulo, .table-title, .table-heading, .gp-tabla-titulo
    ) {
        font-family: 'DM Sans', sans-serif;
        font-weight: 700;
        letter-spacing: -.012em;
        line-height: 1.3;
    }

    /* Subtítulos y descripciones: más aire y lectura cómoda. */
    html body.fi-body .fi-main :is(
        .page-subtitle, .card-description, .fi-header-subheading, .fi-section-header-description,
        .dd-hero-sub, .dd-seccion p, .table-description, .gp-tabla-ayuda, .dd-tabla-sub
    ) {
        font-size: 13px;
        font-weight: 400;
        line-height: 1.55;
        letter-spacing: 0;
        text-wrap: pretty;
    }

    html body.fi-body .fi-main .dd-hero-sub {
        font-size: 14px;
    }

    html body.fi-body .fi-main p {
        text-wrap: pretty;
    }

    /* ---------- Etiquetas ---------- */

    /* Etiquetas de campos de formulario y filtros. */
    html body.fi-body .fi-main :is(
        .field, .filter-group, .inf-campo, .rv-campo, .modal-field, .form-group, .imp-fila, .cog-campo
    ) > label,
    html body.fi-body .fi-main .fi-fo-field-label-content {
        font-family: 'DM Sans', sans-serif;
        font-size: 12px;
        font-weight: 600;
        letter-spacing: .035em;
        line-height: 1.4;
    }

    /* Etiquetas de indicadores (KPI). */
    html body.fi-body .fi-main :is(
        .stat-label, .dd-stat-etiqueta, .mis-stat-label, .prop-stat-label, .summary-label,
        .fi-wi-stats-overview-stat-label
    ) {
        font-family: 'DM Sans', sans-serif;
        font-weight: 500;
        letter-spacing: .01em;
    }

    /* Cifras: peso firme y números alineados. */
    html body.fi-body .fi-main :is(
        .stat-value, .dd-stat-valor, .mis-stat-value, .prop-stat-number, .summary-value,
        .fi-wi-stats-overview-stat-value, .table-number, .total-row, .progress-value
    ) {
        font-family: 'DM Sans', sans-serif;
        font-weight: 700;
        font-variant-numeric: tabular-nums;
    }

    /* ---------- Tablas ---------- */

    html body.fi-body .fi-main :is(
        .budget-table, .preview-table, .inf-tabla, .dd-tabla, .api-table, .fuentes-table,
        .organism-table, .ppr-tabla, .source-table
    ) th {
        font-family: 'DM Sans', sans-serif;
        font-size: 11.5px;
        font-weight: 600;
        letter-spacing: .06em;
    }

    html body.fi-body .fi-main .fi-ta-header-cell {
        font-family: 'DM Sans', sans-serif;
        font-weight: 600;
    }

    html body.fi-body .fi-main :is(
        .budget-table, .preview-table, .inf-tabla, .dd-tabla, .api-table, .fuentes-table,
        .organism-table, .ppr-tabla, .source-table
    ) td {
        font-size: 13px;
        line-height: 1.5;
        font-variant-numeric: tabular-nums;
    }

    html body.fi-body .fi-main .fi-ta-text-item {
        font-variant-numeric: tabular-nums;
    }

    /* ---------- Botones ---------- */

    html body.fi-body .fi-main :is(
        .btn, .btn-primary, .btn-secondary, .btn-clear, .btn-detail, .btn-official,
        .btn-save, .btn-itsva, .save-btn, .secondary-btn, .cancel-btn, .action-button,
        .action-btn, .primary-button, .primary-btn, .secondary-button, .clear-button,
        .remove-button, .order-btn, .filter-btn, .notification-btn, .item-btn,
        .gp-button, .inf-btn, .cal-btn, .prop-btn, .detalle-btn, .dd-btn, .dd-hero-btn,
        .edit-link, .file-btn, .back-link, .button, .edit-btn, .edit-button, .fp-btn,
        .generate-btn, .imp-btn, .ppr-btn, .reciente-btn, .rv-boton, .security-btn,
        .itsva-interruptor-btn
    ) {
        font-family: 'DM Sans', sans-serif;
        font-size: 13px;
        font-weight: 600;
        letter-spacing: .01em;
    }

    /* Botones de Filament: conservan su tamaño; misma fuente y peso. */
    html body.fi-body .fi-main .fi-btn {
        font-family: 'DM Sans', sans-serif;
        font-weight: 600;
        letter-spacing: .01em;
    }

    /* Botones pequeños por diseño: conservan un tamaño menor, legible. */
    html body.fi-body .fi-main :is(.mini-btn, .tiny-btn, .dd-btn-chico, .inf-btn-chico, .remove-btn, .itsva-pag-btn) {
        font-family: 'DM Sans', sans-serif;
        font-size: 12px;
        font-weight: 600;
        letter-spacing: .01em;
    }

    /* ---------- Badges y estados ---------- */

    html body.fi-body :is(
        .dd-badge, .dd-categoria, .status-badge, .section-badge, .status, .estado-envio,
        .badge, .bit-chip, .chip, .count-badge, .dd-actividad-etiqueta, .dd-pastilla,
        .det-chip, .hac-chip, .ppr-chip, .result-badge, .rv-chip, .fi-badge
    ) {
        font-family: 'DM Sans', sans-serif;
        font-size: 11.5px;
        font-weight: 600;
        letter-spacing: .03em;
    }

    /* ---------- Menú lateral ---------- */

    html body.fi-body .fi-sidebar .fi-sidebar-group-label {
        font-size: 11px;
        font-weight: 600;
        letter-spacing: .09em;
        text-transform: uppercase;
    }

    html body.fi-body .fi-sidebar .fi-sidebar-item.fi-active .fi-sidebar-item-label {
        font-weight: 600;
    }

    html body.fi-body .itsva-logo-nombre {
        letter-spacing: -.01em;
    }

    html body.fi-body .itsva-logo-sub {
        letter-spacing: .04em;
    }

    /* ---------- Enlaces ---------- */

    html body.fi-body .fi-main :is(.dd-enlace, .fi-link) {
        text-underline-offset: 3px;
        text-decoration-thickness: 1px;
        transition: color var(--mov-rapido) var(--mov-salida), opacity var(--mov-rapido) var(--mov-salida);
    }

    /* ---------- Barras de desplazamiento a juego ---------- */

    html body.fi-body {
        scrollbar-color: rgba(26, 75, 140, .35) transparent;
        scrollbar-width: thin;
    }

    html body.fi-body .fi-sidebar {
        scrollbar-color: rgba(147, 180, 216, .35) transparent;
    }

    html body.fi-body ::-webkit-scrollbar { width: 10px; height: 10px; }
    html body.fi-body ::-webkit-scrollbar-track { background: transparent; }
    html body.fi-body ::-webkit-scrollbar-thumb {
        border: 3px solid transparent;
        border-radius: 999px;
        background: rgba(26, 75, 140, .35) padding-box;
    }
    html body.fi-body ::-webkit-scrollbar-thumb:hover { background: rgba(26, 75, 140, .55) padding-box; }

    /* =====================================================================
       Animaciones
       ===================================================================== */

    @keyframes vidrio-subir { from { opacity: 0; transform: translateY(12px); } to { opacity: 1; transform: none; } }
    @keyframes vidrio-bajar { from { opacity: 0; transform: translateY(-10px); } to { opacity: 1; transform: none; } }
    @keyframes vidrio-lateral { from { opacity: 0; transform: translateX(-14px); } to { opacity: 1; transform: none; } }
    @keyframes vidrio-aparecer { from { opacity: 0; } to { opacity: 1; } }
    @keyframes vidrio-emerger { from { opacity: 0; transform: translateY(8px) scale(.97); } to { opacity: 1; transform: none; } }
    @keyframes vidrio-llenar { from { transform: scaleX(0); } to { transform: scaleX(1); } }
    @keyframes vidrio-latido { 0% { transform: scale(1); } 40% { transform: scale(1.28); } 100% { transform: scale(1); } }

    @keyframes vidrio-respirar {
        0%, 100% { opacity: .08; transform: translateY(-50%) scale(1); }
        50% { opacity: .12; transform: translateY(-50%) scale(1.04); }
    }

    @keyframes vidrio-halo {
        0%, 100% { box-shadow: 0 0 0 0 rgba(var(--acento-rgb), .28); }
        50% { box-shadow: 0 0 0 6px rgba(var(--acento-rgb), 0); }
    }

    @keyframes vidrio-luces {
        0% { transform: translate3d(0, 0, 0) scale(1); }
        50% { transform: translate3d(-3%, 2%, 0) scale(1.04); }
        100% { transform: translate3d(2%, -2%, 0) scale(1.02); }
    }

    /* Accesibilidad: sin animaciones para quien las tiene desactivadas. */
    @media (prefers-reduced-motion: reduce) {
        html body.fi-body *,
        html body.fi-body *::before,
        html body.fi-body *::after {
            animation-duration: 1ms !important;
            animation-delay: 0ms !important;
            animation-iteration-count: 1 !important;
            transition-duration: 1ms !important;
        }

        html body.fi-body::before {
            animation: none !important;
        }

        html body.fi-body .fi-main :hover {
            transform: none !important;
        }
    }
}
</style>
