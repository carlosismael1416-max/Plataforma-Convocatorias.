<x-filament-panels::page>
    @include('filament.itsva.pestanas-admin-convocatorias', ['activa' => 'organismos'])

    <div style="display: inline-block; margin-bottom: 14px; padding: 10px 16px; border: 1px solid rgba(255, 255, 255, .9); border-radius: 14px; background: rgba(255, 255, 255, .72); -webkit-backdrop-filter: blur(12px); backdrop-filter: blur(12px); color: #334155; font-size: 14px; max-width: 820px; line-height: 1.5">
        Dependencias e instituciones que publican convocatorias. El motor reconoce el organismo de una convocatoria por el dominio de su <strong>sitio web</strong>, así que conviene registrarlo (por ejemplo, https://secihti.mx).
    </div>

    {{ $this->table }}
</x-filament-panels::page>
