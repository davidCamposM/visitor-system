{{--
    Emblema del sistema: los anillos de crecimiento de un tronco, con el centro
    desplazado como en un corte real. Es decorativo, por eso se oculta a los
    lectores de pantalla. Toma el color del texto (currentColor).
--}}
<svg {{ $attributes }} viewBox="0 0 32 32" fill="none" aria-hidden="true" focusable="false">
    <g stroke="currentColor" stroke-width="1.5">
        <circle cx="16" cy="16" r="14.25" />
        <circle cx="15" cy="16.8" r="10.5" />
        <circle cx="14.2" cy="17.4" r="7" />
        <circle cx="13.6" cy="17.8" r="3.75" />
    </g>
    <circle cx="13.3" cy="18" r="1.25" fill="currentColor" />
</svg>
