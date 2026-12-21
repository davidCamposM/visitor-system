{{--
    Página de error (paso 8.5): qué pasó, en palabras simples, cómo seguir y el código del error,
    para avisar a la administración si hace falta. Nunca muestra detalles técnicos.

    Usa el diseño de la entrada, que no necesita sesión: una dirección que no existe se responde
    antes de abrir la sesión, así que aquí no se sabe si la persona ingresó.

    Uso: <x-error-page code="404" title="No encontramos esta página">Explicación…</x-error-page>
         :home="false" quita el enlace a la página principal (en mantenimiento tampoco abriría).
--}}
@props(['code', 'title', 'home' => true])

<x-layouts.guest :title="$title">
    <div class="w-full max-w-md">
        <h1 class="text-[length:clamp(1.25rem,6.5vw,1.5rem)] leading-tight font-bold text-ink sm:text-3xl">{{ $title }}</h1>

        <div class="mt-4 space-y-3 text-muted">
            {{ $slot }}
        </div>

        @if ($home)
            {{-- La página principal lleva a cada cuenta a la suya, o a la entrada si no hay sesión. --}}
            <p class="mt-8">
                <a
                    href="{{ route('home') }}"
                    class="inline-flex items-center justify-center rounded-md bg-navy px-4 py-2 font-bold text-white hover:bg-navy-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-navy"
                >Ir a la página principal</a>
            </p>
        @endif

        <p class="mt-8 text-sm text-muted">Código del error: {{ $code }}.</p>
    </div>
</x-layouts.guest>
