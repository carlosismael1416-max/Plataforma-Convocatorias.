{{-- Pie de página de los tres paneles: Proyec Radar junto a los logos
     institucionales del TecNM y del ITSVA. --}}
<footer class="itsva-pie">
    <span class="itsva-pie-app">
        <img src="{{ asset('images/proyec-radar-nombre.png') }}" alt="Proyec Radar" width="121" height="18">
        <span>© {{ now()->year }} · Instituto Tecnológico Superior de Valladolid</span>
    </span>
    <span class="itsva-pie-inst">
        <img class="tecnm" src="{{ asset('images/tecnm-logo.png') }}" alt="Tecnológico Nacional de México" height="22">
        <span class="separador" aria-hidden="true"></span>
        <img class="escudo" src="{{ asset('images/itsva-escudo.png') }}" alt="Escudo del Instituto Tecnológico Superior de Valladolid" width="28" height="28">
    </span>
</footer>
