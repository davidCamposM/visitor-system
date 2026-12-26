{{--
    "Visitas de docentes" (Fase 2): las autoridades ven las visitas a cargo de todos los docentes.
    Sus propias visitas están en "Mis visitas".
--}}
<x-layouts.app :title="$list->label()">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <h1 class="text-3xl font-bold text-ink">{{ $list->label() }}</h1>

        @can('create', App\Models\Visit::class)
            <a
                href="{{ route('visits.create') }}"
                class="inline-flex items-center justify-center rounded-md bg-navy px-4 py-2 font-bold text-white hover:bg-navy-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-navy"
            >
                Registrar visita
            </a>
        @endcan
    </div>

    <x-status class="mt-6" />

    <x-visit-filters :filter="$filter" />
    @php($period = $filter->range()->label())

    @if ($visits->total() === 0 && $period)
        <div class="mt-8 max-w-prose">
            <p class="text-lg font-bold">Ninguna visita a cargo de docentes coincide con esas fechas.</p>
            <p class="mt-1 text-muted">Prueba con otro período o limpia los filtros.</p>
        </div>
    @elseif ($visits->total() === 0)
        <div class="mt-8 max-w-prose">
            <p class="text-lg font-bold">Todavía no hay visitas a cargo de docentes.</p>
            <p class="mt-1 text-muted">
                Aquí aparecerán las visitas de las que un docente es responsable, también las que tú
                registres para ellos.
            </p>
        </div>
    @else
        <div class="mt-6 flex flex-wrap items-center justify-between gap-x-6 gap-y-3">
            <p class="max-w-prose text-lg text-muted">
                {{ Number::format($visits->total()) }} {{ $visits->total() === 1 ? 'visita' : 'visitas' }} a cargo de docentes{{ $period ? " {$period}" : '' }}.
            </p>

            @can('exportTeachers', App\Models\Visit::class)
                <x-excel-download :filter="$filter" route="visits.teachers.export" all="Todas las visitas de docentes" />
            @endcan
        </div>

        <x-visit-table
            :visits="$visits"
            caption="Visitas a cargo de docentes, de la fecha de inicio más reciente a la más antigua"
            with-responsible
        />
    @endif
</x-layouts.app>
