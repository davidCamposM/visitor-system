{{-- Página de inicio provisional: cambiará cuando exista el listado de visitas. --}}
<x-layouts.app title="Inicio">
    <h1 class="text-3xl font-bold text-ink">Hola, {{ auth()->user()->name }}</h1>

    <p class="mt-3 max-w-prose text-lg text-muted">
        Desde aquí registrarás y consultarás las visitas académicas de la Facultad.
        Esas funciones llegarán en las próximas versiones del sistema.
    </p>
</x-layouts.app>
