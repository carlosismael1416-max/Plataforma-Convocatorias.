{{-- Paso extra de las propuestas de infraestructura (FAM), después de «Datos». --}}
@if ($propuesta->esInfraestructura())
    @php
        $proyectosPaso = $propuesta->proyectosInfraestructura()->with(['laminas', 'itemsPresupuesto'])->get();
        $completo = $propuesta->faltantesFam() === []
            && $proyectosPaso->isNotEmpty()
            && $proyectosPaso->every(fn ($p) => $p->completo());
    @endphp
    <a class="step {{ request()->routeIs('filament.*.pages.infraestructura-propuesta') ? 'active' : '' }} {{ $completo ? 'done' : '' }}" href="{{ route('filament.' . filament()->getId() . '.pages.infraestructura-propuesta', ['propuesta' => $propuesta->id]) }}">
        <span class="step-number">🏗</span>
        FAM (SISAD)
    </a>
@endif
