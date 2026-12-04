{{--
    Campo de texto del FAM con contador de caracteres, como los del SISAD
    (cuentan los espacios). Uso dentro de un componente Livewire:
    <x-campo-fam campo="proyecto.descripcion" etiqueta="Descripción" :limite="1000" />
--}}
@props([
    'campo',
    'etiqueta',
    'limite',
    'ayuda' => null,
    'filas' => 4,
    'valor' => '',
    'linea' => false,
])

<div {{ $attributes->merge(['class' => 'inf-campo ancho']) }} x-data="{ n: {{ mb_strlen((string) $valor) }} }">
    <label>
        {{ $etiqueta }}
        <span class="inf-cuenta" :class="{ 'inf-cuenta-limite': n > {{ (int) $limite }} * 0.95 }" x-text="n.toLocaleString('es-MX') + ' / {{ number_format($limite) }}'"></span>
    </label>
    @if ($linea)
        <input type="text" wire:model="{{ $campo }}" maxlength="{{ $limite }}" x-on:input="n = $el.value.length">
    @else
        <textarea wire:model="{{ $campo }}" rows="{{ $filas }}" maxlength="{{ $limite }}" x-on:input="n = $el.value.length"></textarea>
    @endif
    @if ($ayuda)
        <div class="inf-ayuda">{{ $ayuda }}</div>
    @endif
    @error($campo)<div class="inf-error">{{ $message }}</div>@enderror
</div>
