<x-filament-panels::page>
@php
    $panel = filament()->getId();
    $ruta = fn (string $pagina) => route('filament.' . $panel . '.pages.' . $pagina, ['propuesta' => $propuesta->id]);
    $pesos = fn ($monto) => $monto === null ? '—' : '$' . number_format((int) $monto);
    $esEquipo = ($proyecto['rubro'] ?? 'OBRA') === 'EQUIPO';
@endphp

<style>
    .inf { color: #1A2C4E; font-family: 'DM Sans', sans-serif; }
    .inf-top { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap; margin-bottom: 18px; }
    .inf-top h1 { margin: 0; font-size: 22px; font-weight: 700; }
    .inf-top p { margin: 6px 0 0; color: #64748B; font-size: 12px; }
    .inf-acciones { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
    .inf-btn { display: inline-flex; align-items: center; justify-content: center; gap: 6px; min-height: 38px; padding: 0 14px; border-radius: 8px; border: 1px solid #DDE3EE; background: #fff; color: #1A4B8C; font-size: 12px; font-weight: 700; cursor: pointer; text-decoration: none; }
    .inf-btn-azul { background: #1A4B8C; border-color: #1A4B8C; color: #fff; }
    .inf-btn-rojo { color: #B91C1C; border-color: #FECACA; }
    .inf-btn-chico { min-height: 30px; padding: 0 10px; font-size: 11px; }
    .inf-btn:disabled { opacity: .5; cursor: not-allowed; }
    .inf-card { background: #fff; border: 1px solid #E2E8F0; border-radius: 14px; padding: 20px; margin-bottom: 16px; }
    .inf-card h2 { margin: 0 0 4px; font-size: 16px; font-weight: 700; }
    .inf-card h3 { margin: 16px 0 8px; font-size: 13px; font-weight: 700; color: #1A4B8C; text-transform: uppercase; letter-spacing: .03em; }
    .inf-sub { margin: 0 0 14px; color: #64748B; font-size: 12px; }
    .inf-guia { margin: 0 0 14px; padding: 12px 14px; background: #F1F5FB; border-radius: 10px; font-size: 12px; color: #334155; }
    .inf-guia ul { margin: 6px 0 0; padding-left: 18px; list-style: disc; }
    .inf-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 12px; }
    .inf-campo label { display: flex; justify-content: space-between; gap: 8px; font-size: 11px; font-weight: 700; color: #475569; margin-bottom: 4px; }
    .inf-campo input, .inf-campo select, .inf-campo textarea { width: 100%; border: 1px solid #DDE3EE; border-radius: 8px; padding: 8px 10px; font-size: 13px; color: #1E293B; background: #fff; }
    .inf-campo.ancho { grid-column: 1 / -1; }
    .inf-cuenta { font-weight: 500; color: #94A3B8; white-space: nowrap; }
    .inf-cuenta-limite { color: #B45309; }
    .inf-ayuda { font-size: 11px; color: #64748B; margin-top: 3px; }
    .inf-error { color: #B91C1C; font-size: 11px; margin-top: 3px; }
    .inf-form { border: 1px dashed #93A8C9; border-radius: 12px; padding: 16px; margin-bottom: 14px; background: #FBFCFE; }
    .inf-checks { display: grid; gap: 6px; }
    .inf-checks label { display: flex; gap: 8px; align-items: flex-start; font-size: 12px; font-weight: 500; color: #1E293B; }
    .inf-checks input { width: auto; margin-top: 2px; }
    .inf-proyecto { border: 1px solid #E2E8F0; border-radius: 12px; padding: 16px; margin-bottom: 12px; }
    .inf-proyecto-top { display: flex; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
    .inf-prioridad { display: inline-flex; align-items: center; justify-content: center; width: 30px; height: 30px; border-radius: 50%; background: #1A4B8C; color: #fff; font-weight: 700; font-size: 13px; margin-right: 10px; flex: none; }
    .inf-titulo { display: flex; align-items: center; font-size: 15px; font-weight: 700; }
    .inf-chip { display: inline-block; padding: 3px 9px; border-radius: 999px; font-size: 11px; font-weight: 700; background: #EEF2FF; color: #3730A3; margin: 6px 4px 0 0; }
    .inf-chip-obra { background: #FEF3C7; color: #92400E; }
    .inf-chip-equipo { background: #CFFAFE; color: #0E7490; }
    .inf-chip-ok { background: #DCFCE7; color: #166534; }
    .inf-chip-falta { background: #FEE2E2; color: #991B1B; }
    .inf-cifras { display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: 8px; margin: 12px 0; }
    .inf-cifra { background: #F8FAFC; border-radius: 8px; padding: 8px 10px; }
    .inf-cifra span { display: block; font-size: 10px; color: #64748B; text-transform: uppercase; letter-spacing: .03em; }
    .inf-cifra strong { font-size: 14px; }
    .inf-laminas { display: grid; gap: 6px; margin-top: 8px; }
    .inf-lamina { display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap; padding: 7px 10px; border-radius: 8px; background: #F8FAFC; font-size: 12px; }
    .inf-lamina.falta { background: #FFFBEB; }
    .inf-tabla-envoltura { overflow-x: auto; }
    .inf-tabla { width: 100%; border-collapse: collapse; font-size: 12px; min-width: 520px; }
    .inf-tabla th { text-align: left; background: #1A4B8C; color: #fff; padding: 8px; font-weight: 700; }
    .inf-tabla td { border-bottom: 1px solid #E2E8F0; padding: 8px; }
    .inf-tabla .num { text-align: right; white-space: nowrap; }
    .inf-tabla tfoot td { font-weight: 700; background: #F1F5FB; }
    .inf-aviso { padding: 10px 12px; border-radius: 10px; background: #FFFBEB; color: #92400E; font-size: 12px; margin-top: 10px; }
    .inf-ok { padding: 10px 12px; border-radius: 10px; background: #F0FDF4; color: #166534; font-size: 12px; margin-top: 10px; }
    .inf-faltan { margin: 4px 0 0; padding-left: 18px; list-style: disc; font-size: 11px; color: #991B1B; }
    .inf-medidor { height: 6px; border-radius: 999px; background: #E2E8F0; overflow: hidden; margin-top: 4px; }
    .inf-medidor span { display: block; height: 100%; background: #1A4B8C; }
    .inf-medidor span.lleno { background: #B91C1C; }
    @media (max-width: 640px) {
        .inf-card { padding: 14px; }
        .inf-top h1 { font-size: 18px; }
    }
</style>

<div class="inf">
    <div class="inf-top">
        <div>
            <h1>🏗️ Fondo de Aportaciones Múltiples (SISAD)</h1>
            <p>{{ $propuesta->titulo }} · {{ $propuesta->convocatoria?->titulo }}</p>
        </div>
        <div class="inf-acciones">
            <a class="inf-btn" href="{{ $ruta('editor-propuesta') }}">← Datos de la propuesta</a>
            <a class="inf-btn" href="{{ $ruta('presupuesto-propuesta') }}">Presupuesto</a>
            <a class="inf-btn" href="{{ $ruta('vista-previa-propuesta') }}">Vista previa</a>
        </div>
    </div>

    @if (! $propuesta->esInfraestructura())
        <section class="inf-card">
            <h2>Propuesta de infraestructura (FAM)</h2>
            <p class="inf-sub">Esta propuesta usa el formato de proyecto de investigación.</p>
            <div class="inf-guia">
                Usa este formato para el Fondo de Aportaciones Múltiples (equipo y obra). Se arma como el módulo FAM del SISAD del TecNM:
                <ul>
                    <li><strong>Etapa 1, registro de metas:</strong> hasta 5 proyectos de obra o equipo con su responsable, costo con IVA, criterios y matrícula, y el oficio de solicitud firmado.</li>
                    <li><strong>Etapa 2, integración del proyecto:</strong> introducción, diagnóstico, justificación, objetivos, especificaciones (Excel y PDF firmado), conclusión y documentación soporte.</li>
                    <li>Exporta el oficio y el proyecto en PDF y un Excel con todo para capturarlo en el SISAD.</li>
                </ul>
            </div>
            @if ($editable)
                <button type="button" class="inf-btn inf-btn-azul" wire:click="usarFormatoInfraestructura">Usar formato FAM</button>
            @endif
        </section>
    @else
        {{-- Estado y exportaciones --}}
        <section class="inf-card">
            <div class="inf-proyecto-top">
                <div>
                    <h2>Avance</h2>
                    <p class="inf-sub" style="margin: 0">
                        {{ $proyectos->count() }} de {{ $maximo }} proyectos ·
                        {{ $proyectos->filter(fn ($p) => $p->faltantesEtapa1() === [])->count() }} con la Etapa 1 completa ·
                        {{ $proyectos->filter(fn ($p) => $p->completo())->count() }} con ambas etapas ·
                        Total solicitado {{ $pesos($total) }}
                    </p>
                </div>
                <div class="inf-acciones">
                    <button type="button" class="inf-btn" wire:click="descargarOficioGenerado" wire:loading.attr="disabled" wire:target="descargarOficioGenerado">📄 Borrador del oficio (PDF)</button>
                    <button type="button" class="inf-btn" wire:click="descargarProyectoPdf" wire:loading.attr="disabled" wire:target="descargarProyectoPdf">📘 Proyecto (PDF)</button>
                    <button type="button" class="inf-btn" wire:click="descargarExcel" wire:loading.attr="disabled" wire:target="descargarExcel">📊 Excel para el SISAD</button>
                </div>
            </div>
            @if ($faltantesGenerales !== [] || $excesos !== [])
                <div class="inf-aviso">
                    Falta en los datos generales:
                    <ul class="inf-faltan">
                        @foreach ($faltantesGenerales as $falta)<li>{{ $falta }}</li>@endforeach
                        @foreach ($excesos as $exceso)<li>{{ $exceso }}</li>@endforeach
                    </ul>
                </div>
            @else
                <div class="inf-ok">✓ Los datos generales y el oficio están completos.</div>
            @endif
        </section>

        {{-- Datos del plantel y oficio --}}
        <section class="inf-card">
            <h2>Plantel y oficio de solicitud</h2>
            <p class="inf-sub">El oficio, firmado por la dirección, lista los proyectos con sus montos. Los nombres deben coincidir con los del SISAD.</p>
            <div class="inf-grid">
                <div class="inf-campo">
                    <label>Nombre del plantel</label>
                    <input type="text" wire:model="plantel" maxlength="200" placeholder="Ej. Instituto Tecnológico Superior de Valladolid" @disabled(! $editable)>
                    <div class="inf-ayuda">Nombre completo, como va en el oficio.</div>
                    @error('plantel')<div class="inf-error">{{ $message }}</div>@enderror
                </div>
                <div class="inf-campo">
                    <label>Titular de la dirección</label>
                    <input type="text" wire:model="director" maxlength="200" @disabled(! $editable)>
                    @error('director')<div class="inf-error">{{ $message }}</div>@enderror
                </div>
                <div class="inf-campo">
                    <label>Número de oficio <span class="inf-cuenta">máx. 50</span></label>
                    <input type="text" wire:model="numeroOficio" maxlength="50" @disabled(! $editable)>
                    @error('numeroOficio')<div class="inf-error">{{ $message }}</div>@enderror
                </div>
            </div>
            @if ($editable)
                <div class="inf-acciones" style="margin-top: 12px">
                    <button type="button" class="inf-btn inf-btn-azul" wire:click="guardarDatosFam" wire:loading.attr="disabled" wire:target="guardarDatosFam">Guardar datos</button>
                </div>
            @endif

            <h3>Oficio firmado (PDF, menos de 8 MB)</h3>
            <div class="inf-laminas">
                @if ($propuesta->oficioSolicitud)
                    <div class="inf-lamina">
                        <span>✓ {{ $propuesta->oficioSolicitud->nombre }} <span style="color: #64748B">· {{ $propuesta->oficioSolicitud->created_at?->format('d/m/Y H:i') }}</span></span>
                        <span class="inf-acciones">
                            <button type="button" class="inf-btn inf-btn-chico" wire:click="descargarLamina({{ $propuesta->oficioSolicitud->id }})">Descargar</button>
                            @if ($editable)<button type="button" class="inf-btn inf-btn-chico inf-btn-rojo" wire:click="eliminarLamina({{ $propuesta->oficioSolicitud->id }})" wire:confirm="¿Eliminar el oficio cargado?">Eliminar</button>@endif
                        </span>
                    </div>
                @else
                    <div class="inf-lamina falta"><span>✗ Aún no se carga el oficio firmado. Descarga el borrador, imprímelo en hoja membretada y súbelo firmado.</span></div>
                @endif
            </div>
            @if ($editable)
                <div class="inf-acciones" style="margin-top: 10px">
                    <input type="file" wire:model="oficioArchivo" accept="application/pdf" style="font-size: 12px">
                    <button type="button" class="inf-btn inf-btn-chico inf-btn-azul" wire:click="guardarOficio" wire:loading.attr="disabled" wire:target="guardarOficio,oficioArchivo">{{ $propuesta->oficioSolicitud ? 'Reemplazar oficio' : 'Subir oficio' }}</button>
                    <span wire:loading wire:target="oficioArchivo" style="font-size: 11px; color: #64748B">Subiendo…</span>
                </div>
                @error('oficioArchivo')<div class="inf-error">{{ $message }}</div>@enderror
            @endif
        </section>

        {{-- Etapa 1 y documentos por proyecto --}}
        <section class="inf-card">
            <div class="inf-proyecto-top">
                <div>
                    <h2>Proyectos de obra y equipo ({{ $proyectos->count() }} de {{ $maximo }})</h2>
                    <p class="inf-sub" style="margin: 0 0 14px">El orden es la prioridad. Montos con IVA, en pesos y sin decimales. Equipamiento: mínimo $1,000,000 antes de IVA.</p>
                </div>
                @if ($editable && $proyectoEditando === null && $proyectos->count() < $maximo)
                    <div><button type="button" class="inf-btn inf-btn-azul" wire:click="nuevoProyecto">＋ Agregar proyecto</button></div>
                @endif
            </div>

            @if ($proyectoEditando !== null)
                <div class="inf-form" wire:key="form-proyecto-{{ $proyectoEditando }}">
                    <h2 style="font-size: 14px">{{ $proyectoEditando === 0 ? 'Nuevo proyecto' : 'Editar proyecto' }}</h2>

                    <h3>Etapa 1 · Datos del responsable</h3>
                    <div class="inf-grid">
                        <div class="inf-campo">
                            <label>Rubro *</label>
                            <select wire:model.live="proyecto.rubro">
                                @foreach ($rubros as $clave => $texto)<option value="{{ $clave }}">{{ $texto }}</option>@endforeach
                            </select>
                            @error('proyecto.rubro')<div class="inf-error">{{ $message }}</div>@enderror
                        </div>
                        <div class="inf-campo">
                            <label>Tipo de proyecto *</label>
                            <select wire:model="proyecto.tipo_proyecto">
                                @foreach ($tipos as $clave => $texto)<option value="{{ $clave }}">{{ $texto }}</option>@endforeach
                            </select>
                            @error('proyecto.tipo_proyecto')<div class="inf-error">{{ $message }}</div>@enderror
                        </div>
                        <div class="inf-campo"><label>Nombre del responsable</label><input type="text" wire:model="proyecto.responsable_nombre" maxlength="200">@error('proyecto.responsable_nombre')<div class="inf-error">{{ $message }}</div>@enderror</div>
                        <div class="inf-campo"><label>Cargo del responsable</label><input type="text" wire:model="proyecto.responsable_cargo" maxlength="200">@error('proyecto.responsable_cargo')<div class="inf-error">{{ $message }}</div>@enderror</div>
                        <div class="inf-campo"><label>Teléfono celular</label><input type="tel" wire:model="proyecto.responsable_telefono" maxlength="20" placeholder="10 dígitos">@error('proyecto.responsable_telefono')<div class="inf-error">{{ $message }}</div>@enderror</div>
                        <div class="inf-campo"><label>Correo electrónico</label><input type="email" wire:model="proyecto.responsable_correo" maxlength="150">@error('proyecto.responsable_correo')<div class="inf-error">{{ $message }}</div>@enderror</div>
                    </div>

                    <h3>Etapa 1 · Formulario de {{ $esEquipo ? 'equipo' : 'obra' }}</h3>
                    <div class="inf-grid">
                        <x-campo-fam campo="proyecto.nombre" :etiqueta="$esEquipo ? 'Nombre del proyecto de equipamiento *' : 'Nombre del proyecto *'" :limite="$limites['nombre']" :valor="$proyecto['nombre'] ?? ''" linea ayuda="Igual que en el oficio. Si es mantenimiento, rehabilitación o ampliación, dilo en el nombre." />

                        @unless ($esEquipo)
                            <div class="inf-campo">
                                <label>Tipo de obra</label>
                                <select wire:model.live="proyecto.tipo_obra">
                                    <option value="">Elige…</option>
                                    @foreach ($tiposObra as $clave => $texto)<option value="{{ $clave }}">{{ $texto }}</option>@endforeach
                                </select>
                                @error('proyecto.tipo_obra')<div class="inf-error">{{ $message }}</div>@enderror
                            </div>
                            <div class="inf-campo">
                                <label>Etapa del proyecto (obra)</label>
                                <select wire:model="proyecto.etapa_obra">
                                    <option value="">Elige…</option>
                                    @foreach ($etapasObra as $clave => $texto)<option value="{{ $clave }}">{{ $texto }}</option>@endforeach
                                </select>
                                @error('proyecto.etapa_obra')<div class="inf-error">{{ $message }}</div>@enderror
                            </div>
                            @if (($proyecto['tipo_obra'] ?? '') === 'OTROS')
                                <x-campo-fam campo="proyecto.tipo_obra_otro" etiqueta="Especifica el tipo de obra" :limite="$limites['tipo_obra_otro']" :valor="$proyecto['tipo_obra_otro'] ?? ''" linea />
                            @endif
                        @endunless

                        <x-campo-fam campo="proyecto.descripcion" etiqueta="Descripción" :limite="$limites['descripcion']" :valor="$proyecto['descripcion'] ?? ''" :ayuda="$esEquipo ? 'Características y especificaciones del equipo.' : 'Objetivos, alcance y lo más relevante de la obra.'" />

                        <div class="inf-campo">
                            <label>Costo total con IVA (pesos, sin decimales)</label>
                            <input type="text" inputmode="numeric" wire:model.live.debounce.600ms="proyecto.costo_total" placeholder="Ej. 10000000">
                            <div class="inf-ayuda">
                                @if (is_numeric($proyecto['costo_total'] ?? null))
                                    {{ $pesos($proyecto['costo_total']) }} · sin IVA ≈ {{ $pesos(round($proyecto['costo_total'] / 1.16)) }}
                                @elseif ($esEquipo)
                                    Mínimo {{ $pesos($minimoEquipo) }} con IVA.
                                @endif
                            </div>
                            @error('proyecto.costo_total')<div class="inf-error">{{ $message }}</div>@enderror
                        </div>
                        @unless ($esEquipo)
                            <div class="inf-campo">
                                <label>Superficie (m², opcional)</label>
                                <input type="number" step="0.01" min="0" wire:model.live.debounce.600ms="proyecto.superficie_m2">
                                <div class="inf-ayuda">
                                    @if (is_numeric($proyecto['superficie_m2'] ?? null) && $proyecto['superficie_m2'] > 0)
                                        Referencia TecNM 2026: {{ $pesos(round($proyecto['superficie_m2'] * $costoM2)) }} ({{ $pesos($costoM2) }}/m² con IVA).
                                    @else
                                        Para estimar con el costo paramétrico 2026 ({{ $pesos($costoM2) }}/m²).
                                    @endif
                                </div>
                                @error('proyecto.superficie_m2')<div class="inf-error">{{ $message }}</div>@enderror
                            </div>
                        @endunless

                        <div class="inf-campo ancho">
                            <label>Criterios de la SES (uno o varios)</label>
                            <div class="inf-checks">
                                @foreach ($criterios as $clave => $texto)
                                    <label><input type="checkbox" wire:model="proyecto.criterios" value="{{ $clave }}"> {{ $texto }}</label>
                                @endforeach
                            </div>
                            @error('proyecto.criterios')<div class="inf-error">{{ $message }}</div>@enderror
                        </div>

                        @if ($esEquipo)
                            <x-campo-fam campo="proyecto.impacto" etiqueta="Impacto que va a tener" :limite="$limites['impacto']" :valor="$proyecto['impacto'] ?? ''" ayuda="Importancia del equipo y beneficios para el plantel." />
                            <x-campo-fam campo="proyecto.impacto_negativo" etiqueta="Impacto negativo si no se llega a adquirir" :limite="$limites['impacto_negativo']" :valor="$proyecto['impacto_negativo'] ?? ''" />
                        @else
                            <x-campo-fam campo="proyecto.uso" etiqueta="Uso" :limite="$limites['uso']" :valor="$proyecto['uso'] ?? ''" ayuda="Propósito o función que tendrá la obra." />
                            <x-campo-fam campo="proyecto.impacto_negativo" etiqueta="Impacto negativo (al no asignarle recursos)" :limite="$limites['impacto_negativo']" :valor="$proyecto['impacto_negativo'] ?? ''" />
                        @endif

                        <div class="inf-campo"><label>Matrícula 2024-2025 (formato 911)</label><input type="number" min="0" wire:model="proyecto.matricula">@error('proyecto.matricula')<div class="inf-error">{{ $message }}</div>@enderror</div>
                        <div class="inf-campo"><label>Incremento de matrícula con el proyecto</label><input type="number" min="0" wire:model="proyecto.incremento_matricula">@error('proyecto.incremento_matricula')<div class="inf-error">{{ $message }}</div>@enderror</div>
                    </div>

                    <h3>Etapa 2 · Integración del proyecto</h3>
                    <div class="inf-grid">
                        <x-campo-fam campo="proyecto.introduccion" etiqueta="Introducción del proyecto" :limite="$limites['introduccion']" :valor="$proyecto['introduccion'] ?? ''" :filas="5" ayuda="De qué trata, la carencia que atiende y su finalidad (unos 2,000 caracteres)." />
                        <x-campo-fam campo="proyecto.justificacion" etiqueta="Justificación" :limite="\App\Models\ProyectoInfraestructura::LIMITE_JUSTIFICACIONES" :valor="$proyecto['justificacion'] ?? ''" :filas="6" ayuda="Los 10,000 caracteres se reparten entre todos los proyectos." />
                        @foreach ([0, 1, 2] as $i)
                            <div class="inf-campo ancho">
                                <label>Objetivo específico {{ $i + 1 }}{{ $i < 2 ? ' *' : ' (opcional)' }}</label>
                                <textarea wire:model="proyecto.objetivos_especificos.{{ $i }}" rows="2" placeholder="Meta concreta y medible, alineada al objetivo general"></textarea>
                                @error('proyecto.objetivos_especificos.' . $i)<div class="inf-error">{{ $message }}</div>@enderror
                            </div>
                        @endforeach
                        @error('proyecto.objetivos_especificos')<div class="inf-error inf-campo ancho">{{ $message }}</div>@enderror
                    </div>

                    <div class="inf-acciones" style="margin-top: 14px">
                        <button type="button" class="inf-btn inf-btn-azul" wire:click="guardarProyecto" wire:loading.attr="disabled" wire:target="guardarProyecto">Guardar proyecto</button>
                        <button type="button" class="inf-btn" wire:click="cancelarProyecto">Cancelar</button>
                    </div>
                </div>
            @endif

            @forelse ($proyectos as $p)
                @php
                    $falta1 = $p->faltantesEtapa1();
                    $falta2 = $p->faltantesEtapa2();
                    $faltanDocs = $p->laminasFaltantes();
                @endphp
                <article class="inf-proyecto" wire:key="proyecto-{{ $p->id }}">
                    <div class="inf-proyecto-top">
                        <div>
                            <div class="inf-titulo"><span class="inf-prioridad">{{ $p->prioridad }}</span>{{ $p->nombre }}</div>
                            <span class="inf-chip {{ $p->esObra() ? 'inf-chip-obra' : 'inf-chip-equipo' }}">{{ $p->esObra() ? '🧱' : '🔧' }} {{ $p->rubroTexto() }}</span>
                            <span class="inf-chip">{{ $p->tipoTexto() }}</span>
                            <span class="inf-chip {{ $falta1 === [] ? 'inf-chip-ok' : 'inf-chip-falta' }}">Etapa 1 {{ $falta1 === [] ? '✓' : '✗' }}</span>
                            <span class="inf-chip {{ $falta2 === [] ? 'inf-chip-ok' : 'inf-chip-falta' }}">Etapa 2 {{ $falta2 === [] ? '✓' : '✗' }}</span>
                        </div>
                        @if ($editable)
                            <div class="inf-acciones">
                                <button type="button" class="inf-btn inf-btn-chico" wire:click="moverProyecto({{ $p->id }}, 'arriba')" @disabled($loop->first) title="Subir prioridad">↑</button>
                                <button type="button" class="inf-btn inf-btn-chico" wire:click="moverProyecto({{ $p->id }}, 'abajo')" @disabled($loop->last) title="Bajar prioridad">↓</button>
                                <button type="button" class="inf-btn inf-btn-chico" wire:click="editarProyecto({{ $p->id }})">Editar</button>
                                <button type="button" class="inf-btn inf-btn-chico inf-btn-rojo" wire:click="eliminarProyecto({{ $p->id }})" wire:confirm="¿Eliminar este proyecto y sus documentos? Sus conceptos de presupuesto se conservan.">Eliminar</button>
                            </div>
                        @endif
                    </div>

                    <div class="inf-cifras">
                        <div class="inf-cifra"><span>Costo con IVA</span><strong>{{ $pesos($p->costo_total) }}</strong></div>
                        <div class="inf-cifra"><span>Presupuestado</span><strong>{{ $pesos(round($p->montoFam())) }}</strong></div>
                        <div class="inf-cifra"><span>Responsable</span><strong style="font-size: 12px">{{ $p->responsable_nombre ?: '—' }}</strong></div>
                        <div class="inf-cifra"><span>Matrícula / incremento</span><strong>{{ $p->matricula !== null ? number_format($p->matricula) : '—' }} / +{{ $p->incremento_matricula !== null ? number_format($p->incremento_matricula) : '—' }}</strong></div>
                        @if ($p->esObra() && $p->costoReferencia())
                            <div class="inf-cifra"><span>Referencia por m²</span><strong>{{ $pesos($p->costoReferencia()) }}</strong></div>
                        @endif
                    </div>

                    @if ($falta1 !== [] || $falta2 !== [])
                        <div class="inf-aviso">
                            @if ($falta1 !== [])<div><strong>Etapa 1:</strong> falta {{ implode(', ', $falta1) }}.</div>@endif
                            @if ($falta2 !== [])<div><strong>Etapa 2:</strong> falta {{ implode(', ', $falta2) }}.</div>@endif
                        </div>
                    @endif

                    @if ($p->costo_total && $p->itemsPresupuesto->isNotEmpty() && abs($p->montoFam() - $p->costo_total) >= 1)
                        <div class="inf-aviso">El presupuesto de este proyecto suma {{ $pesos(round($p->montoFam())) }} y el costo registrado es {{ $pesos($p->costo_total) }}. Revisa que coincidan.</div>
                    @endif

                    <div style="margin-top: 12px; font-size: 12px; font-weight: 700">Especificaciones y documentación soporte</div>
                    <div class="inf-laminas">
                        @foreach ($faltanDocs as $requerida)
                            <div class="inf-lamina falta">
                                <span>✗ {{ $laminas[$requerida] }}</span>
                                @if ($editable)<button type="button" class="inf-btn inf-btn-chico" wire:click="abrirLamina({{ $p->id }}, '{{ $requerida }}')">Subir</button>@endif
                            </div>
                        @endforeach
                        @foreach ($p->laminas as $lamina)
                            <div class="inf-lamina" wire:key="lamina-{{ $lamina->id }}">
                                <span>✓ {{ $lamina->nombre }} <span style="color: #64748B">· {{ $laminas[$lamina->tipo_lamina] ?? 'Documento' }}</span></span>
                                <span class="inf-acciones">
                                    <button type="button" class="inf-btn inf-btn-chico" wire:click="descargarLamina({{ $lamina->id }})">Descargar</button>
                                    @if ($editable)<button type="button" class="inf-btn inf-btn-chico inf-btn-rojo" wire:click="eliminarLamina({{ $lamina->id }})" wire:confirm="¿Eliminar este documento?">Eliminar</button>@endif
                                </span>
                            </div>
                        @endforeach
                        @if ($editable)
                            <div><button type="button" class="inf-btn inf-btn-chico" wire:click="abrirLamina({{ $p->id }})">＋ Otro documento</button></div>
                        @endif
                    </div>

                    @if ($laminaProyectoId === $p->id)
                        <div class="inf-form" style="margin-top: 12px">
                            <div class="inf-grid">
                                <div class="inf-campo">
                                    <label>Documento *</label>
                                    <select wire:model.live="laminaTipo">
                                        <option value="">Elige…</option>
                                        @foreach ($laminas as $clave => $texto)<option value="{{ $clave }}">{{ $texto }}</option>@endforeach
                                    </select>
                                    @error('laminaTipo')<div class="inf-error">{{ $message }}</div>@enderror
                                </div>
                                <div class="inf-campo">
                                    <label>Nombre *</label>
                                    <input type="text" wire:model="laminaNombre" maxlength="255">
                                    @error('laminaNombre')<div class="inf-error">{{ $message }}</div>@enderror
                                </div>
                                <div class="inf-campo ancho">
                                    <label>Archivo (hasta 15 MB) *</label>
                                    <input type="file" wire:model="laminaArchivo">
                                    <div class="inf-ayuda">
                                        {{ match ($laminaTipo) {
                                            'ESPECIFICACIONES_EXCEL' => 'Excel (.xlsx o .xls). Una hoja por prioridad con plantel, oficio, prioridad y nombre del proyecto.',
                                            'ESPECIFICACIONES_PDF' => 'PDF firmado y rubricado por la dirección, hojas en horizontal.',
                                            'PROPIEDAD_TERRENO', 'OFICIO_ESPACIO' => 'PDF.',
                                            default => 'PDF, imagen, Excel o Word.',
                                        } }}
                                    </div>
                                    <div wire:loading wire:target="laminaArchivo" class="inf-ayuda">Subiendo…</div>
                                    @error('laminaArchivo')<div class="inf-error">{{ $message }}</div>@enderror
                                </div>
                            </div>
                            <div class="inf-acciones" style="margin-top: 12px">
                                <button type="button" class="inf-btn inf-btn-azul" wire:click="guardarLamina" wire:loading.attr="disabled" wire:target="guardarLamina,laminaArchivo">Guardar documento</button>
                                <button type="button" class="inf-btn" wire:click="cerrarLamina">Cancelar</button>
                            </div>
                        </div>
                    @endif
                </article>
            @empty
                @if ($proyectoEditando === null)
                    <p style="font-size: 13px; color: #64748B">Aún no hay proyectos. Agrega hasta 5, en orden de prioridad.</p>
                @endif
            @endforelse

            @php
                $porcentaje = fn ($uso) => min(100, round($uso / 100));
            @endphp
            @if ($proyectos->isNotEmpty())
                <div class="inf-grid" style="margin-top: 6px">
                    <div class="inf-ayuda">Justificaciones: {{ number_format($usoJustificaciones) }} / 10,000 caracteres
                        <div class="inf-medidor"><span class="{{ $usoJustificaciones > 10000 ? 'lleno' : '' }}" style="width: {{ $porcentaje($usoJustificaciones) }}%"></span></div></div>
                    <div class="inf-ayuda">Objetivos específicos: {{ number_format($usoObjetivos) }} / 10,000 caracteres
                        <div class="inf-medidor"><span class="{{ $usoObjetivos > 10000 ? 'lleno' : '' }}" style="width: {{ $porcentaje($usoObjetivos) }}%"></span></div></div>
                </div>
            @endif
        </section>

        {{-- Etapa 2: textos generales --}}
        <section class="inf-card">
            <h2>Etapa 2 · Integración del proyecto</h2>
            <p class="inf-sub">Los textos generales del documento. La justificación y los objetivos específicos van en cada proyecto.</p>

            @foreach ([
                'introduccionGeneral' => ['Introducción', 'fam_introduccion', 'Breve preámbulo de los proyectos (unos 2,000 caracteres). La descripción de cada uno va en su proyecto.'],
                'diagnostico' => ['Diagnóstico institucional', 'diagnostico', 'Principales necesidades que los proyectos buscan resolver y su impacto en el plantel y la comunidad (unos 10,000 caracteres).'],
                'objetivoGeneral' => ['Objetivo general', 'fam_objetivo_general', 'Lo que se pretende lograr con los proyectos (máximo 10,000 caracteres).'],
                'conclusion' => ['Conclusión', 'fam_conclusion', 'Resultados esperados de cada proyecto y su impacto en el plantel y su comunidad (máximo 10,000 caracteres).'],
            ] as $campoFam => [$etiquetaFam, $columnaFam, $guiaFam])
                <h3>{{ $etiquetaFam }}</h3>
                <p class="inf-ayuda" style="margin: 0 0 6px">{{ $guiaFam }}</p>
                <x-editor-enriquecido :campo="$campoFam" :editable="$editable" :limite="$limitesFam[$columnaFam]" />
                @error($campoFam)<div class="inf-error">{{ $message }}</div>@enderror
            @endforeach

            @if ($editable)
                <div class="inf-acciones" style="margin-top: 14px; justify-content: flex-end">
                    <button type="button" class="inf-btn inf-btn-azul" wire:click="guardarIntegracion" wire:loading.attr="disabled" wire:target="guardarIntegracion">Guardar integración</button>
                </div>
            @endif
        </section>

        {{-- Resumen como el oficio --}}
        <section class="inf-card">
            <h2>Resumen de necesidades</h2>
            <p class="inf-sub">Así quedan en el oficio (CONCEPTO / MONTO).</p>
            <div class="inf-tabla-envoltura">
                <table class="inf-tabla">
                    <thead>
                        <tr><th>Prioridad</th><th>Rubro</th><th>Concepto</th><th class="num">Monto con IVA</th></tr>
                    </thead>
                    <tbody>
                        @forelse ($proyectos as $p)
                            <tr><td>{{ $p->prioridad }}</td><td>{{ $p->rubroTexto() }}</td><td>{{ $p->nombre }}</td><td class="num">{{ $pesos($p->montoSolicitado()) }}</td></tr>
                        @empty
                            <tr><td colspan="4" style="color: #64748B">Sin proyectos.</td></tr>
                        @endforelse
                    </tbody>
                    <tfoot>
                        <tr><td colspan="3">Total</td><td class="num">{{ $pesos($total) }}</td></tr>
                    </tfoot>
                </table>
            </div>
            @if ($sinProyecto > 0)
                <div class="inf-aviso">{{ $sinProyecto }} {{ $sinProyecto === 1 ? 'concepto del presupuesto no está asignado' : 'conceptos del presupuesto no están asignados' }} a un proyecto. Asígnalos en <a href="{{ $ruta('presupuesto-propuesta') }}">Presupuesto</a> si quieres usarlos como base de las especificaciones.</div>
            @endif
        </section>

        @if ($editable)
            <div style="text-align: right">
                <button type="button" class="inf-btn inf-btn-chico" wire:click="usarFormatoInvestigacion" wire:confirm="¿Volver al formato de proyecto de investigación? Los proyectos y documentos se conservan.">Volver al formato de investigación</button>
            </div>
        @endif
    @endif
</div>
</x-filament-panels::page>
