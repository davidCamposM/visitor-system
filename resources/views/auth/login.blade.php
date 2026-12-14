<x-layouts.app title="Iniciar sesión">
    <div class="mx-auto max-w-sm">
        <h1 class="text-3xl font-bold text-ink">Iniciar sesión</h1>

        <p class="mt-2 text-moss">
            Ingresa con la cuenta que te entregó la administración del sistema.
        </p>

        @if (session('status'))
            <p role="status" class="mt-6 border-l-4 border-pine bg-white px-4 py-3 text-ink">
                {{ session('status') }}
            </p>
        @endif

        {{-- novalidate: los errores los entrega el servidor, en español y junto a cada campo. --}}
        <form method="POST" action="{{ route('login') }}" class="mt-8 space-y-5" novalidate>
            @csrf

            <x-form.input
                name="email"
                label="Correo electrónico"
                type="email"
                autocomplete="username"
                required
                autofocus
            />

            <x-form.input
                name="password"
                label="Contraseña"
                type="password"
                autocomplete="current-password"
                required
            />

            <x-button class="w-full">Ingresar</x-button>
        </form>
    </div>
</x-layouts.app>
