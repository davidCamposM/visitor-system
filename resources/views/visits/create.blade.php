{{--
    Registrar una visita (RF-04, RF-05, RF-07, RF-08). Todos los roles llegan aquí
    (VisitPolicy@create); la lista de responsables la arma el controlador con VisitPolicy@assign.
    Los campos son los mismos que al editar (visits/partials/fields); el responsable va al final.
--}}
<x-layouts.app title="Registrar visita">
    <div class="max-w-2xl">
        <p>
            <a href="{{ route('home') }}" class="text-navy underline underline-offset-4 hover:text-navy-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-navy">
                Volver al inicio
            </a>
        </p>

        <h1 class="mt-4 text-3xl font-bold text-ink">Registrar visita</h1>

        <p class="mt-2 text-muted">
            Cada registro corresponde a una persona. Todos los datos son obligatorios, salvo el
            programa de Postgrado y la observación adicional.
        </p>

        <x-status class="mt-6" />

        {{-- Adónde lleva el error del programa, a su grupo de opciones, y el de la clave, que no se ve. --}}
        <x-error-summary :anchors="['postgraduate_program' => 'postgraduate-program', 'form_key' => 'visitor_name']" />

        {{-- novalidate: los errores los entrega el servidor, en español y junto a cada campo. --}}
        <form method="POST" action="{{ route('visits.store') }}" class="mt-8 space-y-7" novalidate>
            @csrf
            <input type="hidden" name="form_key" value="{{ $formKey }}">

            @include('visits.partials.fields')

            @if ($choosesResponsible)
                @php
                    // Una lista (solo posible si se altera el envío) no es ninguna de las opciones.
                    $chosenId = is_array(old('responsible_id')) ? null : old('responsible_id', $defaultResponsibleId);
                @endphp

                <x-form.select name="responsible_id" label="Responsable" hint="La visita quedará en el entorno de esta persona." required>
                    @if ($defaultResponsibleId === null)
                        <option value="">Elige a la persona responsable</option>
                    @endif

                    @foreach ($responsibles as $candidate)
                        <option
                            value="{{ $candidate->id }}"
                            @selected((string) $chosenId === (string) $candidate->id)
                        >
                            {{ $candidate->name }} ({{ $candidate->is(auth()->user()) ? 'tú' : $candidate->role->label() }})
                        </option>
                    @endforeach
                </x-form.select>
            @else
                {{-- El docente registra solo a su nombre (RF-03): no hay nada que elegir. --}}
                <div>
                    <p class="font-bold text-ink">Responsable</p>
                    <p class="mt-1 text-ink">
                        {{ auth()->user()->name }} (tú). Las visitas que registras quedan a tu nombre.
                    </p>
                </div>
            @endif

            @if ($repeat)
                @include('visits.partials.repeat-warning')
            @endif

            <div class="flex flex-wrap items-center gap-4 pt-2">
                @if ($repeat)
                    <x-button name="known_visits" :value="$repeat->knownVisits">Registrar de todas formas</x-button>
                @else
                    <x-button>Registrar visita</x-button>
                @endif

                <a href="{{ route('home') }}" class="font-bold text-navy underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-navy">
                    Cancelar
                </a>
            </div>
        </form>
    </div>
</x-layouts.app>
