{{--
    Un dato del detalle de una visita, dentro de una lista de definiciones (<dl>): su nombre y su
    valor. En el teléfono el valor va bajo el nombre; desde la tableta, al lado.

    Uso: <x-detail label="País">Chile</x-detail>
--}}
@props(['label'])

<div class="grid gap-1 px-4 py-3 sm:grid-cols-3 sm:gap-4 sm:px-6">
    <dt class="text-sm font-bold text-muted sm:pt-0.5">{{ $label }}</dt>
    <dd {{ $attributes->class(['text-ink sm:col-span-2']) }}>{{ $slot }}</dd>
</div>
