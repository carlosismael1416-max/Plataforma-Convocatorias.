{{--
    Propuesta de infraestructura según el módulo FAM del SISAD: datos del
    oficio, resumen de necesidades (Etapa 1) e integración (Etapa 2).
    Estilos en línea: se usa en la vista previa y en los PDF (dompdf).
--}}
@php
    $proyectosInfra = $propuesta->relationLoaded('proyectosInfraestructura')
        ? $propuesta->proyectosInfraestructura
        : $propuesta->proyectosInfraestructura()->with(['itemsPresupuesto', 'laminas'])->get();
    $dineroInfra = fn ($monto) => $monto === null ? '—' : '$' . number_format((int) $monto);
    $laminasInfra = \App\Models\ProyectoInfraestructura::LAMINAS;
    $celda = 'border:1px solid #CBD5E1;padding:6px 8px;font-size:11px;vertical-align:top;';
    $cabecera = 'border:1px solid #1A4B8C;padding:6px 8px;font-size:11px;background:#1A4B8C;color:#fff;text-align:left;';
    $titulo = 'font-weight:bold;font-size:12px;color:#1A4B8C;margin:12px 0 4px;';
    $textoFam = fn ($valor, $vacio) => \App\Support\TextoEnriquecido::mostrar($valor, $vacio);
@endphp

<table style="width:100%;border-collapse:collapse;margin-bottom:10px">
    <tr>
        <td style="{{ $celda }}width:50%"><strong>Plantel:</strong> {{ $propuesta->fam_plantel ?: '—' }}</td>
        <td style="{{ $celda }}"><strong>Número de oficio:</strong> {{ $propuesta->fam_numero_oficio ?: '—' }}</td>
    </tr>
</table>

<div style="{{ $titulo }}">Resumen de necesidades (Etapa 1)</div>
<table style="width:100%;border-collapse:collapse;margin:4px 0 12px">
    <thead>
        <tr>
            <th style="{{ $cabecera }}">Prioridad</th>
            <th style="{{ $cabecera }}">Rubro</th>
            <th style="{{ $cabecera }}">Proyecto</th>
            <th style="{{ $cabecera }}">Responsable</th>
            <th style="{{ $cabecera }}text-align:right">Costo con IVA</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($proyectosInfra as $p)
            <tr>
                <td style="{{ $celda }}">{{ $p->prioridad }}</td>
                <td style="{{ $celda }}">{{ $p->rubroTexto() }}</td>
                <td style="{{ $celda }}">{{ $p->nombre }}<br><span style="color:#64748B">{{ $p->tipoTexto() }}</span></td>
                <td style="{{ $celda }}">{{ $p->responsable_nombre ?: '—' }}@if ($p->responsable_cargo)<br><span style="color:#64748B">{{ $p->responsable_cargo }}</span>@endif</td>
                <td style="{{ $celda }}text-align:right">{{ $dineroInfra($p->montoSolicitado()) }}</td>
            </tr>
        @empty
            <tr><td colspan="5" style="{{ $celda }}">Sin proyectos registrados.</td></tr>
        @endforelse
    </tbody>
    @if ($proyectosInfra->isNotEmpty())
        <tfoot>
            <tr>
                <td colspan="4" style="{{ $celda }}font-weight:bold">Total</td>
                <td style="{{ $celda }}text-align:right;font-weight:bold">{{ $dineroInfra($proyectosInfra->sum(fn ($p) => $p->montoSolicitado())) }}</td>
            </tr>
        </tfoot>
    @endif
</table>

<div style="{{ $titulo }}">Introducción</div>
<div class="text rico">{!! $textoFam($propuesta->fam_introduccion, 'Sin introducción.') !!}</div>

<div style="{{ $titulo }}">Diagnóstico institucional</div>
<div class="text rico">{!! $textoFam($propuesta->diagnostico, 'Sin diagnóstico.') !!}</div>

<div style="{{ $titulo }}">Objetivo general</div>
<div class="text rico">{!! $textoFam($propuesta->fam_objetivo_general, 'Sin objetivo general.') !!}</div>

@foreach ($proyectosInfra as $p)
    <div style="border:1px solid #E2E8F0;border-radius:8px;padding:10px 12px;margin:10px 0;page-break-inside:avoid">
        <div style="font-weight:bold;font-size:13px">Prioridad {{ $p->prioridad }}. {{ $p->nombre }}</div>
        <div style="font-size:11px;color:#475569;margin-bottom:6px">{{ $p->rubroTexto() }} · {{ $p->tipoTexto() }}@if ($p->esObra() && $p->tipoObraTexto()) · {{ $p->tipoObraTexto() }}@endif @if ($p->esObra() && $p->etapaObraTexto()) · {{ $p->etapaObraTexto() }}@endif</div>
        <table style="width:100%;border-collapse:collapse;margin-bottom:6px">
            <tr>
                <td style="{{ $celda }}width:34%"><strong>Costo con IVA:</strong> {{ $dineroInfra($p->montoSolicitado()) }}</td>
                <td style="{{ $celda }}width:33%"><strong>Matrícula 2024-2025:</strong> {{ $p->matricula !== null ? number_format($p->matricula) : '—' }}</td>
                <td style="{{ $celda }}"><strong>Incremento de matrícula:</strong> {{ $p->incremento_matricula !== null ? number_format($p->incremento_matricula) : '—' }}</td>
            </tr>
            <tr>
                <td colspan="3" style="{{ $celda }}"><strong>Criterios:</strong> {{ implode('; ', $p->criteriosTexto()) ?: '—' }}</td>
            </tr>
        </table>
        @foreach ([
            'introduccion' => 'Introducción',
            'descripcion' => 'Descripción',
            ($p->esObra() ? 'uso' : 'impacto') => ($p->esObra() ? 'Uso' : 'Impacto que va a tener'),
            'impacto_negativo' => 'Impacto negativo (si no se asignan recursos)',
            'justificacion' => 'Justificación',
        ] as $campoInfra => $etiquetaInfra)
            @if (filled($p->{$campoInfra}))
                <div style="font-size:11px;margin-bottom:4px"><strong>{{ $etiquetaInfra }}:</strong> {!! nl2br(e($p->{$campoInfra})) !!}</div>
            @endif
        @endforeach
        @if ($objetivosInfra = $p->objetivosEspecificos())
            <div style="font-size:11px;margin-bottom:4px"><strong>Objetivos específicos:</strong>
                @foreach ($objetivosInfra as $i => $objetivo)<br>{{ $i + 1 }}. {{ $objetivo }}@endforeach
            </div>
        @endif
        <div style="font-size:11px;margin-top:4px"><strong>Documentos:</strong>
            {{ $p->laminas->map(fn ($l) => $l->nombre . ' (' . ($laminasInfra[$l->tipo_lamina] ?? 'Documento') . ')')->implode('; ') ?: 'Sin documentos.' }}
            @if ($faltantesInfra = $p->laminasFaltantes())
                <span style="color:#B45309"> · Faltan: {{ collect($faltantesInfra)->map(fn ($l) => $laminasInfra[$l])->implode(', ') }}</span>
            @endif
        </div>
    </div>
@endforeach

<div style="{{ $titulo }}">Conclusión</div>
<div class="text rico">{!! $textoFam($propuesta->fam_conclusion, 'Sin conclusión.') !!}</div>
