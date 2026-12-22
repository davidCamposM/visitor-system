{{--
    Botón principal. Por defecto envía el formulario; mientras tanto dice "Guardando…", o lo que diga
    data-sending (resources/js/send-once.js).

    Uso: <x-button>Guardar visita</x-button>
--}}
@props(['type' => 'submit'])

<button
    type="{{ $type }}"
    {{ $attributes->class([
        'inline-flex items-center justify-center rounded-md bg-navy px-4 py-2 font-bold text-white',
        'hover:bg-navy-dark disabled:cursor-not-allowed disabled:opacity-60',
        'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-navy',
    ]) }}
>
    {{ $slot }}
</button>
