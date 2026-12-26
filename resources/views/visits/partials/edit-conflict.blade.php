{{--
    La visita cambió después de abrir el formulario (RF-06): quién la cambió y qué hay guardado que no coincide
    con lo escrito. Necesita $conflict (App\Http\EditConflict). resources/js/app.js le da el foco al cargar,
    para que el lector de pantalla lo lea primero.
--}}
<section
    data-edit-conflict
    data-focus-on-load
    tabindex="-1"
    aria-labelledby="edit-conflict-title"
    class="mt-8 border-l-4 border-danger bg-white px-4 py-3 focus:outline-2 focus:outline-offset-2 focus:outline-danger"
>
    <h2 id="edit-conflict-title" class="font-bold text-danger">{{ $conflict->title }}</h2>

    <p class="mt-2">
        {{ $conflict->when }} No se guardó lo que escribiste, pero sigue en el formulario.
    </p>

    <p class="mt-3 font-bold">Esto es lo que está guardado ahora y no coincide con tu formulario:</p>

    <dl class="mt-2 divide-y divide-line rounded-lg border border-line">
        @foreach ($conflict->saved as $label => $value)
            <x-detail :$label class="whitespace-pre-line">{{ $value }}</x-detail>
        @endforeach
    </dl>

    <p class="mt-3">
        Si quieres conservar alguno de estos datos, escríbelo en tu formulario. Al guardar de nuevo, queda lo
        que diga tu formulario.
    </p>
</section>
