<x-layouts.guest title="Iniciar sesión">
    <div class="w-full max-w-sm">
        {{-- En el teléfono el título se achica con el ancho (clamp): así cabe en una línea aun en 320 px. --}}
        <h1 class="text-[length:clamp(1.25rem,6.5vw,1.5rem)] leading-tight font-bold text-ink sm:text-3xl lg:text-4xl">Iniciar sesión</h1>

        <p class="mt-2 text-sm text-muted sm:text-base">
            Ingresa con la cuenta que te entregó la administración del sistema.
        </p>

        <x-status class="mt-6" />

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

            <x-button class="w-full" data-sending="Ingresando…">Ingresar</x-button>
        </form>
    </div>
</x-layouts.guest>
