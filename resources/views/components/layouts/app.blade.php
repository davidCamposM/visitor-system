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

        <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
        <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">

        @fonts
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="flex min-h-screen flex-col bg-paper font-sans text-ink antialiased">
        <a
            href="#contenido"
            class="sr-only focus:not-sr-only focus:absolute focus:top-3 focus:left-3 focus:z-10 focus:rounded-md focus:bg-white focus:px-4 focus:py-2 focus:font-bold focus:text-navy focus:outline-2 focus:outline-navy"
        >
            Saltar al contenido
        </a>

        <header class="border-b-[3px] border-leaf bg-navy text-white">
            <div class="mx-auto flex max-w-5xl flex-wrap items-center justify-between gap-x-6 gap-y-3 px-4 py-4 sm:px-6">
                <div class="flex items-center gap-3">
                    {{-- El árbol del logo, sobre blanco para conservar sus colores. --}}
                    <span class="flex size-11 shrink-0 items-center justify-center rounded-full bg-white">
                        <img src="{{ asset('images/arbol-facultad.png') }}" alt="" class="size-9">
                    </span>

                    <div class="leading-tight">
                        <a
                            href="{{ route('home') }}"
                            class="text-lg font-bold hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white"
                        >
                            {{ config('app.name') }}
                        </a>
                        <p class="text-sm text-navy-soft">Facultad de Ciencias Forestales</p>
                    </div>
                </div>

                {{-- Menú según los permisos, quién está conectado y el botón para salir. --}}
                @auth
                    {{-- En el teléfono: nombre y "Cerrar sesión" en una fila y el menú debajo; en el computador, todo en una fila. --}}
                    <div class="flex w-full flex-wrap items-center justify-between gap-x-4 gap-y-3 border-t border-white/15 pt-3 sm:w-auto sm:flex-nowrap sm:justify-end sm:gap-6 sm:border-0 sm:pt-0">
                        <nav aria-label="Principal" class="order-last -ml-3 flex w-full items-center gap-1 sm:order-none sm:ml-0 sm:w-auto">
                            {{-- Ocultar el enlace no protege nada: eso lo hace la Policy en la ruta. --}}
                            @can('viewOwn', App\Models\Visit::class)
                                <a
                                    href="{{ route('visits.mine') }}"
                                    @if (request()->routeIs('visits.mine')) aria-current="page" @endif
                                    class="rounded-md px-3 py-1.5 text-sm font-bold whitespace-nowrap text-white underline-offset-4 hover:bg-navy-dark hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white aria-[current=page]:bg-navy-dark aria-[current=page]:underline"
                                >
                                    Mis visitas
                                </a>
                            @endcan

                            @can('viewAny', App\Models\User::class)
                                <a
                                    href="{{ route('admin.users.index') }}"
                                    @if (request()->routeIs('admin.users.*')) aria-current="page" @endif
                                    class="rounded-md px-3 py-1.5 text-sm font-bold whitespace-nowrap text-white underline-offset-4 hover:bg-navy-dark hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white aria-[current=page]:bg-navy-dark aria-[current=page]:underline"
                                >
                                    Cuentas
                                </a>
                            @endcan

                            <a
                                href="{{ route('password.edit') }}"
                                @if (request()->routeIs('password.*')) aria-current="page" @endif
                                class="rounded-md px-3 py-1.5 text-sm font-bold whitespace-nowrap text-white underline-offset-4 hover:bg-navy-dark hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white aria-[current=page]:bg-navy-dark aria-[current=page]:underline"
                            >
                                Mi contraseña
                            </a>
                        </nav>

                        <p class="mr-auto leading-tight sm:mr-0 sm:text-right">
                            <span class="block font-bold">{{ auth()->user()->name }}</span>
                            <span class="block text-sm text-navy-soft">{{ auth()->user()->role->label() }}</span>
                        </p>

                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button
                                type="submit"
                                class="rounded-md border border-navy-soft/50 px-3 py-1.5 text-sm font-bold whitespace-nowrap text-white hover:border-navy-soft hover:bg-navy-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white"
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
            <div class="mx-auto flex max-w-5xl flex-wrap justify-between gap-2 px-4 py-4 text-sm text-muted sm:px-6">
                <p>{{ config('app.name') }}, Facultad de Ciencias Forestales</p>
                <p>Versión {{ config('app.version') }}</p>
            </div>
        </footer>
    </body>
</html>
