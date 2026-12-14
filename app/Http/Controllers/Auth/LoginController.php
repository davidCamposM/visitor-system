<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\RedirectResponse;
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

        return redirect()->intended('/');
    }
}
