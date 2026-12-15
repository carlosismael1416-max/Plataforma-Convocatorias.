{{-- Carga inicial 2025-2026 (opcional). Solo aparece mientras no se haya
     hecho ni omitido; App\Filament\Concerns\GestionaCargaInicial. --}}
@if ($cargaInicial['mostrar'])
    <section class="dd-card ci" wire:key="carga-inicial" @if ($cargaInicial['en_curso']) wire:poll.60s @endif>
        <div class="ci-cab">
            <div class="ci-icono">{!! \App\Filament\Apariencia\Iconos::svg('subir', 22) !!}</div>
            <div>
                <h2 class="ci-titulo">Descarga inicial de convocatorias 2025 – 2026</h2>
                <p class="ci-texto">
                    Opcional. Llena el historial con las convocatorias (vigentes y cerradas) de los años
                    y las fuentes que elijas. Corre en segundo plano, una fuente a la vez, y al terminar
                    recibirás una notificación. Si la omites, el ciclo automático de cada 6 horas
                    seguirá trayendo solo lo nuevo.
                </p>
            </div>
        </div>

        @if ($cargaInicial['en_curso'])
            <p class="ci-curso" role="status">
                <span class="ci-punto" aria-hidden="true"></span>
                En curso desde {{ $cargaInicial['desde']?->setTimezone('America/Merida')->locale('es')->isoFormat('D MMM, HH:mm') }}.
                Esta tarjeta desaparece sola cuando termine.
            </p>
        @else
            <fieldset class="ci-fuentes">
                <legend>Años a descargar</legend>

                @foreach (\App\Services\CargaInicial::ANIOS as $anio)
                    <label class="ci-opcion">
                        <input type="checkbox" wire:model="cargaAnios" value="{{ $anio }}">
                        <span>
                            <strong>Convocatorias {{ $anio }}</strong>
                            <small>{{ $anio === max(\App\Services\CargaInicial::ANIOS) ? 'Año en curso' : 'Año anterior' }}</small>
                        </span>
                    </label>
                @endforeach
            </fieldset>

            <fieldset class="ci-fuentes">
                <legend>Fuentes a descargar</legend>

                @forelse ($cargaInicial['fuentes'] as $fuente)
                    <label class="ci-opcion">
                        <input type="checkbox" wire:model="cargaFuentes" value="{{ $fuente->id }}">
                        <span>
                            <strong>{{ $fuente->nombre }}</strong>
                            <small>{{ parse_url((string) $fuente->url_base, PHP_URL_HOST) }}</small>
                        </span>
                    </label>
                @empty
                    <p class="ci-texto">No hay fuentes oficiales activas que se puedan leer.</p>
                @endforelse

                <label class="ci-opcion">
                    <input type="checkbox" wire:model="cargaNoticias">
                    <span>
                        <strong>Noticias de Google</strong>
                        <small>Busca convocatorias en portales que aún no son fuentes</small>
                    </span>
                </label>
            </fieldset>

            <p class="ci-estimado">
                Referencia (prueba del 8-dic-2026 con las 4 fuentes oficiales): unos 40 min en total,
                ~6 min leyendo las fuentes y el resto validando 46 convocatorias (~45 s cada una).
                Las noticias de Google agregan tiempo según lo que encuentren. Memoria: hasta ~450 MB.
            </p>

            <div class="dd-botones ci-botones">
                <button type="button" class="dd-btn dd-btn-primario" wire:click="iniciarCargaSeleccionada" wire:loading.attr="disabled" wire:target="iniciarCargaSeleccionada,omitirCargaInicial">
                    {!! \App\Filament\Apariencia\Iconos::svg('play', 15) !!} Iniciar descarga
                </button>
                <button type="button" class="dd-btn dd-btn-secundario" wire:click="omitirCargaInicial"
                    wire:confirm="¿Omitir la descarga inicial? La tarjeta ya no volverá a mostrarse (se puede lanzar después desde Motor de extracción)."
                    wire:loading.attr="disabled" wire:target="iniciarCargaSeleccionada,omitirCargaInicial">
                    Omitir
                </button>
            </div>
        @endif
    </section>

    <style>
        .ci { margin-bottom: 16px; padding: 20px 22px; }
        .ci-cab { display: flex; gap: 14px; align-items: flex-start; }
        .ci-icono { display: grid; flex: none; place-items: center; width: 44px; height: 44px; border-radius: 12px; background: #E8EEF8; color: #1A4B8C; }
        .ci-titulo { margin: 0 0 4px; font-size: 16px; font-weight: 700; color: #1A2C4E; }
        .ci-texto { margin: 0; color: #64748B; font-size: 13px; line-height: 1.5; }
        .ci-fuentes { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 8px; margin: 16px 0 0; padding: 0; border: 0; }
        .ci-fuentes legend { margin-bottom: 8px; padding: 0; color: #1A2C4E; font-size: 13px; font-weight: 600; }
        .ci-opcion { display: flex; gap: 10px; align-items: flex-start; padding: 10px 12px; border: 1px solid #DDE3EE; border-radius: 10px; background: rgba(255, 255, 255, .6); cursor: pointer; }
        .ci-opcion:has(input:checked) { border-color: #2563EB; background: #EFF6FF; }
        .ci-opcion input { margin-top: 3px; accent-color: #2563EB; }
        .ci-opcion strong { display: block; color: #1A2C4E; font-size: 13px; }
        .ci-opcion small { display: block; color: #64748B; font-size: 11.5px; overflow-wrap: anywhere; }
        .ci-estimado { margin: 12px 0 0; color: #64748B; font-size: 12px; }
        .ci-botones { flex-wrap: wrap; margin-top: 14px; }
        .ci-curso { display: flex; gap: 8px; align-items: center; margin: 14px 0 0; color: #1A4B8C; font-size: 13px; font-weight: 500; }
        .ci-punto { width: 8px; height: 8px; border-radius: 50%; background: #2563EB; animation: ci-latido 1.4s ease-in-out infinite; }
        @keyframes ci-latido { 50% { opacity: .3; } }
        @media (prefers-reduced-motion: reduce) { .ci-punto { animation: none; } }
    </style>
@endif
