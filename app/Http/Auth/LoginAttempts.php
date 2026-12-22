<?php

namespace App\Http\Auth;

use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Cache\RateLimiter;
use Illuminate\Support\Str;

/**
 * Los intentos fallidos de entrar, contra quien prueba contraseñas (RNF-01). Se cuentan por correo y
 * dirección de internet: tras 5 en un minuto hay que esperar a que ese minuto termine.
 */
class LoginAttempts
{
    private const MAX_FAILURES = 5;

    private const SECONDS = 60;

    public function __construct(private readonly RateLimiter $limiter) {}

    /**
     * Cuánto falta para poder intentar de nuevo, o null si se puede ahora.
     */
    public function secondsToWait(LoginRequest $request): ?int
    {
        $key = $this->key($request);

        return $this->limiter->tooManyAttempts($key, self::MAX_FAILURES) ? $this->limiter->availableIn($key) : null;
    }

    public function addFailure(LoginRequest $request): void
    {
        $this->limiter->hit($this->key($request), self::SECONDS);
    }

    public function forget(LoginRequest $request): void
    {
        $this->limiter->clear($this->key($request));
    }

    /**
     * Sin mayúsculas, tildes ni letras de otro ancho: la base de datos tampoco las distingue en el
     * correo, así que escribirlo de otra forma no da más intentos.
     */
    private function key(LoginRequest $request): string
    {
        return Str::transliterate(Str::lower($request->string('email')).'|'.$request->ip());
    }
}
