{{--
    Navegación entre las páginas de un listado, en español y con los colores del sistema. Es la
    vista de paginación por defecto (AppServiceProvider), así que basta con {{ $visits->links() }}.

    Sigue el patrón accesible habitual: un <nav> con nombre, la página actual marcada con
    aria-current y sin "Anterior" en la primera página ni "Siguiente" en la última.
--}}
@php
    $box = 'inline-flex min-w-10 items-center justify-center rounded-md px-3 py-2 font-bold';
    $link = $box.' text-navy underline-offset-4 hover:bg-white hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-navy';
@endphp

@if ($paginator->hasPages())
    <nav aria-label="Paginación" class="mt-6 flex flex-wrap items-center justify-between gap-x-6 gap-y-3">
        <p class="text-muted">Página {{ $paginator->currentPage() }} de {{ $paginator->lastPage() }}</p>

        <ul class="flex flex-wrap items-center gap-1">
            @unless ($paginator->onFirstPage())
                <li>
                    <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="{{ $link }}">{!! __('pagination.previous') !!}</a>
                </li>
            @endunless

            @foreach ($elements as $element)
                {{-- Un texto ("...") separa las páginas lejanas que no se muestran. --}}
                @if (is_string($element))
                    <li class="px-1 text-muted" aria-hidden="true">…</li>
                @else
                    @foreach ($element as $page => $url)
                        <li>
                            @if ($page === $paginator->currentPage())
                                <span aria-current="page" class="{{ $box }} bg-navy text-white"><span class="sr-only">Página </span>{{ $page }}</span>
                            @else
                                <a href="{{ $url }}" class="{{ $link }}"><span class="sr-only">Página </span>{{ $page }}</a>
                            @endif
                        </li>
                    @endforeach
                @endif
            @endforeach

            @if ($paginator->hasMorePages())
                <li>
                    <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="{{ $link }}">{!! __('pagination.next') !!}</a>
                </li>
            @endif
        </ul>
    </nav>
@endif
