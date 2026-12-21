{{--
    Reasignar el responsable de una visita (Fase 2, Administración; paso 6.2). Solo llega el
    administrador (VisitPolicy@reassign). La lista de responsables la arma el controlador con
    VisitPolicy@assign, sin la responsable actual.
--}}
@php
    $responsible = $visit->responsible;
@endphp

<x-layouts.app title="Reasignar responsable">
    <div class="max-w-2xl">
        <p>
            <a href="{{ route('visits.show', $visit) }}" class="text-navy underline underline-offset-4 hover:text-navy-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-navy">
                Volver a la visita
            </a>
        </p>

        <h1 class="mt-4 text-3xl font-bold text-ink">Reasignar la visita de {{ $visit->visitor_name }}</h1>

        {{-- Lo justo para reconocer la visita antes de cambiarla. --}}
        <dl class="mt-6 divide-y divide-line rounded-lg border border-line bg-white">
            <x-detail label="Fechas">{{ $visit->period_label }}</x-detail>
            <x-detail label="Institución de origen">{{ $visit->origin_institution }}</x-detail>
            <x-detail label="Responsable actual">
                {{ $responsible->name }} <span class="text-muted">({{ $responsible->role->label() }}{{ $responsible->is_active ? '' : ', cuenta desactivada' }})</span>
            </x-detail>
        </dl>

        <p class="mt-6 max-w-prose">
            La visita pasará al entorno de la nueva persona responsable y dejará de estar en el de
            {{ $responsible->name }}. Quién la registró no cambia.
        </p>

        <x-error-summary />

        {{-- novalidate: el error lo entrega el servidor, en español y junto al campo. --}}
        <form method="POST" action="{{ route('visits.reassign.update', $visit) }}" class="mt-8 space-y-7" novalidate>
            @csrf
            @method('PUT')

            <x-form.select name="responsible_id" label="Nueva persona responsable" required>
                <option value="">Elige a la nueva persona responsable</option>

                @foreach ($responsibles as $candidate)
                    <option value="{{ $candidate->id }}">
                        {{ $candidate->name }} ({{ $candidate->role->label() }})
                    </option>
                @endforeach
            </x-form.select>

            <div class="flex flex-wrap items-center gap-4 pt-2">
                <x-button>Reasignar visita</x-button>

                <a href="{{ route('visits.show', $visit) }}" class="font-bold text-navy underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-navy">
                    Cancelar
                </a>
            </div>
        </form>
    </div>
</x-layouts.app>
