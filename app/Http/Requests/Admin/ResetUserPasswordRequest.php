<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/**
 * Contraseña nueva que el administrador pone a una cuenta (RF-02).
 *
 * El permiso ya lo revisó la ruta con UserPolicy@resetPassword; aquí solo se valida.
 */
class ResetUserPasswordRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            // Misma política que al crear la cuenta: AppServiceProvider.
            'password' => ['required', 'confirmed', Password::defaults()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['password' => 'nueva contraseña'];
    }
}
