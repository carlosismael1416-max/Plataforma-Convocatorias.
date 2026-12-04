{{-- Membrete de los documentos PDF: TecNM | nombre del instituto | escudo del ITSVA.
     Las imágenes van incrustadas en JPG: DomPDF necesita la extensión GD de
     PHP para PNG, y el servidor puede no tenerla. --}}
@php
    $imagenPdf = fn (string $archivo) => 'data:image/jpeg;base64,' . base64_encode(file_get_contents(resource_path('images/' . $archivo)));
@endphp
<table class="membrete" style="width: 100%; border-collapse: collapse; margin: 0 0 18px; border: 0;">
    <tr>
        <td style="width: 24%; border: 0; padding: 0 0 8px; vertical-align: middle; text-align: left;">
            <img src="{{ $imagenPdf('pdf-tecnm-logo.jpg') }}" alt="Tecnológico Nacional de México" style="height: 50px;">
        </td>
        <td style="border: 0; padding: 0 8px 8px; vertical-align: middle; text-align: center; font-family: DejaVu Sans, sans-serif; color: #1E293B;">
            <div style="font-size: 8.5px; letter-spacing: .5px; color: #475569;">TECNOLÓGICO NACIONAL DE MÉXICO</div>
            <div style="font-size: 11px; font-weight: bold; color: #7A2E2E;">Instituto Tecnológico Superior de Valladolid</div>
        </td>
        <td style="width: 16%; border: 0; padding: 0 0 8px; vertical-align: middle; text-align: right;">
            <img src="{{ $imagenPdf('pdf-itsva-escudo.jpg') }}" alt="Escudo del Instituto Tecnológico Superior de Valladolid" style="height: 56px;">
        </td>
    </tr>
    <tr>
        <td colspan="3" style="border: 0; padding: 0; height: 3px; background: #7A2E2E;"></td>
    </tr>
</table>
