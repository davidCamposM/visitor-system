{{-- Crear una cuenta (RF-02). Solo el administrador llega aquí (UserPolicy@create). --}}
@php
    use App\Enums\Role;

    // Del rol más común al menos común; Docente viene marcado.
    $roles = [Role::Teacher, Role::Authority, Role::Admin];
    $selectedRole = old('role', Role::Teacher->value);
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

        {{-- novalidate: los errores los entrega el servidor, en español y junto a cada campo. --}}
        <form method="POST" action="{{ route('admin.users.store') }}" class="mt-8 space-y-6" novalidate>
            @csrf

            <x-form.input name="name" label="Nombre" autocomplete="off" required />

            <x-form.input name="email" label="Correo electrónico" type="email" autocomplete="off" required />

            {{-- Grupo de opciones: el lector de pantalla anuncia "Rol" antes de cada opción. --}}
            <fieldset @if ($errors->has('role')) aria-describedby="role-error" @endif>
                <legend class="font-bold text-ink">Rol</legend>
                <p class="mt-0.5 text-sm text-muted">Define qué visitas verá la persona y qué podrá hacer.</p>

                <div class="mt-2 space-y-2">
                    @foreach ($roles as $role)
                        <label class="flex cursor-pointer gap-3 rounded-md border border-line bg-white px-3 py-2.5 hover:border-navy has-checked:border-navy has-checked:bg-navy-soft/25">
                            <input
                                type="radio"
                                name="role"
                                value="{{ $role->value }}" @checked($selectedRole === $role->value)
                                class="mt-1 size-4 shrink-0 accent-navy focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-navy"
                            >
                            <span>
                                <span class="block font-bold text-ink">{{ $role->label() }}</span>
                                <span class="block text-sm text-muted">{{ $role->description() }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>

                @error('role')
                    <p id="role-error" class="mt-1.5 text-sm font-bold text-danger">{{ $message }}</p>
                @enderror
            </fieldset>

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
