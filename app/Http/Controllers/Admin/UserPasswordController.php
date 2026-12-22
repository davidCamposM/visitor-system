<?php

namespace App\Http\Controllers\Admin;

use App\Actions\SetPassword;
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
    public function update(ResetUserPasswordRequest $request, User $user, SetPassword $setPassword): RedirectResponse
    {
        $setPassword->handle($user, $request->validated('password'));

        return redirect()
            ->route('admin.users.index')
            ->with('status', "Contraseña restablecida: {$user->name}. Entrégale la nueva de forma segura.");
    }
}
