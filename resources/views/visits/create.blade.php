{{--
    Registrar una visita (RF-04, RF-05, RF-07, RF-08). Todos los roles llegan aquí
    (VisitPolicy@create); la lista de responsables la arma el controlador con VisitPolicy@assign.
    Los campos siguen el orden del diseño (Fase 1, RF-05); el sexo va tras el nombre y el estado
    no se pide, porque se calcula con las fechas.
--}}
@php
    $optionClasses = 'flex cursor-pointer items-center gap-2.5 rounded-md border border-line bg-white px-3 py-2 hover:border-navy has-checked:border-navy has-checked:bg-navy-soft/25';
    $inputClasses = 'size-4 shrink-0 accent-navy focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-navy';
    $checkedTypes = (array) old('types', []);
    // Adónde lleva cada error del resumen: el id del campo o del grupo de opciones.
    $errorAnchors = ['postgraduate_program' => 'postgraduate-program'];
@endphp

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
            programa, que solo se pide para Postgrado.
        </p>

        <x-status class="mt-6" />

        {{--
            Resumen de errores (RNF-03): son muchos campos y un error abajo puede pasar
            inadvertido. Enlaza a cada campo en el orden del formulario; resources/js/app.js le
            da el foco al cargar, para que el lector de pantalla lo lea primero.
        --}}
        @if ($errors->any())
            @php($errorCount = count($errors->keys()))

            <div
                data-error-summary
                tabindex="-1"
                class="mt-8 border-l-4 border-danger bg-white px-4 py-3 focus:outline-2 focus:outline-offset-2 focus:outline-danger"
            >
                <h2 class="font-bold text-danger">
                    {{ $errorCount === 1 ? 'Revisa este dato' : "Revisa estos {$errorCount} datos" }}
                </h2>

                <ul class="mt-2 list-disc space-y-1 pl-5 text-danger">
                    @foreach ($errors->keys() as $field)
                        <li>
                            <a href="#{{ $errorAnchors[$field] ?? $field }}" class="underline underline-offset-4 hover:text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-navy">
                                {{ $errors->first($field) }}
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- novalidate: los errores los entrega el servidor, en español y junto a cada campo. --}}
        <form method="POST" action="{{ route('visits.store') }}" class="mt-8 space-y-7" novalidate>
            @csrf

            <x-form.input name="visitor_name" label="Nombre de la persona visitante" autocomplete="off" required />

            {{-- Una sola opción, ninguna marcada de antemano (pedido el 14-12-2026). --}}
            <fieldset id="visitor_sex" @if ($errors->has('visitor_sex')) aria-describedby="visitor_sex-error" @endif>
                <legend class="font-bold text-ink">Sexo</legend>

                <div class="mt-2 flex flex-wrap gap-2">
                    @foreach ($sexes as $sex)
                        <label class="{{ $optionClasses }}">
                            <input
                                type="radio"
                                name="visitor_sex"
                                value="{{ $sex->value }}" @checked(old('visitor_sex') === $sex->value)
                                required
                                class="{{ $inputClasses }}"
                            >
                            <span>{{ $sex->label() }}</span>
                        </label>
                    @endforeach
                </div>

                @error('visitor_sex')
                    <p id="visitor_sex-error" class="mt-1.5 text-sm font-bold text-danger">{{ $message }}</p>
                @enderror
            </fieldset>

            <x-form.input name="visitor_email" label="Correo electrónico" type="email" autocomplete="off" required />

            {{-- El estado no se pide: se calcula con estas fechas (RF-07, cambiado el 14-12-2026). --}}
            <div>
                <div class="grid gap-6 sm:grid-cols-2">
                    <x-form.input name="starts_on" label="Desde" type="date" hint="Primer día de la visita." described-by="dates-status-note" required />
                    <x-form.input name="ends_on" label="Hasta" type="date" hint="Último día; puede ser el mismo." described-by="dates-status-note" required />
                </div>

                <p id="dates-status-note" class="mt-2 text-sm text-muted">
                    El estado (Próxima, En curso o Finalizada) se calcula solo con estas fechas.
                </p>

                {{--
                    Estado que tendrá la visita según las fechas elegidas. resources/js/app.js muestra
                    la etiqueta que corresponde con la misma regla que VisitStatus::forDates; sin
                    JavaScript no aparece ninguna. aria-live anuncia el cambio.
                --}}
                <p
                    class="mt-2 text-sm"
                    aria-live="polite"
                    data-visit-status
                    data-today="{{ $today }}"
                    data-starts-on="starts_on"
                    data-ends-on="ends_on"
                >
                    @foreach ($statuses as $status)
                        <span data-status="{{ $status->value }}" hidden @class([
                            'inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5',
                            'bg-navy-soft/45 text-navy-dark' => $status === App\Enums\VisitStatus::Upcoming,
                            'bg-leaf/12 text-leaf' => $status === App\Enums\VisitStatus::InProgress,
                            'bg-line text-ink' => $status === App\Enums\VisitStatus::Finished,
                        ])>
                            <span aria-hidden="true" class="size-1.5 rounded-full bg-current"></span>
                            <span>Estado: <strong>{{ $status->label() }}</strong></span>
                        </span>
                    @endforeach
                </p>
            </div>

            {{-- Hasta dos tipos (RF-08). La elección de programa va bajo Postgrado. --}}
            <fieldset id="types" aria-describedby="types-hint{{ $errors->has('types') ? ' types-error' : '' }}">
                <legend class="font-bold text-ink">Tipo</legend>
                <p id="types-hint" class="mt-0.5 text-sm text-muted">Marca uno o dos.</p>

                <div class="mt-2 space-y-2">
                    @foreach ($types as $type)
                        @php($isPostgraduate = $type->code === 'postgraduate')

                        <div>
                            <label class="{{ $optionClasses }}">
                                <input
                                    type="checkbox"
                                    name="types[]"
                                    value="{{ $type->code }}" @checked(in_array($type->code, $checkedTypes, true))
                                    @if ($isPostgraduate) data-reveals="postgraduate-program" aria-controls="postgraduate-program" @endif
                                    class="{{ $inputClasses }}"
                                >
                                <span>{{ $type->name }}</span>
                            </label>

                            {{-- Sin JavaScript se ve siempre; con JavaScript, solo con Postgrado marcado (resources/js/app.js). --}}
                            @if ($isPostgraduate)
                                <fieldset
                                    id="postgraduate-program"
                                    class="mt-2 ml-3 border-l-2 border-navy-soft py-1 pl-5"
                                    aria-describedby="postgraduate-program-hint{{ $errors->has('postgraduate_program') ? ' postgraduate_program-error' : '' }}"
                                >
                                    <legend class="font-bold text-ink">Programa</legend>
                                    <p id="postgraduate-program-hint" class="mt-0.5 text-sm text-muted">
                                        Solo para Postgrado. Cuenta como un solo tipo, aunque elijas ambos programas.
                                    </p>

                                    <div class="mt-2 flex flex-wrap gap-2">
                                        @foreach ($programs as $program)
                                            <label class="{{ $optionClasses }}">
                                                <input
                                                    type="radio"
                                                    name="postgraduate_program"
                                                    value="{{ $program->value }}" @checked(old('postgraduate_program') === $program->value)
                                                    class="{{ $inputClasses }}"
                                                >
                                                <span>{{ $program->label() }}</span>
                                            </label>
                                        @endforeach
                                    </div>

                                    @error('postgraduate_program')
                                        <p id="postgraduate_program-error" class="mt-1.5 text-sm font-bold text-danger">{{ $message }}</p>
                                    @enderror
                                </fieldset>
                            @endif
                        </div>
                    @endforeach
                </div>

                @error('types')
                    <p id="types-error" class="mt-1.5 text-sm font-bold text-danger">{{ $message }}</p>
                @enderror
            </fieldset>

            <x-form.input name="origin_institution" label="Institución de origen" autocomplete="off" required />

            <x-form.textarea name="purpose" label="Objetivo de la visita" rows="4" required />

            <div class="grid gap-6 sm:grid-cols-2">
                <x-form.input name="country" label="País" autocomplete="off" required />
                <x-form.input name="location" label="Lugar en la Facultad" autocomplete="off" required />
            </div>

            @if ($choosesResponsible)
                <x-form.select name="responsible_id" label="Responsable" hint="La visita quedará en el entorno de esta persona." required>
                    @if ($defaultResponsibleId === null)
                        <option value="">Elige a la persona responsable</option>
                    @endif

                    @foreach ($responsibles as $candidate)
                        <option
                            value="{{ $candidate->id }}"
                            @selected((string) old('responsible_id', $defaultResponsibleId) === (string) $candidate->id)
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

            <div class="flex flex-wrap items-center gap-4 pt-2">
                <x-button>Registrar visita</x-button>

                <a href="{{ route('home') }}" class="font-bold text-navy underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-navy">
                    Cancelar
                </a>
            </div>
        </form>
    </div>
</x-layouts.app>
