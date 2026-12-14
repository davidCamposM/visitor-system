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

        {{-- novalidate: los errores los entrega el servidor, en español y junto a cada campo. --}}
        <form method="POST" action="{{ route('admin.users.update', $account) }}" class="mt-8 space-y-6" novalidate>
            @csrf
            @method('PUT')

            <x-form.input name="name" label="Nombre" :value="$account->name" autocomplete="off" required />

            <x-form.input name="email" label="Correo electrónico" type="email" :value="$account->email" autocomplete="off" required />

            @if ($isOwnAccount)
                {{-- Nadie cambia su propio rol: así siempre queda al menos un administrador. --}}
                <div>
                    <p class="font-bold text-ink">Rol</p>
                    <p class="mt-1.5 rounded-md border border-line bg-paper px-3 py-2.5">
                        <span class="block font-bold text-ink">{{ $account->role->label() }}</span>
                        <span class="block text-sm text-muted">
                            No puedes cambiar tu propio rol. Si hace falta, pídeselo a otro administrador.
                        </span>
                    </p>

                    @error('role')
                        <p class="mt-1.5 text-sm font-bold text-danger">{{ $message }}</p>
                    @enderror
                </div>
            @else
                @include('admin.users.partials.role-field', ['selectedRole' => old('role', $account->role->value)])
            @endif

            <div class="flex flex-wrap items-center gap-4 pt-2">
                <x-button>Guardar cambios</x-button>

                <a href="{{ route('admin.users.index') }}" class="font-bold text-navy underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-navy">
                    Cancelar
                </a>
            </div>
        </form>
    </div>
</x-layouts.app>
