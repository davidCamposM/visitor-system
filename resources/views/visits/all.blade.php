{{--
    "Todas las visitas" (Fase 2, Administración): la pantalla principal del administrador, que ve
    todas las visitas, sea quien sea su responsable.
--}}
<x-layouts.app title="Todas las visitas">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <h1 class="text-3xl font-bold text-ink">Todas las visitas</h1>

        {{-- RF-04: el botón "Registrar visita" abre el formulario. --}}
        @can('create', App\Models\Visit::class)
            <a
                href="{{ route('visits.create') }}"
                class="inline-flex items-center justify-center rounded-md bg-navy px-4 py-2 font-bold text-white hover:bg-navy-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-navy"
            >
                Registrar visita
            </a>
        @endcan
    </div>

    {{-- Confirmación tras registrar (RF-04) o eliminar (RF-06) una visita. --}}
    <x-status class="mt-6" />

    {{-- RF-09: filtros Desde y Hasta; $period describe el período filtrado, o es null. --}}
    <x-visit-filters :filter="$filter" />
    @php($period = $filter->period())

    @if ($visits->total() === 0 && $filter->isActive())
        <div class="mt-8 max-w-prose">
            <p class="text-lg font-bold">Ninguna visita coincide con esas fechas.</p>
            <p class="mt-1 text-muted">Prueba con otro período o limpia los filtros.</p>
        </div>
    @elseif ($visits->total() === 0)
        <div class="mt-8 max-w-prose">
            <p class="text-lg font-bold">Todavía no hay visitas registradas.</p>
            <p class="mt-1 text-muted">Aquí aparecerán todas las visitas, sea quien sea su responsable.</p>
        </div>
    @else
        {{-- Las eliminadas siguen guardadas (eliminación recuperable): por eso se aclara. --}}
        <p class="mt-6 max-w-prose text-lg text-muted">
            {{ Number::format($visits->total()) }} {{ $visits->total() === 1 ? 'visita' : 'visitas' }} en el sistema{{ $period ? " {$period}" : '' }}, sin contar las eliminadas.
        </p>

        <x-visit-table
            :visits="$visits"
            caption="Todas las visitas, de la fecha de inicio más reciente a la más antigua"
            with-responsible
        />
    @endif
</x-layouts.app>
