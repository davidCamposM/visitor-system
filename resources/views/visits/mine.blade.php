{{--
    "Mis visitas" (RF-04, Fase 2): la pantalla principal de docentes y autoridades. Muestra su
    entorno propio, es decir, las visitas en las que figuran como responsables.
--}}
<x-layouts.app title="Mis visitas">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <h1 class="text-3xl font-bold text-ink">Mis visitas</h1>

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

    {{-- Confirmación tras registrar una visita (RF-04). --}}
    <x-status class="mt-6" />

    @if ($visits->total() === 0)
        <div class="mt-8 max-w-prose">
            <p class="text-lg font-bold">Todavía no tienes visitas a tu cargo.</p>
            <p class="mt-1 text-muted">
                Aquí aparecerán las que registres para ti y las que otra persona registre a tu nombre.
            </p>
        </div>
    @elseif ($visits->isEmpty())
        {{-- Una página que ya no existe; por ejemplo, tras eliminar la última visita de esa página. --}}
        <p class="mt-8 max-w-prose text-lg">
            Esta página no tiene visitas.
            <a
                href="{{ $visits->url(1) }}"
                class="font-bold text-navy underline underline-offset-4 hover:text-navy-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-navy"
            >Ir a la primera página</a>
        </p>
    @else
        <p class="mt-3 max-w-prose text-lg text-muted">
            {{ $visits->total() }} {{ $visits->total() === 1 ? 'visita' : 'visitas' }} a tu cargo.
        </p>

        <div class="mt-6 overflow-x-auto rounded-lg border border-line bg-white">
            <table class="w-full text-left">
                <caption class="sr-only">Mis visitas, de la fecha de inicio más reciente a la más antigua</caption>

                <thead class="border-b border-line bg-paper text-sm text-muted">
                    <tr>
                        <th scope="col" class="px-4 py-3 font-bold">Persona visitante</th>
                        {{-- En pantallas angostas, las fechas y el tipo van bajo el nombre, para que la tabla quepa. --}}
                        <th scope="col" class="hidden px-4 py-3 font-bold sm:table-cell">Fechas</th>
                        <th scope="col" class="px-4 py-3 font-bold">Estado</th>
                        <th scope="col" class="hidden px-4 py-3 font-bold md:table-cell">Tipo</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-line">
                    @foreach ($visits as $visit)
                        <tr>
                            <th scope="row" class="px-4 py-3 align-top font-normal">
                                <span class="block font-bold text-ink">{{ $visit->visitor_name }}</span>
                                <span class="block text-sm text-muted">{{ $visit->origin_institution }}</span>
                                <span class="mt-1 block text-sm sm:hidden">{{ $visit->period_label }}</span>
                                <span class="block text-sm md:hidden">{{ implode(', ', $visit->type_labels) }}</span>
                            </th>

                            <td class="hidden px-4 py-3 align-top whitespace-nowrap sm:table-cell">{{ $visit->period_label }}</td>

                            <td class="px-4 py-3 align-top whitespace-nowrap">
                                <x-visit-status :status="$visit->status" />
                            </td>

                            <td class="hidden px-4 py-3 align-top md:table-cell">
                                @foreach ($visit->type_labels as $label)
                                    <span class="block">{{ $label }}</span>
                                @endforeach
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        {{ $visits->links() }}
    @endif
</x-layouts.app>
