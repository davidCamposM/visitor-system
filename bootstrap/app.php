<?php

use App\Domain\VisitBeingEdited;
use App\Http\Middleware\AddSecurityHeaders;
use App\Http\Middleware\EnsureReadableText;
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
        // Sin la página de estado de Laravel (/up): carga código de otro sitio y nadie la consulta.
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // En todas las respuestas, también las de error.
        $middleware->append(AddSecurityHeaders::class);

        // Antes de abrir la sesión, y después de las cabeceras para que la redirección también las lleve.
        $middleware->append(RedirectToHttps::class);

        // Después de que Laravel quita los espacios de los extremos, para que revise todo lo que queda.
        $middleware->append(EnsureReadableText::class);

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

        // Otra persona está editando la visita: se vuelve al detalle, que dice quién y desde cuándo. Es parte
        // del uso normal, así que no va al registro de errores.
        $exceptions->dontReport(VisitBeingEdited::class);
        $exceptions->render(fn (VisitBeingEdited $busy, Request $request) => redirect()
            ->route('visits.show', $request->route('visit'))
            ->with($request->isMethodSafe() ? [] : ['notDone' => "No se hizo el cambio. {$busy->getMessage()}"]));

        // La sesión venció (dos horas sin usar el sistema) y la persona envió un formulario: como a
        // cualquiera sin sesión, Laravel la lleva a la entrada y, al volver a ingresar, a la página donde
        // estaba. Aquí además se le dice por qué y que lo enviado no se guardó. Abrir una página sin sesión
        // lleva a la entrada sin mensaje.
        $exceptions->render(function (AuthenticationException $exception, Request $request) {
            if ($request->isMethodSafe() || $request->expectsJson()) {
                return null;
            }

            return redirect()->guest(route('login'))->with('status', $request->routeIs('logout')
                ? 'Tu sesión ya se había cerrado por inactividad.'
                : 'Tu sesión se cerró por inactividad y lo que enviaste no se guardó. Vuelve a ingresar para hacerlo de nuevo.');
        });
    })->create();
