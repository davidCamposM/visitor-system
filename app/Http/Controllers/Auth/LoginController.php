<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class LoginController extends Controller
{
    /**
     * Muestra el formulario de inicio de sesión.
     */
    public function create(): View
    {
        return view('auth.login');
    }

    /**
     * Valida las credenciales e inicia la sesión.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        // Nuevo identificador de sesión al entrar, para evitar la fijación de sesión.
        $request->session()->regenerate();

        return redirect()->intended(route('home'));
    }

    /**
     * Cierra la sesión.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        // Borra los datos de la sesión y renueva su token: la sesión anterior deja
        // de servir aunque alguien la haya copiado.
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'Cerraste tu sesión.');
    }
}
