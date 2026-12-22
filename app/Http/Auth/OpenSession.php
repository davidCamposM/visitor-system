<?php

namespace App\Http\Auth;

use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Container\Attributes\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Entrar al sistema con el correo y la contraseña (RF-01). Es el único lugar donde se abre una sesión.
 */
class OpenSession
{
    public function __construct(
        #[Auth('web')] private readonly SessionGuard $guard,
        private readonly LoginAttempts $attempts,
    ) {}

    /**
     * Solo entran las cuentas activas. Al entrar, Laravel cambia el identificador de la sesión: uno que
     * alguien haya puesto antes no sirve para usar la cuenta (fijación de sesión).
     *
     * @throws ValidationException si no se puede entrar, con el motivo junto al correo
     */
    public function handle(LoginRequest $request): void
    {
        $seconds = $this->attempts->secondsToWait($request);

        if ($seconds !== null) {
            throw $this->rejected('auth.throttle', ['seconds' => $seconds]);
        }

        // Laravel revisa si la cuenta está activa solo cuando la contraseña es correcta: nadie más se
        // entera de que está desactivada.
        $isActive = fn (User $user) => $user->is_active ?: throw $this->rejected('auth.inactive');

        if (! $this->guard->attemptWhen($request->validated(), $isActive)) {
            $this->attempts->addFailure($request);

            // El mismo mensaje si el correo no existe, para no revelar qué cuentas hay.
            throw $this->rejected('auth.failed');
        }

        $this->attempts->forget($request);
    }

    /**
     * @param  array<string, int>  $values
     */
    private function rejected(string $reason, array $values = []): ValidationException
    {
        return ValidationException::withMessages(['email' => __($reason, $values)]);
    }
}
