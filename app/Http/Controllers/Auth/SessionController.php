<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Response;

/**
 * "Seguir conectado" (paso 8.5): el aviso de sesión por vencer (<x-session-timeout>) la renueva sin
 * salir de la página.
 */
class SessionController extends Controller
{
    /**
     * Basta con la petición: cada una que llega con sesión reinicia su plazo. Sin sesión, la ruta
     * responde 401 y el aviso dice que se cerró.
     */
    public function extend(): Response
    {
        return response()->noContent();
    }
}
