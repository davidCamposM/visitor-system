{{--
    Bienvenida provisional del administrador, que no tiene visitas a su cargo (docentes y
    autoridades van a "Mis visitas"). La reemplazará la vista "Todas las visitas".
--}}
<x-layouts.app title="Inicio">
    <h1 class="text-3xl font-bold text-ink">Hola, {{ auth()->user()->name }}</h1>

    {{-- Confirmación tras registrar una visita (RF-04). --}}
    <x-status class="mt-6 max-w-prose" />

    <p class="mt-3 max-w-prose text-lg text-muted">
        Desde aquí registras las visitas académicas de la Facultad. El listado para
        consultarlas llegará en la próxima versión del sistema.
    </p>

    {{-- RF-04: el botón "Registrar visita" abre el formulario. --}}
    @can('create', App\Models\Visit::class)
        <p class="mt-8">
            <a
                href="{{ route('visits.create') }}"
                class="inline-flex items-center justify-center rounded-md bg-navy px-4 py-2 font-bold text-white hover:bg-navy-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-navy"
            >
                Registrar visita
            </a>
        </p>
    @endcan
</x-layouts.app>
