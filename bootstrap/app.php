<?php

use App\Http\Middleware\AddSecurityHeaders;
use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        // Sin la página de estado de Laravel (/up): cargaba código de otro sitio y el servidor no
        // tiene un monitoreo que la consulte (revisión de seguridad, paso 8.4).
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // En todas las respuestas, también las de error: cabeceras de seguridad (RNF-01, paso 8.4).
        $middleware->append(AddSecurityHeaders::class);

        // En todas las páginas: una cuenta desactivada pierde su sesión abierta.
        $middleware->web(append: [
            EnsureUserIsActive::class,
        ]);

        // Si la contraseña de una cuenta cambia, sus sesiones abiertas en otros equipos
        // se cierran en su siguiente visita; la de quien hizo el cambio sigue abierta.
        $middleware->authenticateSessions();
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
