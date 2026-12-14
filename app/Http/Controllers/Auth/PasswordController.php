<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * "Mi contraseña": cada persona cambia la suya, para cualquier rol.
 */
class PasswordController extends Controller
{
    public function edit(): View
    {
        return view('auth.password');
    }

    /**
     * Guarda la contraseña nueva. Esta sesión sigue abierta; las de otros equipos se
     * cierran en su siguiente visita (middleware AuthenticateSession).
     */
    public function update(ChangePasswordRequest $request): RedirectResponse
    {
        $request->user()->update(['password' => $request->validated('password')]);

        return redirect()
            ->route('password.edit')
            ->with('status', 'Tu contraseña se cambió. Si tenías la sesión abierta en otro equipo, allí se cerró.');
    }
}
