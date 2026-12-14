<?php

namespace App\Http\Requests\Admin;

use App\Enums\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Datos para crear una cuenta (RF-02).
 *
 * El permiso ya lo revisó la ruta con UserPolicy@create; aquí solo se valida.
 */
class StoreUserRequest extends FormRequest
{
    /**
     * El correo se compara y se guarda en minúsculas, igual que en el login y en el
     * comando del administrador. Los espacios ya los quita Laravel en todos los campos.
     */
    protected function prepareForValidation(): void
    {
        if ($this->filled('email')) {
            $this->merge(['email' => Str::lower($this->string('email'))]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'role' => ['required', Rule::enum(Role::class)],
            // Misma política que el comando del administrador: AppServiceProvider.
            'password' => ['required', 'confirmed', Password::defaults()],
        ];
    }
}
