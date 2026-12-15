{{--
    Enlace del menú principal. aria-current marca la página actual: lo anuncian los lectores de
    pantalla y el estilo lo resalta.

    Uso: <x-nav-link :href="route('visits.mine')" :current="request()->routeIs('visits.mine')">Mis visitas</x-nav-link>
--}}
@props(['href', 'current' => false])

<a
    href="{{ $href }}"
    @if ($current) aria-current="page" @endif
    {{ $attributes->class('inline-block rounded-md px-3 py-1.5 text-sm font-bold whitespace-nowrap text-white underline-offset-4 hover:bg-navy-dark hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white aria-[current=page]:bg-navy-dark aria-[current=page]:underline') }}
>{{ $slot }}</a>
