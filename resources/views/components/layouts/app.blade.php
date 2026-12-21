{{--
    Diseño base de las páginas con sesión iniciada: encabezado con el nombre del
    sistema y el menú, contenido y pie con la versión (RF-11). La pantalla de entrada
    usa su propio diseño: <x-layouts.guest>.

    Uso: <x-layouts.app title="Título de la página"> ... </x-layouts.app>
--}}
@props(['title' => null])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <x-layouts.head :title="$title" />
    <body class="flex min-h-screen flex-col bg-paper font-sans wrap-break-word text-ink antialiased">
        <a
            href="#contenido"
            class="sr-only focus:not-sr-only focus:absolute focus:top-3 focus:left-3 focus:z-10 focus:rounded-md focus:bg-white focus:px-4 focus:py-2 focus:font-bold focus:text-navy focus:outline-2 focus:outline-navy"
        >
            Saltar al contenido
        </a>

        <header class="border-b-[3px] border-leaf bg-navy text-white">
            <div class="mx-auto flex max-w-5xl flex-wrap items-center justify-between gap-x-6 gap-y-3 px-4 py-4 sm:px-6">
                <div class="flex items-center gap-3">
                    {{-- El escudo del logo de la Universidad de Concepción, en blanco sobre el azul. --}}
                    <img
                        src="{{ asset('images/escudo-udec.png') }}"
                        alt="Universidad de Concepción"
                        width="109"
                        height="132"
                        class="h-11 w-auto shrink-0"
                    >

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

                {{-- Quién está conectado y el botón para salir; en el teléfono, en su propia fila. --}}
                @auth
                    <div class="flex w-full items-center justify-between gap-4 border-t border-white/15 pt-3 sm:w-auto sm:justify-end sm:gap-6 sm:border-0 sm:pt-0">
                        <p class="leading-tight sm:text-right">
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

            {{-- Menú según los permisos, en su propia fila: así caben las pantallas de cada rol. --}}
            @auth
                <nav aria-label="Principal" class="mx-auto max-w-5xl px-4 sm:px-6">
                    {{-- El margen negativo alinea el texto del primer enlace con el logo. --}}
                    <div class="border-t border-white/15 py-2">
                        <ul class="-ml-3 flex flex-wrap gap-1">
                            {{-- Ocultar un enlace no protege nada: eso lo hace la Policy en cada ruta. --}}
                            @can('viewOwn', App\Models\Visit::class)
                                <li><x-nav-link :href="route('visits.mine')" :current="request()->routeIs('visits.mine')">Mis visitas</x-nav-link></li>
                            @endcan

                            @can('viewTeachers', App\Models\Visit::class)
                                <li><x-nav-link :href="route('visits.teachers')" :current="request()->routeIs('visits.teachers')">Visitas de docentes</x-nav-link></li>
                            @endcan

                            @can('viewAll', App\Models\Visit::class)
                                <li><x-nav-link :href="route('admin.visits.index')" :current="request()->routeIs('admin.visits.*')">Todas las visitas</x-nav-link></li>
                            @endcan

                            @can('viewDeleted', App\Models\Visit::class)
                                <li><x-nav-link :href="route('admin.deleted-visits.index')" :current="request()->routeIs('admin.deleted-visits.*')">Visitas eliminadas</x-nav-link></li>
                            @endcan

                            @can('viewAny', App\Models\User::class)
                                <li><x-nav-link :href="route('admin.users.index')" :current="request()->routeIs('admin.users.*')">Cuentas</x-nav-link></li>
                            @endcan

                            <li><x-nav-link :href="route('password.edit')" :current="request()->routeIs('password.*')">Mi contraseña</x-nav-link></li>
                        </ul>
                    </div>
                </nav>
            @endauth
        </header>

        <main id="contenido" class="mx-auto w-full max-w-5xl flex-1 px-4 py-10 sm:px-6">
            {{ $slot }}
        </main>

        {{-- Aviso antes de que venza la sesión (paso 8.5). --}}
        @auth
            <x-session-timeout />
        @endauth

        <footer class="border-t border-line">
            <div class="mx-auto flex max-w-5xl flex-wrap justify-between gap-2 px-4 py-4 text-sm text-muted sm:px-6">
                <p>{{ config('app.name') }}, Facultad de Ciencias Forestales</p>
                <p>Versión {{ config('app.version') }}</p>
            </div>
        </footer>
    </body>
</html>
