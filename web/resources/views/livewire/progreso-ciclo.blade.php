{{-- Barra de progreso del ciclo de extracción (App\Livewire\ProgresoCiclo). --}}
<div
    @if ($enCurso) wire:poll.4s @else wire:poll.15s @endif
    class="pc-ciclo"
>
    <style>
        .pc-card { margin: 0 0 16px; padding: 14px 18px; border-radius: 14px; border: 1px solid rgba(26, 75, 140, .22); background: rgba(238, 244, 253, .78); backdrop-filter: blur(10px); -webkit-backdrop-filter: blur(10px); color: #1E293B; box-shadow: 0 6px 18px rgba(15, 23, 42, .06); }
        .pc-cab { display: flex; justify-content: space-between; align-items: baseline; gap: 12px; flex-wrap: wrap; font-size: 13.5px; }
        .pc-cab strong { color: #1A4B8C; }
        .pc-pct { font-size: 20px; font-weight: 800; color: #1A4B8C; font-variant-numeric: tabular-nums; }
        .pc-barra { position: relative; height: 12px; margin: 10px 0 8px; border-radius: 999px; background: rgba(148, 163, 184, .28); overflow: hidden; }
        .pc-relleno { height: 100%; border-radius: 999px; background: linear-gradient(90deg, #1A4B8C, #3B82F6); transition: width .8s ease; position: relative; overflow: hidden; }
        .pc-relleno::after { content: ""; position: absolute; inset: 0; background: linear-gradient(90deg, transparent, rgba(255, 255, 255, .35), transparent); animation: pc-brillo 1.6s linear infinite; }
        @keyframes pc-brillo { from { transform: translateX(-100%); } to { transform: translateX(100%); } }
        @media (prefers-reduced-motion: reduce) { .pc-relleno::after { animation: none; } .pc-relleno { transition: none; } }
        .pc-fases { display: grid; grid-template-columns: repeat(6, 1fr); gap: 6px; font-size: 11px; color: #64748B; }
        .pc-fase { display: flex; align-items: center; gap: 5px; min-width: 0; }
        .pc-fase span:last-child { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .pc-punto { flex-shrink: 0; width: 8px; height: 8px; border-radius: 50%; background: #CBD5E1; }
        .pc-hecha .pc-punto { background: #16A34A; }
        .pc-actual { color: #1A4B8C; font-weight: 700; }
        .pc-actual .pc-punto { background: #3B82F6; box-shadow: 0 0 0 3px rgba(59, 130, 246, .25); }
        .pc-detalle { margin-top: 8px; font-size: 12px; color: #475569; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .pc-fin { border-color: rgba(22, 163, 74, .3); background: rgba(240, 253, 244, .82); }
        .pc-fin strong { color: #166534; }
        .pc-cerrar { border: 0; background: transparent; color: #64748B; font-size: 18px; line-height: 1; cursor: pointer; padding: 0 4px; }
        .pc-giro { display: inline-block; width: 12px; height: 12px; margin-right: 6px; vertical-align: -1px; border: 2px solid rgba(26, 75, 140, .25); border-top-color: #1A4B8C; border-radius: 50%; animation: pc-girar .9s linear infinite; }
        @keyframes pc-girar { to { transform: rotate(360deg); } }
        @media (prefers-reduced-motion: reduce) { .pc-giro { animation: none; } }
        @media (max-width: 760px) { .pc-fases { grid-template-columns: repeat(3, 1fr); } }
    </style>

    @if ($enCurso)
        @php $faseActual = (int) ($avance['fase'] ?? 0); @endphp

        <div class="pc-card" role="status" aria-live="polite">
            <div class="pc-cab">
                <div>
                    <span class="pc-giro" aria-hidden="true"></span><strong>Ciclo de extracción en curso</strong>
                    · {{ ($avance['origen'] ?? '') === 'MANUAL' ? 'iniciado desde el panel' : 'automático' }}
                    @if ($inicio)
                        · desde las {{ $inicio }} ({{ $transcurrido }})
                    @endif
                </div>
                <div class="pc-pct">{{ $porcentaje }}%</div>
            </div>

            <div class="pc-barra" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $porcentaje }}" aria-label="Avance del ciclo">
                <div class="pc-relleno" style="width: {{ $porcentaje }}%"></div>
            </div>

            <div class="pc-fases">
                @foreach ($fases as $numero => $nombre)
                    <div @class(['pc-fase', 'pc-hecha' => $numero < $faseActual, 'pc-actual' => $numero === $faseActual])>
                        <span class="pc-punto"></span>
                        <span>{{ $numero }}. {{ $nombre }}</span>
                    </div>
                @endforeach
            </div>

            <div class="pc-detalle">
                @if ($faseActual < 1)
                    Preparando el ciclo…
                @else
                    Fase {{ $faseActual }} de 6: {{ $avance['fase_nombre'] ?? $fases[$faseActual] ?? '' }}
                    @if (! empty($avance['pasos']))
                        · {{ (int) $avance['paso'] }} de {{ (int) $avance['pasos'] }}
                    @endif
                    @if (! empty($avance['detalle']))
                        · {{ $avance['detalle'] }}
                    @endif
                @endif
            </div>
        </div>
    @elseif ($terminado)
        <div class="pc-card pc-fin" role="status">
            <div class="pc-cab">
                <div>
                    <strong>✓ Ciclo de extracción terminado</strong>
                    · {{ mb_strtolower(str_replace('_', ' ', (string) ($terminado['estado'] ?? ''))) }}
                    · {{ (int) ($terminado['descubiertos_nuevos'] ?? 0) }} descubiertos en internet
                    · {{ (int) ($terminado['fuentes_consultadas'] ?? 0) }} fuentes leídas
                    · {{ (int) ($terminado['publicados'] ?? 0) }} publicadas
                </div>
                <button type="button" class="pc-cerrar" wire:click="cerrar" aria-label="Cerrar aviso">×</button>
            </div>
        </div>
    @endif
</div>
