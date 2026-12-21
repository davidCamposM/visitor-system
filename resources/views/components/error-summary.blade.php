{{--
    Resumen de errores de un formulario (RNF-03): dice cuántos datos revisar y enlaza a cada campo
    en el orden del formulario. resources/js/app.js le da el foco al cargar, para que el lector de
    pantalla lo lea primero; sin errores no se muestra.

    Uso: <x-error-summary />
         Con anchors, adónde lleva el error de un campo cuyo id no es su nombre:
         <x-error-summary :anchors="['postgraduate_program' => 'postgraduate-program']" />
--}}
@props(['anchors' => []])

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
                    <a href="#{{ $anchors[$field] ?? $field }}" class="underline underline-offset-4 hover:text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-navy">
                        {{ $errors->first($field) }}
                    </a>
                </li>
            @endforeach
        </ul>
    </div>
@endif
