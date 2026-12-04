<x-filament-panels::page>
    @include('filament.itsva.pestanas-admin-convocatorias', ['activa' => 'categorias'])

    <div style="display: inline-block; margin-bottom: 14px; padding: 10px 16px; border: 1px solid rgba(255, 255, 255, .9); border-radius: 14px; background: rgba(255, 255, 255, .72); -webkit-backdrop-filter: blur(12px); backdrop-filter: blur(12px); color: #334155; font-size: 14px; max-width: 820px; line-height: 1.5">
        Áreas temáticas con las que se clasifican las convocatorias (por ejemplo, investigación).
    </div>

    {{ $this->table }}
</x-filament-panels::page>
