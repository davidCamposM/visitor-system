<?php

namespace App\Http\Requests\Admin;

use App\Domain\AccountData;
use App\Enums\Role;
use App\Http\Requests\Concerns\NormalizesEmail;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Datos para editar una cuenta: nombre, correo y rol (RF-02).
 *
 * El permiso ya lo revisó la ruta con UserPolicy@update; aquí solo se valida.
 * La contraseña y el estado no se cambian aquí.
 */
class UpdateUserRequest extends FormRequest
{
    use NormalizesEmail;

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var User $account */
        $account = $this->route('user');

        return [
            'name' => ['required', 'string', 'max:255'],
            // El correo de la propia cuenta no cuenta como repetido.
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($account)],
            // Solo dentro del mismo perfil (Role::changeableTo): docente y autoridad se intercambian;
            // una cuenta de administrador no cambia de rol, tampoco la propia, así que siempre queda
            // al menos un administrador.
            'role' => $account->role->changeableTo() === []
                ? ['prohibited']
                : ['required', Rule::enum(Role::class), $this->sameProfile(...)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'role.prohibited' => 'Una cuenta de administrador no cambia de rol: es otro perfil. Si la persona también registrará visitas, crea una cuenta de docente o autoridad aparte.',
        ];
    }

    /**
     * Los datos ya validados. El rol de un administrador no se envía: sigue siendo el que tiene.
     */
    public function accountData(): AccountData
    {
        /** @var User $account */
        $account = $this->route('user');
        $role = $this->validated('role');

        return new AccountData(
            name: $this->validated('name'),
            email: $this->validated('email'),
            role: $role === null ? $account->role : Role::from($role),
        );
    }

    /**
     * Una cuenta de docente o autoridad no pasa a administrador. Un valor que no es un rol ya lo
     * rechaza Rule::enum.
     */
    private function sameProfile(string $attribute, mixed $value, Closure $fail): void
    {
        /** @var User $account */
        $account = $this->route('user');
        $role = is_string($value) ? Role::tryFrom($value) : null;

        if ($role !== null && ! $account->role->canChangeTo($role)) {
            $fail('Una cuenta de docente o autoridad no puede pasar a ser de administrador: es otro perfil. Si la persona administrará el sistema, crea una cuenta de administrador aparte.');
        }
    }
}
