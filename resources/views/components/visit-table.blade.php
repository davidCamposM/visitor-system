{{--
    Tabla paginada de visitas, común a "Mis visitas", "Visitas de docentes" y "Todas las visitas".
    En pantallas angostas, lo que no cabe en columnas va bajo el nombre de la persona visitante, y
    esa columna puede cortar una palabra larga para que el estado quepa (RNF-04). El marco es
    relative para que el texto oculto no ensanche la página si la tabla se desplaza.
    Si la página pedida ya no existe, lo dice y ofrece volver a la primera.

    Uso: <x-visit-table :visits="$visits" caption="Mis visitas, de la más reciente a la más antigua" />
         Con with-responsible, agrega la columna Responsable (el responsable debe venir cargado).
--}}
@props(['visits', 'caption', 'withResponsible' => false])

@if ($visits->isEmpty())
    {{-- Una página que ya no existe; por ejemplo, tras eliminar la última visita de esa página. --}}
    <p class="mt-8 max-w-prose text-lg">
        Esta página no tiene visitas.
        <a
            href="{{ $visits->url(1) }}"
            class="font-bold text-navy underline underline-offset-4 hover:text-navy-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-navy"
        >Ir a la primera página</a>
    </p>
@else
    <div class="relative mt-6 overflow-x-auto rounded-lg border border-line bg-white">
        <table class="w-full text-left">
            <caption class="sr-only">{{ $caption }}</caption>

            <thead class="border-b border-line bg-paper text-sm text-muted">
                <tr>
                    <th scope="col" class="px-4 py-3 font-bold">Persona visitante</th>
                    @if ($withResponsible)
                        <th scope="col" class="hidden px-4 py-3 font-bold lg:table-cell">Responsable</th>
                    @endif
                    <th scope="col" class="hidden px-4 py-3 font-bold sm:table-cell">Fechas</th>
                    <th scope="col" class="px-4 py-3 font-bold">Estado</th>
                    <th scope="col" class="hidden px-4 py-3 font-bold md:table-cell">Tipo</th>
                </tr>
            </thead>

            <tbody class="divide-y divide-line">
                @foreach ($visits as $visit)
                    <tr>
                        <th scope="row" class="px-4 py-3 align-top font-normal wrap-anywhere">
                            {{-- El nombre lleva al detalle de la visita (RF-06). --}}
                            <span class="block font-bold">
                                <a
                                    href="{{ route('visits.show', $visit) }}"
                                    class="text-navy underline underline-offset-4 hover:text-navy-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-navy"
                                >{{ $visit->visitor_name }}</a>
                            </span>
                            <span class="block text-sm text-muted">{{ $visit->origin_institution }}</span>
                            @if ($withResponsible)
                                <span class="mt-1 block text-sm lg:hidden">A cargo de {{ $visit->responsible->name }}</span>
                            @endif
                            <span class="mt-1 block text-sm sm:hidden">{{ $visit->period_label }}</span>
                            <span class="block text-sm md:hidden">{{ implode(', ', $visit->type_labels) }}</span>
                        </th>

                        @if ($withResponsible)
                            <td class="hidden px-4 py-3 align-top lg:table-cell">{{ $visit->responsible->name }}</td>
                        @endif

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
