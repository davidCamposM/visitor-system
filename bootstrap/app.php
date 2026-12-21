<?php

use App\Http\Middleware\AddSecurityHeaders;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\RedirectToHttps;
use Illuminate\Auth\AuthenticationException;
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

        // En el servidor (APP_URL con https): un pedido por http va a la misma página con https,
        // antes de abrir la sesión (paso 9.2). Va después de las cabeceras para que la
        // redirección también las lleve.
        $middleware->append(RedirectToHttps::class);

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

        // La sesión venció (dos horas sin usar el sistema) y la persona envió un formulario: como
        // a cualquiera sin sesión, Laravel la lleva a la entrada y, al volver a ingresar, a la
        // página donde estaba. Aquí además se le dice por qué y que lo enviado no se guardó
        // (paso 8.5). Abrir una página sin sesión lleva a la entrada sin mensaje.
        $exceptions->render(function (AuthenticationException $exception, Request $request) {
            if ($request->isMethodSafe() || $request->expectsJson()) {
                return null;
            }

            return redirect()->guest(route('login'))->with('status', $request->routeIs('logout')
                ? 'Tu sesión ya se había cerrado por inactividad.'
                : 'Tu sesión se cerró por inactividad y lo que enviaste no se guardó. Vuelve a ingresar para hacerlo de nuevo.');
        });
    })->create();
