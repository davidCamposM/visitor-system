{{-- "Mi contraseña": cada persona cambia la suya, sabiendo la actual. --}}
<x-layouts.app title="Mi contraseña">
    <div class="max-w-lg">
        <h1 class="text-3xl font-bold text-ink">Mi contraseña</h1>

        <p class="mt-2 text-muted">
            Escribe tu contraseña actual y la nueva. Si tienes la sesión abierta en otro
            equipo, allí se cerrará.
        </p>

        <x-status class="mt-6" />

        <x-error-summary />

        {{-- novalidate: los errores los entrega el servidor, en español y junto a cada campo. --}}
        <form method="POST" action="{{ route('password.update') }}" class="mt-8 space-y-6" novalidate>
            @csrf
            @method('PUT')

            <x-form.input
                name="current_password"
                label="Contraseña actual"
                type="password"
                autocomplete="current-password"
                required
            />

            <x-form.input
                name="password"
                label="Nueva contraseña"
                type="password"
                hint="Al menos 10 caracteres, con letras y números."
                autocomplete="new-password"
                required
            />

            <x-form.input
                name="password_confirmation"
                label="Repite la nueva contraseña"
                type="password"
                autocomplete="new-password"
                required
            />

            <div class="pt-2">
                <x-button>Cambiar contraseña</x-button>
            </div>
        </form>
    </div>
</x-layouts.app>
