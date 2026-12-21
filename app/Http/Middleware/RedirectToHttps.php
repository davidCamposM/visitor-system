<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Si la dirección del sistema (APP_URL) es https, un pedido por http se lleva a la misma página
 * con https antes de hacer cualquier otra cosa: sin abrir sesión ni procesar formularios (RNF-01,
 * paso 9.2). El servidor de la Facultad responde por http sin redirigir (comprobado el
 * 21-12-2026). En el computador de desarrollo y en la base de pruebas, APP_URL es http y no pasa
 * nada.
 *
 * La dirección de destino sale de APP_URL, no de lo que diga el navegador, para que nadie pueda
 * hacer que el sistema redirija a otro sitio.
 */
class RedirectToHttps
{
    public function handle(Request $request, Closure $next): Response
    {
        $appUrl = rtrim((string) config('app.url'), '/');

        if ($request->secure() || ! str_starts_with($appUrl, 'https://')) {
            return $next($request);
        }

        $path = $request->path() === '/' ? '' : '/'.$request->path();
        $query = $request->getQueryString();

        // 301 para abrir una página; 308 para un formulario, que el navegador reenvía tal cual por
        // https en vez de convertirlo en una página vacía.
        return new RedirectResponse(
            $appUrl.$path.($query !== null ? '?'.$query : ''),
            $request->isMethodSafe() ? 301 : 308,
        );
    }
}
