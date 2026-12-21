<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Cabeceras de seguridad de cada respuesta (RNF-01, paso 8.4). Le dicen al navegador:
 *  - que ejecute solo los scripts y estilos del sistema (Content-Security-Policy): los archivos del
 *    sitio y los que llevan la marca (nonce) de esta respuesta, que Vite agrega a los suyos. Un
 *    script que alguien lograra meter en una página no se ejecuta;
 *  - que ningún otro sitio lo muestre dentro de un marco, para engañar a alguien con clics;
 *  - que no adivine el tipo de un archivo, que no diga a otros sitios desde qué página se llegó a
 *    ellos y que no dé a la página cámara, micrófono, ubicación, pagos ni USB;
 *  - que no guarde ninguna página: en un computador compartido, quien llega después no ve con
 *    "Atrás" las visitas de quien cerró su sesión.
 *
 * HSTS (que el navegador use siempre HTTPS) no va aquí: valdría para todo el dominio de la
 * Facultad, no solo para el sistema, y lo decide el administrador del servidor (paso 9.2). Sin
 * HSTS, RedirectToHttps lleva igual de http a https.
 */
class AddSecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::useCspNonce();

        $response = $next($request);

        $response->headers->add([
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'same-origin',
            'Cross-Origin-Opener-Policy' => 'same-origin',
            'Cross-Origin-Resource-Policy' => 'same-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=()',
        ]);

        // Ninguna página ni descarga se guarda en el navegador ni en un proxy intermedio.
        $response->headers->set('Cache-Control', 'no-store, private');

        if ($this->appliesContentPolicy($response)) {
            $response->headers->set('Content-Security-Policy', $this->contentPolicy($nonce));
        }

        // PHP anuncia su versión en cada respuesta (X-Powered-By); no hace falta darle esa pista
        // a nadie. En el servidor no se puede apagar desde la configuración de PHP.
        header_remove('X-Powered-By');

        return $response;
    }

    /**
     * La política se omite en dos casos que solo existen en el equipo de desarrollo:
     *  - con `npm run dev`, Vite sirve los estilos y scripts desde su propio servidor y los cambia
     *    en vivo, sin la marca;
     *  - la página de diagnóstico de errores de Laravel (APP_DEBUG activo, nunca en producción)
     *    trae su propio código sin la marca. Es la de una falla (500) que no es un error HTTP; los
     *    errores HTTP, como el mantenimiento (503), tienen página propia del sistema (paso 8.5).
     */
    private function appliesContentPolicy(Response $response): bool
    {
        if (Vite::isRunningHot()) {
            return false;
        }

        $exception = $response->exception ?? null;

        return ! (config('app.debug')
            && $response->getStatusCode() >= 500
            && $exception !== null
            && ! $exception instanceof HttpExceptionInterface);
    }

    /**
     * Solo lo propio: archivos del mismo sitio, y scripts y estilos escritos en la página solo con
     * la marca de esta respuesta. Sin plugins, sin cambiar la dirección base de los enlaces, sin
     * formularios hacia otro sitio y sin dejarse mostrar dentro de un marco.
     */
    private function contentPolicy(string $nonce): string
    {
        return implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'nonce-{$nonce}'",
            "style-src 'self' 'nonce-{$nonce}'",
            "object-src 'none'",
            "base-uri 'none'",
            "form-action 'self'",
            "frame-ancestors 'none'",
        ]);
    }
}
