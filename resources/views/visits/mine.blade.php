{{--
    "Mis visitas" (RF-04, Fase 2): la pantalla principal de docentes y autoridades. Muestra su
    entorno propio, es decir, las visitas en las que figuran como responsables.
--}}
<x-layouts.app :title="$list->label()">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <h1 class="text-3xl font-bold text-ink">{{ $list->label() }}</h1>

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
    @php($period = $filter->range()->label())

    @if ($visits->total() === 0 && $period)
        <div class="mt-8 max-w-prose">
            <p class="text-lg font-bold">Ninguna visita a tu cargo coincide con esas fechas.</p>
            <p class="mt-1 text-muted">Prueba con otro período o limpia los filtros.</p>
        </div>
    @elseif ($visits->total() === 0)
        <div class="mt-8 max-w-prose">
            <p class="text-lg font-bold">Todavía no tienes visitas a tu cargo.</p>
            <p class="mt-1 text-muted">
                Aquí aparecerán las que registres para ti y las que otra persona registre a tu nombre.
            </p>
        </div>
    @else
        <div class="mt-6 flex flex-wrap items-center justify-between gap-x-6 gap-y-3">
            <p class="max-w-prose text-lg text-muted">
                {{ Number::format($visits->total()) }} {{ $visits->total() === 1 ? 'visita' : 'visitas' }} a tu cargo{{ $period ? " {$period}" : '' }}.
            </p>

            {{-- RF-10: descargar en Excel, si la cuenta puede (VisitPolicy@export). --}}
            @can('export', App\Models\Visit::class)
                <x-excel-download :filter="$filter" route="visits.export" all="Todas mis visitas" />
            @endcan
        </div>

        <x-visit-table :visits="$visits" caption="Mis visitas, de la fecha de inicio más reciente a la más antigua" />
    @endif
</x-layouts.app>
