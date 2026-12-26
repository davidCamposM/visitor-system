{{--
    Filtros Desde y Hasta de los listados de visitas (RF-09). Envía al mismo listado por GET, así
    las fechas quedan en la dirección: se conservan al paginar y se pueden guardar. Si una fecha no
    sirve, el error aparece junto a su campo y el listado no se filtra (VisitFilterRequest).

    Uso: <x-visit-filters :filter="$filter" />
--}}
@props(['filter'])

{{-- novalidate: los errores los entrega el servidor, en español y junto a cada campo. --}}
<form
    method="GET"
    action="{{ url()->current() }}"
    role="search"
    aria-labelledby="filtros-titulo"
    class="mt-6 rounded-lg border border-line bg-white p-4 sm:p-5"
    novalidate
>
    <h2 id="filtros-titulo" class="font-bold text-ink">Filtrar por fechas</h2>
    <p id="filtros-nota" class="mt-0.5 text-sm text-muted">
        Muestra las visitas del período, también las que coinciden solo en parte.
    </p>

    {{-- Alineado arriba: un mensaje de error bajo un campo no mueve los demás. --}}
    <div class="mt-4 flex flex-wrap items-start gap-x-4 gap-y-4">
        <div class="w-full sm:w-48">
            <x-form.input name="desde" label="Desde" type="date" :value="$filter->typed('desde')" :errors="$filter->errors()" described-by="filtros-nota" />
        </div>

        <div class="w-full sm:w-48">
            <x-form.input name="hasta" label="Hasta" type="date" :value="$filter->typed('hasta')" :errors="$filter->errors()" described-by="filtros-nota" />
        </div>

        {{-- sm:mt-7.5 = alto de la etiqueta (24 px) más su separación (6 px): el botón queda a la altura de los campos. --}}
        <div class="flex items-center gap-5 sm:mt-7.5">
            <x-button>Filtrar</x-button>

            @if ($filter->isUsed())
                <a
                    href="{{ url()->current() }}"
                    class="font-bold text-navy underline underline-offset-4 hover:text-navy-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-navy"
                >Limpiar filtros</a>
            @endif
        </div>
    </div>
</form>
