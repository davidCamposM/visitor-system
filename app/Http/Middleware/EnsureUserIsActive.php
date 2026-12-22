<?php

namespace App\Http\Middleware;

use App\Http\Auth\CloseSession;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cierra la sesión de una cuenta desactivada en su siguiente visita, aunque la
 * hubiera abierto antes de que la desactivaran.
 */
class EnsureUserIsActive
{
    public function __construct(private readonly CloseSession $closeSession) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || $user->is_active) {
            return $next($request);
        }

        $this->closeSession->handle($request);

        return redirect()->route('login')->withErrors([
            'email' => __('auth.inactive'),
        ]);
    }
}
