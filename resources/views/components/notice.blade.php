{{--
    Aviso sobre lo que pasa en la página, sin que la persona haya hecho nada mal.

    Uso: <x-notice class="mt-6">Ana Pérez está editando esta visita desde las 10:32.</x-notice>
--}}
<p data-notice {{ $attributes->class(['border-l-4 border-navy bg-white px-4 py-3 text-ink']) }}>
    {{ $slot }}
</p>
