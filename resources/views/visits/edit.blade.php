{{--
    Editar una visita (RF-06). Solo llega quien la tiene en su entorno (VisitPolicy@update). Los
    campos son los de "Registrar visita" (visits/partials/fields), con los datos guardados. El
    responsable se muestra, pero no se cambia: solo el administrador lo reasigna.

    Mientras está abierto, la visita es de quien la edita: resources/js/edit-turn.js renueva el turno al
    escribir (data-edit-turn) y lo suelta al salir. Sin JavaScript, dura 10 minutos desde que se abre.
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
            Todos los datos son obligatorios, salvo el programa de Postgrado y la observación adicional.
        </p>

        @if ($conflict)
            @include('visits.partials.edit-conflict')
        @endif

        {{-- Adónde lleva el error del programa, a su grupo de opciones, y el de la versión, que no se ve. --}}
        <x-error-summary :anchors="['postgraduate_program' => 'postgraduate-program', 'version' => 'visitor_name']" />

        {{--
            novalidate: los errores los entrega el servidor, en español y junto a cada campo.
            autocomplete: con "Atrás", el navegador no pone lo que se escribió antes sobre los datos actuales.
        --}}
        <form
            method="POST"
            action="{{ route('visits.update', $visit) }}"
            data-edit-turn="{{ route('visits.edit-turn', $visit) }}"
            data-form-key="{{ $formKey }}"
            class="mt-8 space-y-7"
            autocomplete="off"
            novalidate
        >
            @csrf
            @method('PUT')
            <input type="hidden" name="version" value="{{ $version }}">

            @include('visits.partials.fields')

            <div>
                <p class="font-bold text-ink">Responsable</p>
                <p class="mt-1 text-ink">
                    {{ $responsible->name }} <span class="text-muted">({{ $responsible->role->label() }}{{ $responsible->is_active ? '' : ', cuenta desactivada' }})</span>. No se cambia al editar la visita.
                </p>
            </div>

            @include('visits.partials.turn-notice')

            <div class="flex flex-wrap items-center gap-4 pt-2">
                <x-button>Guardar cambios</x-button>

                <a href="{{ route('visits.show', $visit) }}" class="font-bold text-navy underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-navy">
                    Cancelar
                </a>
            </div>
        </form>
    </div>
</x-layouts.app>
