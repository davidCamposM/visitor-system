{{--
    Editar una visita (RF-06). Solo llega quien la tiene en su entorno (VisitPolicy@update). Los
    campos son los de "Registrar visita" (visits/partials/fields), con los datos guardados. El
    responsable se muestra, pero no se cambia: solo el administrador lo reasigna (módulo 6).
--}}
@php
    $responsible = $visit->responsible;
@endphp

<x-layouts.app title="Editar visita">
    <div class="max-w-2xl">
        <p>
            <a href="{{ route('visits.show', $visit) }}" class="text-navy underline underline-offset-4 hover:text-navy-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-navy">
                Volver a la visita
            </a>
        </p>

        <h1 class="mt-4 text-3xl font-bold text-ink">Editar visita</h1>

        <p class="mt-2 text-muted">
            Todos los datos son obligatorios, salvo el programa, que solo se pide para Postgrado.
        </p>

        {{-- Adónde lleva el error del programa: su grupo de opciones. --}}
        <x-error-summary :anchors="['postgraduate_program' => 'postgraduate-program']" />

        {{-- novalidate: los errores los entrega el servidor, en español y junto a cada campo. --}}
        <form method="POST" action="{{ route('visits.update', $visit) }}" class="mt-8 space-y-7" novalidate>
            @csrf
            @method('PUT')

            @include('visits.partials.fields')

            <div>
                <p class="font-bold text-ink">Responsable</p>
                <p class="mt-1 text-ink">
                    {{ $responsible->name }} <span class="text-muted">({{ $responsible->role->label() }}{{ $responsible->is_active ? '' : ', cuenta desactivada' }})</span>. No se cambia al editar la visita.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-4 pt-2">
                <x-button>Guardar cambios</x-button>

                <a href="{{ route('visits.show', $visit) }}" class="font-bold text-navy underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-navy">
                    Cancelar
                </a>
            </div>
        </form>
    </div>
</x-layouts.app>
