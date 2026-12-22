{{--
    Por qué no se podrá guardar (RF-06). Aparece mientras se escribe (resources/js/edit-turn.js) o, con $busy,
    al volver de un intento de guardar; entonces recibe el foco. Queda fijo abajo, para que se vea desde cualquier campo.
--}}
<div
    data-turn-notice
    role="alert"
    @if ($busy === null) hidden @else data-focus-on-load tabindex="-1" @endif
    class="sticky bottom-4 rounded-md border-l-4 border-danger bg-white px-4 py-3 text-ink shadow-lg focus:outline-2 focus:outline-offset-2 focus:outline-danger"
>
    <p data-turn-message class="font-bold">{{ $busy === null ? '' : "No se guardó. {$busy}" }}</p>
    <p data-turn-state="taken" @if ($busy === null) hidden @endif>Lo que escribiste sigue aquí. Vuelve a guardar cuando termine.</p>
    <p data-turn-state="changed" hidden>Lo que escribiste sigue aquí. Al guardar verás qué cambió, antes de reemplazar nada.</p>
    <p data-turn-state="gone" hidden>Esta visita ya no está en tus listados: la eliminaron o pasó a otra persona responsable. No se puede guardar; si necesitas lo que escribiste, cópialo.</p>
    <p data-turn-state="offline" hidden>No se pudo conectar con el sistema. Lo que escribiste sigue aquí: revisa tu conexión y vuelve a guardar.</p>
</div>
