<?php

namespace App\Http\Auth;

use Illuminate\Auth\SessionGuard;
use Illuminate\Container\Attributes\Auth;
use Illuminate\Http\Request;

/**
 * Salir del sistema (RF-01). Es el único lugar donde se cierra una sesión: al salir y cuando la cuenta se
 * desactiva.
 */
class CloseSession
{
    public function __construct(#[Auth('web')] private readonly SessionGuard $guard) {}

    /**
     * Borra los datos de la sesión y renueva su token: la anterior deja de servir, aunque alguien la haya
     * copiado.
     */
    public function handle(Request $request): void
    {
        $this->guard->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }
}
