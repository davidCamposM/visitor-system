{{--
    Confirmar la eliminación de una visita (RF-06). Solo llega quien la tiene en su entorno
    (VisitPolicy@delete). La eliminación es recuperable: la visita deja de aparecer, pero queda
    guardada con quién la eliminó y cuándo.
--}}
<x-layouts.app title="Eliminar visita">
    <div class="max-w-2xl">
        <p>
            <a href="{{ route('visits.show', $visit) }}" class="text-navy underline underline-offset-4 hover:text-navy-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-navy">
                Volver a la visita
            </a>
        </p>

        <h1 class="mt-4 text-3xl font-bold text-ink">¿Eliminar la visita de {{ $visit->visitor_name }}?</h1>

        {{-- Lo justo para reconocer la visita antes de confirmar. --}}
        <dl class="mt-6 divide-y divide-line rounded-lg border border-line bg-white">
            <x-detail label="Fechas">{{ $visit->period_label }}</x-detail>
            <x-detail label="Institución de origen">{{ $visit->origin_institution }}</x-detail>
            <x-detail label="Responsable">{{ $visit->responsible->name }}</x-detail>
        </dl>

        <p class="mt-6 max-w-prose">
            La visita dejará de aparecer en los listados. No se borra del sistema: queda guardada,
            junto con quién la eliminó y cuándo.
        </p>

        <form method="POST" action="{{ route('visits.destroy', $visit) }}" class="mt-8 flex flex-wrap items-center gap-4">
            @csrf
            @method('DELETE')

            <button
                type="submit"
                data-sending="Eliminando…"
                class="inline-flex items-center justify-center rounded-md bg-danger px-4 py-2 font-bold text-white hover:bg-danger/90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-danger"
            >
                Sí, eliminar la visita
            </button>

            <a href="{{ route('visits.show', $visit) }}" class="font-bold text-navy underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-navy">
                Cancelar
            </a>
        </form>
    </div>
</x-layouts.app>
