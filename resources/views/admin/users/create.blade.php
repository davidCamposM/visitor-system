{{-- Crear una cuenta (RF-02). Solo el administrador llega aquí (UserPolicy@create). Docente viene marcado. --}}
@php
    use App\Enums\Role;
@endphp

<x-layouts.app title="Crear cuenta">
    <div class="max-w-lg">
        <p>
            <a href="{{ route('admin.users.index') }}" class="text-navy underline underline-offset-4 hover:text-navy-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-navy">
                Volver a las cuentas
            </a>
        </p>

        <h1 class="mt-4 text-3xl font-bold text-ink">Crear cuenta</h1>

        <p class="mt-2 text-muted">
            La cuenta queda activa y la persona puede entrar de inmediato con su correo y la
            contraseña inicial.
        </p>

        <x-error-summary />

        {{-- novalidate: los errores los entrega el servidor, en español y junto a cada campo. --}}
        <form method="POST" action="{{ route('admin.users.store') }}" class="mt-8 space-y-6" novalidate>
            @csrf

            <x-form.input name="name" label="Nombre" autocomplete="off" required />

            <x-form.input name="email" label="Correo electrónico" type="email" autocomplete="off" required />

            @include('admin.users.partials.role-field', ['selectedRole' => old('role', Role::Teacher->value)])

            <x-form.input
                name="password"
                label="Contraseña inicial"
                type="password"
                hint="Al menos 10 caracteres, con letras y números. Entrégala a la persona de forma segura."
                autocomplete="new-password"
                required
            />

            <x-form.input
                name="password_confirmation"
                label="Repite la contraseña"
                type="password"
                autocomplete="new-password"
                required
            />

            <div class="flex flex-wrap items-center gap-4 pt-2">
                <x-button>Crear cuenta</x-button>

                <a href="{{ route('admin.users.index') }}" class="font-bold text-navy underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-navy">
                    Cancelar
                </a>
            </div>
        </form>
    </div>
</x-layouts.app>
