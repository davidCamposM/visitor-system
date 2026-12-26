{{--
    "Visitas eliminadas" (Fase 2, Administración). Solo llega el administrador
    (VisitPolicy@viewDeleted). Cada fila se restaura con su botón (VisitPolicy@restore); una visita
    eliminada no tiene detalle, así que su nombre no es un enlace. En pantallas angostas, lo que no
    cabe en columnas va bajo el nombre, como en los demás listados, y esa columna puede cortar una
    palabra larga para que "Restaurar" quepa (RNF-04).
--}}
<x-layouts.app title="Visitas eliminadas">
    <h1 class="text-3xl font-bold text-ink">Visitas eliminadas</h1>

    <x-status class="mt-6" />

    @if ($visits->total() === 0)
        <div class="mt-8 max-w-prose">
            <p class="text-lg font-bold">No hay visitas eliminadas.</p>
            <p class="mt-1 text-muted">Si se elimina una visita, aparecerá aquí para restaurarla.</p>
        </div>
    @else
        <p class="mt-6 max-w-prose text-lg text-muted">
            {{ Number::format($visits->total()) }} {{ $visits->total() === 1 ? 'visita eliminada' : 'visitas eliminadas' }}.
            No se borraron del sistema: al restaurar una, vuelve a estar a cargo de su responsable.
        </p>

        @if ($visits->isEmpty())
            {{-- Una página que ya no existe; por ejemplo, tras restaurar la última de esa página. --}}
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
                    <caption class="sr-only">Visitas eliminadas, de la eliminada más recientemente a la más antigua</caption>

                    <thead class="border-b border-line bg-paper text-sm text-muted">
                        <tr>
                            <th scope="col" class="px-4 py-3 font-bold">Persona visitante</th>
                            <th scope="col" class="hidden px-4 py-3 font-bold lg:table-cell">Responsable</th>
                            <th scope="col" class="hidden px-4 py-3 font-bold sm:table-cell">Fechas</th>
                            <th scope="col" class="hidden px-4 py-3 font-bold md:table-cell">Eliminada</th>
                            <th scope="col" class="px-4 py-3 font-bold">Acción</th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-line">
                        @foreach ($visits as $visit)
                            @php
                                $deletedLabel = $visit->deleted_at->translatedFormat('j M Y').($visit->deleter ? ", por {$visit->deleter->name}" : '');
                            @endphp

                            <tr>
                                <th scope="row" class="px-4 py-3 align-top font-normal wrap-anywhere">
                                    <span class="block font-bold">{{ $visit->visitor_name }}</span>
                                    <span class="block text-sm text-muted">{{ $visit->origin_institution }}</span>
                                    <span class="mt-1 block text-sm lg:hidden">A cargo de {{ $visit->responsible->name }}</span>
                                    <span class="mt-1 block text-sm sm:hidden">{{ $visit->period_label }}</span>
                                    <span class="block text-sm md:hidden">Eliminada el {{ $deletedLabel }}</span>
                                </th>

                                <td class="hidden px-4 py-3 align-top lg:table-cell">{{ $visit->responsible->name }}</td>

                                <td class="hidden px-4 py-3 align-top whitespace-nowrap sm:table-cell">{{ $visit->period_label }}</td>

                                <td class="hidden px-4 py-3 align-top md:table-cell">{{ $deletedLabel }}</td>

                                <td class="px-4 py-3 align-top">
                                    <form method="POST" action="{{ route('visits.restore', $visit) }}">
                                        @csrf
                                        @method('PATCH')

                                        <button
                                            type="submit"
                                            data-sending="Restaurando…"
                                            class="inline-flex items-center justify-center rounded-md border-2 border-navy bg-white px-3 py-1 text-sm font-bold whitespace-nowrap text-navy hover:bg-navy hover:text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-navy"
                                        >
                                            Restaurar<span class="sr-only"> la visita de {{ $visit->visitor_name }}</span>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{ $visits->links() }}
        @endif
    @endif
</x-layouts.app>
