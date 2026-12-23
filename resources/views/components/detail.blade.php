{{--
    Un dato del detalle de una visita, dentro de una lista de definiciones (<dl>): su nombre y su
    valor. En el teléfono el valor va bajo el nombre; desde la tableta, al lado. Sin valor dice "Sin
    informar": las visitas más antiguas no tienen los datos que se agregaron después.

    Uso: <x-detail label="País">Chile</x-detail>
--}}
@props(['label'])

{{-- grid-cols-1: el dato no se ensancha más que la tarjeta, y un valor largo (un correo) se corta. --}}
<div class="grid grid-cols-1 gap-1 px-4 py-3 sm:grid-cols-3 sm:gap-4 sm:px-6">
    <dt class="text-sm font-bold text-muted sm:pt-0.5">{{ $label }}</dt>
    {{-- En una línea: los espacios de más se verían en los datos que conservan sus saltos de línea. --}}
    <dd {{ $attributes->class(['text-ink sm:col-span-2']) }}>@if ($slot->isEmpty())<span class="text-muted">Sin informar</span>@else{{ $slot }}@endif</dd>
</div>
