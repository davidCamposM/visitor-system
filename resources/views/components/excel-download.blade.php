{{--
    Descargar un listado de visitas en Excel (RF-10). Sin filtros, un botón descarga todas. Con
    filtros activos, dos opciones juntas: solo las filtradas (las de la tabla, con las mismas
    fechas) o todas. "en Excel" lo leen los lectores de pantalla, que pueden recorrer los enlaces
    sueltos. Quién lo ve lo decide la vista que lo usa, con @can.

    Uso: <x-excel-download :filter="$filter" route="visits.export" all="Todas mis visitas" />
--}}
@props(['filter', 'route', 'all'])

@php($button = 'inline-flex items-center justify-center rounded-md border-2 border-navy bg-white px-4 py-1.5 font-bold text-navy hover:bg-navy hover:text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-navy')

@if ($filter->range()->isEmpty())
    <a href="{{ route($route) }}" class="{{ $button }}">Descargar Excel</a>
@else
    <div role="group" aria-labelledby="descargar-excel" class="flex flex-wrap items-center gap-x-3 gap-y-2">
        <span id="descargar-excel" class="font-bold text-ink">Descargar Excel:</span>
        <a href="{{ route($route, $filter->dates()) }}" class="{{ $button }}">Solo las filtradas<span class="sr-only">, en Excel</span></a>
        <a href="{{ route($route) }}" class="{{ $button }}">{{ $all }}<span class="sr-only">, en Excel</span></a>
    </div>
@endif
