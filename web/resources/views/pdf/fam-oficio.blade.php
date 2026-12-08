{{--
    Oficio de solicitud para el FAM (Etapa 1 del SISAD), según el ejemplo del
    TecNM. Lleva el membrete TecNM | ITSVA; es un borrador para completar y
    firmar: los nombres de los proyectos deben coincidir con los registrados.
--}}
@php
    $dinero = fn ($monto) => '$' . number_format((int) $monto);
    $total = $proyectos->sum(fn ($p) => $p->montoSolicitado());
    $plantel = $propuesta->fam_plantel ?: 'Instituto Tecnológico de <NOMBRE DEL PLANTEL>';
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Oficio de solicitud FAM {{ $anio }}</title>
<style>
    @page { margin: 2.5cm 2.5cm 2cm; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #111; line-height: 1.45; }
    .derecha { text-align: right; }
    .oficio { margin-bottom: 28px; }
    .destinatario { font-weight: bold; margin: 0; }
    p { text-align: justify; margin: 0 0 12px; }
    table { width: 100%; border-collapse: collapse; margin: 10px 0 16px; }
    th, td { border: 1px solid #333; padding: 6px 8px; vertical-align: top; }
    th { background: #E5E7EB; }
    .num { text-align: right; white-space: nowrap; }
    .firma { margin-top: 60px; text-align: center; }
    .ccp { margin-top: 40px; font-size: 9px; }
</style>
</head>
<body>
    @include('pdf.partials.membrete')
    <div class="derecha oficio">
        ______________, a ____ de ______________ de {{ now()->year }}<br>
        Oficio No. {{ $propuesta->fam_numero_oficio ?: '______________' }}<br>
        Asunto: Solicitud de participación en el FAM {{ $anio }}
    </div>

    <p class="destinatario">DIRECTOR GENERAL DEL TECNOLÓGICO NACIONAL DE MÉXICO<br>PRESENTE</p>
    <p style="font-weight: bold; margin-bottom: 18px">At'n. Secretaría de Planeación, Evaluación y Desarrollo Institucional del TecNM</p>

    <p>
        Me permito solicitar de la manera más atenta sea considerado el {{ $plantel }}
        para participar en los recursos del Fondo de Aportaciones Múltiples (FAM) ejercicio fiscal {{ $anio }},
        con {{ $proyectos->count() === 1 ? 'el proyecto que a continuación se menciona' : 'los proyectos que a continuación se mencionan' }}:
    </p>

    <table>
        <thead>
            <tr><th style="width: 8%">Prioridad</th><th>CONCEPTO</th><th style="width: 22%" class="num">MONTO $</th></tr>
        </thead>
        <tbody>
            @forelse ($proyectos as $p)
                <tr><td>{{ $p->prioridad }}</td><td>{{ $p->nombre }}</td><td class="num">{{ $dinero($p->montoSolicitado()) }}</td></tr>
            @empty
                <tr><td colspan="3">Sin proyectos registrados.</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr><th colspan="2" style="text-align: right">TOTAL</th><th class="num">{{ $dinero($total) }}</th></tr>
        </tfoot>
    </table>

    <p>Los montos incluyen IVA. Los proyectos corresponden a los registrados en el módulo FAM (equipo y obra) del SISAD.</p>

    <p>Sin otro particular, hago propicia la ocasión para enviarle un cordial saludo.</p>

    <div class="firma">
        <strong>A T E N T A M E N T E</strong><br>
        <em>Excelencia en Educación Tecnológica®</em>
        <br><br><br><br>
        ______________________________________<br>
        <strong>{{ $propuesta->fam_director ?: 'NOMBRE DE LA PERSONA TITULAR DE LA DIRECCIÓN' }}</strong><br>
        DIRECCIÓN DEL {{ mb_strtoupper($plantel) }}
    </div>

    <div class="ccp">C.c.p. Dirección de Programación, Presupuestación e Infraestructura Física del TecNM.</div>
</body>
</html>
