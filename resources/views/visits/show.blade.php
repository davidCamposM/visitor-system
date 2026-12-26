{{--
    Detalle de una visita (RF-06): todos sus datos, en el orden del formulario, y quién la
    registró. Solo llega quien la tiene en su entorno (VisitPolicy@view).
--}}
@php
    $responsible = $visit->responsible;
@endphp

<x-layouts.app :title="$visit->visitor_name">
    <div class="max-w-3xl">
        <p>
            <a href="{{ $backUrl }}" class="text-navy underline underline-offset-4 hover:text-navy-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-navy">
                Volver a {{ $backLabel }}
            </a>
        </p>

        <div class="mt-4 flex flex-wrap items-center justify-between gap-4">
            <h1 class="text-3xl font-bold text-ink">{{ $visit->visitor_name }}</h1>

            {{-- Mientras otra persona la edita, no se ofrece cambiarla. --}}
            @if ($busyTurn === null)
                <div class="flex flex-wrap items-center gap-3">
                    @can('update', $visit)
                        <a
                            href="{{ route('visits.edit', $visit) }}"
                            class="inline-flex items-center justify-center rounded-md bg-navy px-4 py-2 font-bold text-white hover:bg-navy-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-navy"
                        >
                            Editar visita
                        </a>
                    @endcan

                    @can('reassign', $visit)
                        <a
                            href="{{ route('visits.reassign', $visit) }}"
                            class="inline-flex items-center justify-center rounded-md border-2 border-navy bg-white px-4 py-1.5 font-bold text-navy hover:bg-navy hover:text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-navy"
                        >
                            Reasignar responsable
                        </a>
                    @endcan

                    {{-- Lleva a una página que pide confirmar: un clic por error no elimina nada. --}}
                    @can('delete', $visit)
                        <a
                            href="{{ route('visits.delete', $visit) }}"
                            class="inline-flex items-center justify-center rounded-md border-2 border-danger bg-white px-4 py-1.5 font-bold text-danger hover:bg-danger hover:text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-danger"
                        >
                            Eliminar visita
                        </a>
                    @endcan
                </div>
            @endif
        </div>

        @if ($notice = session('notDone') ?? $busyTurn?->summary())
            <x-notice class="mt-6">
                {{ $notice }} Podrás cambiarla cuando termine.
                <a href="{{ route('visits.show', $visit) }}" class="font-bold text-navy underline underline-offset-4 hover:text-navy-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-navy">Comprobar de nuevo</a>
            </x-notice>
        @endif

        <x-status class="mt-6" />

        <dl class="mt-6 divide-y divide-line rounded-lg border border-line bg-white">
            <x-detail label="Sexo">{{ $visit->visitor_sex->label() }}</x-detail>

            <x-detail label="Correo electrónico">
                <a href="mailto:{{ $visit->visitor_email }}" class="text-navy underline underline-offset-4 hover:text-navy-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-navy">{{ $visit->visitor_email }}</a>
            </x-detail>

            <x-detail label="Fechas">{{ $visit->period_label }}</x-detail>

            <x-detail label="Estado"><x-visit-status :status="$visit->status" /></x-detail>

            <x-detail label="Tipo">
                @foreach ($visit->type_labels as $typeLabel)
                    <span class="block">{{ $typeLabel }}</span>
                @endforeach
            </x-detail>

            <x-detail label="Institución de origen">{{ $visit->origin_institution }}</x-detail>

            <x-detail label="Cargo en la institución de origen">{{ $visit->position_label }}</x-detail>

            <x-detail label="Convenio con la UdeC">{{ $visit->agreement_label }}</x-detail>

            {{-- Es opcional: sin ella no falta nada. Este dato y el siguiente conservan sus saltos de línea. --}}
            @if ($visit->additional_note !== null)
                <x-detail label="Observación adicional" class="whitespace-pre-line">{{ $visit->additional_note }}</x-detail>
            @endif

            <x-detail label="Objetivo de la visita" class="whitespace-pre-line">{{ $visit->purpose }}</x-detail>

            <x-detail label="País">{{ $visit->country }}</x-detail>

            <x-detail label="Lugar en la Facultad">{{ $visit->location }}</x-detail>

            <x-detail label="Responsable">
                {{ $responsible->name }} <span class="text-muted">({{ $responsible->role->label() }}{{ $responsible->is_active ? '' : ', cuenta desactivada' }})</span>
            </x-detail>

            <x-detail label="Registrada por">{{ $visit->creator->name }}, el {{ $visit->created_at->translatedFormat('j M Y') }}</x-detail>
        </dl>
    </div>
</x-layouts.app>
