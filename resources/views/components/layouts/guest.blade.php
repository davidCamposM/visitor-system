{{--
    Diseño de la pantalla de entrada, para quien aún no inicia sesión. Dos mitades en
    todos los tamaños de pantalla: a la izquierda el panel azul con el nombre del sistema,
    el logo oficial y la versión (RF-11); a la derecha el contenido. Cambian los tamaños,
    no la posición: en el computador el panel ocupa la mitad; en el teléfono y la tablet,
    el 42 %, y el logo (que llena el ancho del panel), los textos y los márgenes se achican.

    Uso: <x-layouts.guest title="Iniciar sesión"> ... </x-layouts.guest>
--}}
@props(['title' => null])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <x-layouts.head :title="$title" />
    <body class="flex min-h-screen bg-paper font-sans wrap-break-word text-ink antialiased">
        <a
            href="#contenido"
            class="sr-only focus:not-sr-only focus:absolute focus:top-3 focus:left-3 focus:z-10 focus:rounded-md focus:bg-white focus:px-4 focus:py-2 focus:font-bold focus:text-navy focus:outline-2 focus:outline-navy"
        >
            Saltar al contenido
        </a>

        {{-- Panel de identidad. El logo es blanco sobre transparente: su fondo es este azul, el del sistema. --}}
        <div class="flex w-[42%] shrink-0 flex-col gap-6 bg-navy px-3.5 py-6 text-white sm:px-8 sm:py-8 lg:w-1/2 lg:px-14 lg:py-12">
            <header class="flex flex-1 flex-col gap-6">
                <div class="leading-tight">
                    <p class="text-sm font-bold sm:text-lg lg:text-xl">{{ config('app.name') }}</p>
                    <p class="mt-1 text-xs text-navy-soft sm:text-sm lg:text-base">Facultad de Ciencias Forestales</p>
                </div>

                {{-- my-auto: centrado en el alto que dejan el nombre y la versión. --}}
                <img
                    src="{{ asset('images/logo-udec.png') }}"
                    alt="Universidad de Concepción"
                    width="720"
                    height="654"
                    class="mx-auto my-auto h-auto w-full max-w-md"
                >
            </header>

            <footer class="text-xs text-navy-soft sm:text-sm">
                <p>Versión {{ config('app.version') }}</p>
            </footer>
        </div>

        {{-- min-w-0: el formulario se ajusta al ancho que queda, sin desbordar la pantalla. --}}
        <main id="contenido" class="flex min-w-0 flex-1 items-center justify-center px-4 py-8 sm:px-10 lg:py-12">
            {{ $slot }}
        </main>
    </body>
</html>
