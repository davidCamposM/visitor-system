{{--
    Aviso antes de que venza la sesión (RNF-03, WCAG 2.2.1; paso 8.5). La sesión se cierra tras
    SESSION_LIFETIME minutos sin pedir una página. Unos minutos antes, resources/js/app.js abre este
    diálogo con "Seguir conectado", que la renueva (session.extend) sin salir de la página. Si nadie
    responde, la sesión se cierra igual (computadores compartidos) y el diálogo lo dice, para que
    la persona copie lo que escribió.

    Solo en las páginas con sesión: <x-layouts.app> lo incluye.
--}}
@php
    use Carbon\CarbonInterval;

    // Segundos: el plazo de la sesión y cuánto antes se avisa.
    $lifetime = (int) config('session.lifetime') * 60;
    $warnBefore = 5 * 60;

    $lifetimeText = CarbonInterval::seconds($lifetime)->cascade()->forHumans();
    $warnBeforeText = CarbonInterval::seconds($warnBefore)->cascade()->forHumans();

    $primary = 'inline-flex items-center justify-center rounded-md bg-navy px-4 py-2 font-bold text-white hover:bg-navy-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-navy';
@endphp

<dialog
    data-session-timeout
    data-lifetime="{{ $lifetime }}"
    data-warn-before="{{ $warnBefore }}"
    data-extend-url="{{ route('session.extend') }}"
    data-csrf="{{ csrf_token() }}"
    role="alertdialog"
    aria-labelledby="sesion-por-cerrarse"
    aria-describedby="sesion-por-cerrarse-explicacion"
    class="m-auto w-[min(28rem,calc(100%-2rem))] rounded-lg border border-line bg-white p-6 text-ink shadow-lg backdrop:bg-ink/50"
>
    <div data-session-warning>
        <h2 id="sesion-por-cerrarse" class="text-xl font-bold">Tu sesión está por cerrarse</h2>
        <p id="sesion-por-cerrarse-explicacion" class="mt-3 text-muted">
            Hace casi {{ $lifetimeText }} que no usas el sistema. Por seguridad, tu sesión se cerrará en {{ $warnBeforeText }} y lo que no hayas enviado se perderá.
        </p>
        <p data-session-error role="alert" hidden class="mt-3 font-bold text-danger">
            No se pudo conectar con el sistema. Revisa tu conexión y vuelve a intentarlo.
        </p>
        <button type="button" data-session-extend class="mt-6 {{ $primary }}">Seguir conectado</button>
    </div>

    <div data-session-expired hidden>
        <h2 id="sesion-cerrada" class="text-xl font-bold">Tu sesión se cerró</h2>
        <p id="sesion-cerrada-explicacion" class="mt-3 text-muted">
            Pasaron {{ $lifetimeText }} sin usar el sistema. Si escribiste algo en esta página, cópialo antes de seguir: no se guardó.
        </p>
        <div class="mt-6 flex flex-wrap items-center gap-4">
            <a href="{{ route('login') }}" class="{{ $primary }}">Ingresar de nuevo</a>
            <button type="button" data-session-dismiss class="font-bold text-navy underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-navy">Cerrar este aviso</button>
        </div>
    </div>
</dialog>
