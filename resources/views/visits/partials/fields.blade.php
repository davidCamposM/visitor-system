{{--
    Campos de una visita, los mismos al registrarla y al editarla (RF-05, RF-07, RF-08). Siguen el
    orden del diseño (Fase 1, RF-05); el sexo va tras el nombre y el estado no se pide, porque se
    calcula con las fechas. Parten con los datos de $visit (vacíos al registrar); tras un error,
    con lo que se envió.

    Necesita $visit y las opciones de VisitController@formOptions: $sexes, $statuses, $today,
    $types, $programs, $positions y $agreementPartners.
--}}
@php
    $optionClasses = 'flex cursor-pointer items-center gap-2.5 rounded-md border border-line bg-white px-3 py-2 hover:border-navy has-checked:border-navy has-checked:bg-navy-soft/25';
    $inputClasses = 'size-4 shrink-0 accent-navy focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-navy';

    // Tras un error, las opciones muestran justo lo que se envió: una casilla desmarcada no se
    // envía, y si se tomara lo guardado volvería a aparecer marcada.
    $submitted = session()->hasOldInput();
    $checkedSex = $submitted ? old('visitor_sex') : $visit->visitor_sex?->value;
    $checkedTypes = $submitted ? (array) old('types', []) : $visit->types->pluck('code')->all();
    $checkedProgram = $submitted ? old('postgraduate_program') : $visit->postgraduate_program?->value;
    $checkedPosition = $submitted ? old('visitor_position') : $visit->visitor_position?->value;
    $checkedAgreement = $submitted ? old('has_agreement') : match ($visit->agreement) {
        null => null,
        App\Enums\Agreement::None => 'no',
        default => 'yes',
    };
    $checkedPartner = $submitted ? old('agreement_with') : $visit->agreement?->value;
@endphp

<x-form.input name="visitor_name" label="Nombre de la persona visitante" :value="$visit->visitor_name" autocomplete="off" required />

{{-- Una sola opción, ninguna marcada de antemano al registrar. --}}
<fieldset id="visitor_sex" @if ($errors->has('visitor_sex')) aria-describedby="visitor_sex-error" @endif>
    <legend class="font-bold text-ink">Sexo</legend>

    <div class="mt-2 flex flex-wrap gap-2">
        @foreach ($sexes as $sex)
            <label class="{{ $optionClasses }}">
                <input
                    type="radio"
                    name="visitor_sex"
                    value="{{ $sex->value }}" @checked($checkedSex === $sex->value)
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

<x-form.input name="visitor_email" label="Correo electrónico" type="email" :value="$visit->visitor_email" autocomplete="off" required />

