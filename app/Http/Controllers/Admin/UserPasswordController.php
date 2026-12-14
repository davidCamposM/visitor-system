<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ResetUserPasswordRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;

/**
 * El administrador pone una contraseña nueva a una cuenta que olvidó la suya (RF-02).
 *
 * El permiso no se revisa aquí: la ruta ya exige UserPolicy@resetPassword.
 */
class UserPasswordController extends Controller
{
    /**
     * Guarda la contraseña nueva (cifrada por el cast "hashed" del modelo). Las
     * sesiones abiertas de esa cuenta se cierran en su siguiente visita
     * (middleware AuthenticateSession).
     */
    public function update(ResetUserPasswordRequest $request, User $user): RedirectResponse
    {
        $user->update(['password' => $request->validated('password')]);

        return redirect()
            ->route('admin.users.index')
            ->with('status', "Contraseña restablecida: {$user->name}. Entrégale la nueva de forma segura.");
    }
}
