{{--
    La visita puede estar repetida (RF-04): las que ya están y se parecen. Va al final del formulario, junto a
    "Registrar de todas formas". Necesita $repeat (App\Http\RepeatWarning). resources/js/app.js le da el foco
    al cargar; sin JavaScript, la dirección de la página termina en su id y el navegador llega igual.
--}}
<section
    id="visita-repetida"
    data-repeat-warning
    data-focus-on-load
    tabindex="-1"
    aria-labelledby="repeat-warning-title"
    class="border-l-4 border-danger bg-white px-4 py-3 focus:outline-2 focus:outline-offset-2 focus:outline-danger"
>
    <h2 id="repeat-warning-title" class="font-bold text-danger">{{ $repeat->title }}</h2>

    <p class="mt-2">
        No se registró lo que escribiste, pero sigue en el formulario.
        @if ($repeat->visits->isEmpty())
            Esa visita ya no está en tus listados.
        @endif
    </p>

    @if ($repeat->visits->isNotEmpty())
        <ul class="mt-3 divide-y divide-line rounded-lg border border-line">
            @foreach ($repeat->visits as $visit)
                <li class="px-4 py-3">
                    <p class="font-bold wrap-anywhere">{{ $visit->visitor_name }}</p>
                    <p class="text-muted wrap-anywhere">
                        {{ $visit->period_label }}. {{ Arr::join($visit->type_labels, ', ', ' y ') }}. A cargo de {{ $visit->responsible->name }}.
                    </p>
                    <p class="mt-1">
                        <a href="{{ route('visits.show', $visit) }}" target="_blank" class="font-bold text-navy underline underline-offset-4 hover:text-navy-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-navy">Ver la visita<span class="sr-only"> del {{ $visit->period_label }}</span> (se abre en otra pestaña)</a>
                    </p>
                </li>
            @endforeach
        </ul>
    @endif

    @if ($repeat->more > 0)
        <p class="mt-3">Y {{ $repeat->more }} más.</p>
    @endif

    <p class="mt-3">
        @if ($repeat->formWasUsed && $repeat->visits->isNotEmpty())
            Si querías corregirla, ábrela y elige «Editar visita».
        @endif
        Si es otra visita, regístrala de todas formas.
    </p>
</section>
