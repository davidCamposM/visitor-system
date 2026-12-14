<?php

namespace App\Http\Requests\Admin;

use App\Enums\Role;
use App\Http\Requests\Concerns\NormalizesEmail;
use App\Models\User;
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
            // Nadie cambia su propio rol: así siempre queda al menos un administrador.
            'role' => $account->is($this->user())
                ? ['prohibited']
                : ['required', Rule::enum(Role::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'role.prohibited' => 'No puedes cambiar tu propio rol. Si hace falta, pídeselo a otro administrador.',
        ];
    }
}
