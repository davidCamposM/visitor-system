<?php

namespace App\Http\Controllers\Auth;

use App\Http\Auth\CloseSession;
use App\Http\Auth\OpenSession;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
     * Entra y lleva a la página que la persona quería abrir, o a su pantalla principal.
     */
    public function store(LoginRequest $request, OpenSession $openSession): RedirectResponse
    {
        $openSession->handle($request);

        return redirect()->intended(route('home'));
    }

    public function destroy(Request $request, CloseSession $closeSession): RedirectResponse
    {
        $closeSession->handle($request);

        return redirect()->route('login')->with('status', 'Cerraste tu sesión.');
    }
}
