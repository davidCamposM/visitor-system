{{-- Editar nombre, correo y rol de una cuenta (RF-02). Solo el administrador llega aquí (UserPolicy@update). --}}
@php
    $isOwnAccount = $account->is(auth()->user());
@endphp

<x-layouts.app title="Editar cuenta">
    <div class="max-w-lg">
        <p>
            <a href="{{ route('admin.users.index') }}" class="text-navy underline underline-offset-4 hover:text-navy-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-navy">
                Volver a las cuentas
            </a>
        </p>

        <h1 class="mt-4 text-3xl font-bold text-ink">Editar cuenta</h1>

        <p class="mt-2 text-muted">
            Los cambios se aplican de inmediato, también si la persona tiene la sesión abierta.
        </p>

        <x-error-summary />

        {{-- novalidate: los errores los entrega el servidor, en español y junto a cada campo. --}}
        <form method="POST" action="{{ route('admin.users.update', $account) }}" class="mt-8 space-y-6" novalidate>
            @csrf
            @method('PUT')

            <x-form.input name="name" label="Nombre" :value="$account->name" autocomplete="off" required />

            <x-form.input name="email" label="Correo electrónico" type="email" :value="$account->email" autocomplete="off" required />

            @if ($account->role->changeableTo() === [])
                {{-- El administrador es otro perfil: su rol no cambia (Role::changeableTo), tampoco el propio. --}}
                <div>
                    <p class="font-bold text-ink">Rol</p>
                    <p class="mt-1.5 rounded-md border border-line bg-paper px-3 py-2.5">
                        <span class="block font-bold text-ink">{{ $account->role->label() }}</span>
                        <span class="block text-sm text-muted">
                            Una cuenta de administrador no cambia de rol: es otro perfil. Si la persona también registrará visitas, necesita una cuenta de docente o autoridad aparte.
                        </span>
                    </p>

                    @error('role')
                        <p class="mt-1.5 text-sm font-bold text-danger">{{ $message }}</p>
                    @enderror
                </div>
            @else
                {{-- Docente y autoridad se intercambian; ninguno pasa a administrador. --}}
                @include('admin.users.partials.role-field', [
                    'selectedRole' => old('role', $account->role->value),
                    'roles' => $account->role->changeableTo(),
                ])
            @endif

            <div class="flex flex-wrap items-center gap-4 pt-2">
                <x-button>Guardar cambios</x-button>

                <a href="{{ route('admin.users.index') }}" class="font-bold text-navy underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-navy">
                    Cancelar
                </a>
            </div>
        </form>

        {{-- Formulario aparte: solo envía la contraseña nueva. --}}
        <section aria-labelledby="contrasena" class="mt-12 border-t border-line pt-8">
            <h2 id="contrasena" class="text-xl font-bold text-ink">Contraseña</h2>

            @if ($isOwnAccount)
                <p class="mt-2 text-muted">
                    Tu propia contraseña la cambias en
                    <a href="{{ route('password.edit') }}" class="font-bold text-navy underline underline-offset-4 hover:text-navy-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-navy">Mi contraseña</a>,
                    donde se pide la actual.
                </p>
            @else
                <p class="mt-2 text-muted">
                    Si la persona olvidó su contraseña, ponle una nueva y entrégasela de forma
                    segura. La anterior deja de funcionar y sus sesiones abiertas se cierran.
                </p>

                <form method="POST" action="{{ route('admin.users.password.update', $account) }}" class="mt-6 space-y-6" novalidate>
                    @csrf
                    @method('PUT')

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

                    <x-button>Restablecer contraseña</x-button>
                </form>
            @endif
        </section>

        {{-- Separado del formulario: cambia el estado al instante, sin "Guardar cambios". --}}
        <section aria-labelledby="estado" class="mt-12 border-t border-line pt-8">
            <h2 id="estado" class="text-xl font-bold text-ink">Estado de la cuenta</h2>

            @if ($account->is_active)
                <p class="mt-2 text-muted">
                    <span class="font-bold text-leaf">Activa.</span>
                    La persona puede iniciar sesión.
                </p>

                @if ($isOwnAccount)
                    <p class="mt-4 rounded-md border border-line bg-paper px-3 py-2.5 text-sm text-muted">
                        No puedes desactivar tu propia cuenta.
                    </p>
                @else
                    <p class="mt-2 text-muted">
                        Al desactivarla no podrá entrar y, si tiene la sesión abierta, se le cerrará.
                        Sus datos se conservan y puedes volver a activarla cuando quieras.
                    </p>

                    <form method="POST" action="{{ route('admin.users.deactivate', $account) }}" class="mt-4">
                        @csrf
                        @method('PATCH')
                        <button
                            type="submit"
                            class="inline-flex items-center justify-center rounded-md border-2 border-danger bg-white px-4 py-2 font-bold text-danger hover:bg-danger hover:text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-danger"
                        >
                            Desactivar cuenta
                        </button>
                    </form>
                @endif
            @else
                <p class="mt-2 text-muted">
                    <span class="font-bold text-ink">Desactivada.</span>
                    La persona no puede iniciar sesión. Al activarla podrá entrar de nuevo con su
                    contraseña de siempre.
                </p>

                <form method="POST" action="{{ route('admin.users.activate', $account) }}" class="mt-4">
                    @csrf
                    @method('PATCH')
                    <x-button>Activar cuenta</x-button>
                </form>
            @endif
        </section>
    </div>
</x-layouts.app>
