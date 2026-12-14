{{-- Página de bienvenida provisional: cambiará cuando exista el inicio de sesión. --}}
<x-layouts.app>
    <h1 class="text-3xl font-bold text-ink">Registro de visitas académicas</h1>

    <p class="mt-3 max-w-prose text-lg text-moss">
        Aquí la Facultad registra y consulta las visitas de académicos e investigadores
        de otras instituciones.
    </p>

    <p class="mt-6">
        <a href="{{ route('login') }}" class="font-bold text-pine underline underline-offset-4 hover:text-pine-dark">
            Iniciar sesión
        </a>
    </p>
</x-layouts.app>
