<?php

namespace App\Http\Controllers\Auth;

use App\Actions\SetPassword;
use App\Http\Auth\KnownBrowser;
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
     * Con la contraseña nueva, los navegadores donde la persona entró dejan de ser conocidos. Este sigue siéndolo.
     */
    public function update(ChangePasswordRequest $request, SetPassword $setPassword, KnownBrowser $browser): RedirectResponse
    {
        $setPassword->handle($request->user(), $request->validated('password'));
        $browser->remember($request, $request->user());

        return redirect()
            ->route('password.edit')
            ->with('status', 'Tu contraseña se cambió. Si tenías la sesión abierta en otro equipo, allí se cerró.');
    }
}
