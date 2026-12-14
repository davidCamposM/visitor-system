{{--
    Diseño base de todas las páginas: encabezado con el nombre del sistema,
    contenido y pie con la versión (RF-11).

    Uso: <x-layouts.app title="Título de la página"> ... </x-layouts.app>
--}}
@props(['title' => null])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>{{ $title ? $title.' | ' : '' }}{{ config('app.name') }}</title>

        @fonts
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="flex min-h-screen flex-col bg-paper font-sans text-ink antialiased">
        <a
            href="#contenido"
            class="sr-only focus:not-sr-only focus:absolute focus:top-3 focus:left-3 focus:z-10 focus:rounded-md focus:bg-white focus:px-4 focus:py-2 focus:font-bold focus:text-pine focus:outline-2 focus:outline-pine"
        >
            Saltar al contenido
        </a>

        <header class="bg-pine text-white">
            <div class="mx-auto flex max-w-5xl flex-wrap items-center justify-between gap-x-6 gap-y-3 px-4 py-4 sm:px-6">
                <div class="flex items-center gap-3">
                    <x-tree-rings class="size-9 shrink-0 text-ring" />

                    <div class="leading-tight">
                        <a
                            href="{{ route('home') }}"
                            class="text-lg font-bold hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white"
                        >
                            {{ config('app.name') }}
                        </a>
                        <p class="text-sm text-ring">Facultad de Ciencias Forestales</p>
                    </div>
                </div>

                {{-- Quién está conectado y el botón para salir. --}}
                @auth
                    <div class="flex w-full items-center justify-between gap-4 border-t border-white/15 pt-3 sm:w-auto sm:justify-end sm:border-0 sm:pt-0">
                        <p class="leading-tight sm:text-right">
                            <span class="block font-bold">{{ auth()->user()->name }}</span>
                            <span class="block text-sm text-ring">{{ auth()->user()->role->label() }}</span>
                        </p>

                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button
                                type="submit"
                                class="rounded-md border border-ring/50 px-3 py-1.5 text-sm font-bold text-white hover:border-ring hover:bg-pine-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white"
                            >
                                Cerrar sesión
                            </button>
                        </form>
                    </div>
                @endauth
            </div>
        </header>

        <main id="contenido" class="mx-auto w-full max-w-5xl flex-1 px-4 py-10 sm:px-6">
            {{ $slot }}
        </main>

        <footer class="border-t border-line">
            <div class="mx-auto flex max-w-5xl flex-wrap justify-between gap-2 px-4 py-4 text-sm text-moss sm:px-6">
                <p>{{ config('app.name') }}, Facultad de Ciencias Forestales</p>
                <p>Versión {{ config('app.version') }}</p>
            </div>
        </footer>
    </body>
</html>
