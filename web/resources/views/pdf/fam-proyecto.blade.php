{{-- Documento del proyecto FAM (Etapa 2 del SISAD) para revisar o imprimir. --}}
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Proyecto FAM {{ $anio }}</title>
<style>
    @page { margin: 2cm; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1E293B; line-height: 1.45; }
    h1 { font-size: 16px; color: #1A4B8C; margin: 0 0 4px; }
    .sub { color: #475569; margin: 0 0 16px; }
    .text p { margin: 0 0 6px; }
</style>
</head>
<body>
    @include('pdf.partials.membrete')
    <h1>Fondo de Aportaciones Múltiples {{ $anio }} · Integración de proyecto</h1>
    <p class="sub">{{ $propuesta->fam_plantel ?: 'Plantel sin registrar' }} · {{ $propuesta->titulo }}</p>
    @include('filament.docente.partials.infraestructura-resumen')
</body>
</html>
