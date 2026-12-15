{{--
    Resumen de errores de un formulario de visita (RNF-03): son muchos campos y un error abajo
    puede pasar inadvertido. Enlaza a cada campo en el orden del formulario; resources/js/app.js le
    da el foco al cargar, para que el lector de pantalla lo lea primero.
--}}
@php
    // Adónde lleva cada error del resumen: el id del campo o del grupo de opciones.
    $errorAnchors = ['postgraduate_program' => 'postgraduate-program'];
@endphp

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
