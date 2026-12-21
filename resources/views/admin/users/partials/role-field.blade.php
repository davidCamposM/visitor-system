{{--
    Elección del rol, compartida por "Crear cuenta" y "Editar cuenta".
    Recibe $selectedRole: el valor marcado ('teacher', 'authority' o 'admin'), y $roles: los roles
    que se ofrecen (al editar, solo los del mismo perfil, Role::changeableTo).
--}}
@php
    use App\Enums\Role;

    // Del rol más común al menos común.
    $roles ??= [Role::Teacher, Role::Authority, Role::Admin];
@endphp

{{-- Grupo de opciones: el lector de pantalla anuncia "Rol" antes de cada opción. --}}
{{-- id: el resumen de errores lleva aquí. --}}
<fieldset id="role" @if ($errors->has('role')) aria-describedby="role-error" @endif>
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