{{-- El estado no se pide: se calcula con estas fechas (RF-07). --}}
<div>
    <div class="grid gap-6 sm:grid-cols-2">
        <x-form.input name="starts_on" label="Desde" type="date" :value="$visit->starts_on?->toDateString()" hint="Primer día de la visita." described-by="dates-status-note" required />
        <x-form.input name="ends_on" label="Hasta" type="date" :value="$visit->ends_on?->toDateString()" hint="Último día; puede ser el mismo." described-by="dates-status-note" required />
    </div>

    <p id="dates-status-note" class="mt-2 text-sm text-muted">
        El estado (Próxima, En curso o Finalizada) se calcula solo con estas fechas.
    </p>

    {{--
        Estado que tendrá la visita según las fechas elegidas. resources/js/app.js muestra la
        etiqueta que corresponde con la misma regla que VisitStatus::forDates; sin JavaScript no
        aparece ninguna. aria-live anuncia el cambio.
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
                'bg-leaf/6 text-leaf' => $status === App\Enums\VisitStatus::InProgress,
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
            @php($isPostgraduate = $type->isPostgraduate())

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
                        <legend class="font-bold text-ink">Programa (opcional)</legend>
                        <p id="postgraduate-program-hint" class="mt-0.5 text-sm text-muted">
                            Solo para Postgrado. Cuenta como un solo tipo, aunque elijas ambos programas.
                        </p>

                        {{--
                            La primera opción es no elegir ninguno (el programa es opcional): un botón de opción
                            no se puede desmarcar, y así se corrige un programa elegido por error.
                        --}}
                        <div class="mt-2 flex flex-wrap gap-2">
                            @foreach ([null, ...$programs] as $program)
                                <label class="{{ $optionClasses }}">
                                    <input
                                        type="radio"
                                        name="postgraduate_program"
                                        value="{{ $program?->value }}" @checked($checkedProgram === $program?->value)
                                        class="{{ $inputClasses }}"
                                    >
                                    <span>{{ $program?->label() ?? 'Sin especificar' }}</span>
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

<x-form.input name="origin_institution" label="Institución de origen" :value="$visit->origin_institution" autocomplete="off" required />

{{--
    Una sola opción. Ninguna marcada al registrar, ni al editar una visita antigua que no tiene
    cargo: hay que elegirlo. "Otro" muestra un campo para escribirlo.
--}}
<fieldset id="visitor_position" @if ($errors->has('visitor_position')) aria-describedby="visitor_position-error" @endif>
    <legend class="font-bold text-ink">Cargo en la institución de origen</legend>

    <div class="mt-2 flex flex-wrap gap-2">
        @foreach ($positions as $position)
            <label class="{{ $optionClasses }}">
                <input
                    type="radio"
                    name="visitor_position"
                    value="{{ $position->value }}" @checked($checkedPosition === $position->value)
                    required
                    @if ($position === App\Enums\VisitorPosition::Other) data-reveals="visitor-position-other" aria-controls="visitor-position-other" @endif
                    class="{{ $inputClasses }}"
                >
                <span>{{ $position->label() }}</span>
            </label>
        @endforeach
    </div>

    {{-- Sin JavaScript se ve siempre; con JavaScript, solo con "Otro" elegido (resources/js/app.js). --}}
    <div id="visitor-position-other" class="mt-3 ml-3 max-w-md border-l-2 border-navy-soft py-1 pl-5">
        <x-form.input name="visitor_position_other" label="Especifica el cargo" :value="$visit->visitor_position_other" maxlength="100" autocomplete="off" />
    </div>

    @error('visitor_position')
        <p id="visitor_position-error" class="mt-1.5 text-sm font-bold text-danger">{{ $message }}</p>
    @enderror
</fieldset>

{{--
    Convenio con la UdeC. Ninguna respuesta marcada al registrar, ni al editar una visita antigua que no la
    tiene: hay que darla. "Sí" muestra con qué institución es, y "Con otra institución", el campo para
    escribirla. Sin JavaScript se ve todo; lo que no corresponde se descarta (VisitRequest).
--}}
<fieldset id="has_agreement" @if ($errors->has('has_agreement')) aria-describedby="has_agreement-error" @endif>
    <legend class="font-bold text-ink">¿La visita está amparada por un proyecto de colaboración con la UdeC?</legend>

    <div class="mt-2 flex flex-wrap gap-2">
        @foreach (['yes' => 'Sí', 'no' => 'No'] as $answer => $label)
            <label class="{{ $optionClasses }}">
                <input
                    type="radio"
                    name="has_agreement"
                    value="{{ $answer }}" @checked($checkedAgreement === $answer)
                    required
                    @if ($answer === 'yes') data-reveals="agreement_with" aria-controls="agreement_with" @endif
                    class="{{ $inputClasses }}"
                >
                <span>{{ $label }}</span>
            </label>
        @endforeach
    </div>

    <fieldset
        id="agreement_with"
        class="mt-3 ml-3 border-l-2 border-navy-soft py-1 pl-5"
        @if ($errors->has('agreement_with')) aria-describedby="agreement_with-error" @endif
    >
        <legend class="font-bold text-ink">¿Con qué institución es el convenio?</legend>

        <div class="mt-2 flex flex-wrap gap-2">
            @foreach ($agreementPartners as $partner)
                <label class="{{ $optionClasses }}">
                    <input
                        type="radio"
                        name="agreement_with"
                        value="{{ $partner->value }}" @checked($checkedPartner === $partner->value)
                        @if ($partner === App\Enums\Agreement::Other) data-reveals="agreement-institution" aria-controls="agreement-institution" @endif
                        class="{{ $inputClasses }}"
                    >
                    <span>{{ $partner->label() }}</span>
                </label>
            @endforeach
        </div>

        <div id="agreement-institution" class="mt-3 ml-3 max-w-md border-l-2 border-navy-soft py-1 pl-5">
            <x-form.input name="agreement_institution" label="¿Cuál?" :value="$visit->agreement_institution" maxlength="255" autocomplete="off" />
        </div>

        @error('agreement_with')
            <p id="agreement_with-error" class="mt-1.5 text-sm font-bold text-danger">{{ $message }}</p>
        @enderror
    </fieldset>

    @error('has_agreement')
        <p id="has_agreement-error" class="mt-1.5 text-sm font-bold text-danger">{{ $message }}</p>
    @enderror
</fieldset>

{{-- Fuera del convenio, para poder escribirla también cuando no hay. --}}
<x-form.textarea name="additional_note" label="Observación adicional" :value="$visit->additional_note" hint="Opcional." rows="3" />

<x-form.textarea name="purpose" label="Objetivo de la visita" :value="$visit->purpose" rows="4" required />

<div class="grid gap-6 sm:grid-cols-2">
    <x-form.input name="country" label="País" :value="$visit->country" autocomplete="off" required />
    <x-form.input name="location" label="Lugar en la Facultad" :value="$visit->location" autocomplete="off" required />
</div>
