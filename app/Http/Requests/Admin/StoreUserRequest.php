<?php

namespace App\Http\Requests\Admin;

use App\Enums\Role;
use App\Http\Requests\Concerns\NormalizesEmail;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Datos para crear una cuenta (RF-02).
 *
 * El permiso ya lo revisó la ruta con UserPolicy@create; aquí solo se valida.
 */
class StoreUserRequest extends FormRequest
{
    use NormalizesEmail;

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
