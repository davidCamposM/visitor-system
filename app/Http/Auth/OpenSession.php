<?php

namespace App\Http\Auth;

use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Container\Attributes\Auth;
use Illuminate\Log\LogManager;
use Illuminate\Validation\ValidationException;

/**
 * Entrar al sistema con el correo y la contraseña (RF-01). Es el único lugar donde se abre una sesión.
 */
class OpenSession
{
    /**
     * Desde cuántos intentos se avisa que quedan pocos. Antes no: un error al escribir es normal.
     */
    private const FEW_LEFT = 2;

    public function __construct(
        #[Auth('web')] private readonly SessionGuard $guard,
        private readonly LoginAttempts $attempts,
        private readonly KnownBrowser $browser,
        private readonly LogManager $log,
    ) {}

    /**
     * Solo entran las cuentas activas. Al entrar, Laravel cambia el identificador de la sesión: uno que
     * alguien haya puesto antes no sirve para usar la cuenta (fijación de sesión).
     *
     * El intento se anota antes de revisar la contraseña: si no, muchos en el mismo instante pasarían todos.
     *
     * @throws ValidationException si no se puede entrar, con el motivo junto al correo
     */
    public function handle(LoginRequest $request): void
    {
        $limits = $this->attempts->limitsFor($request);
        $left = $limits->take();

        if ($left === null) {
            throw $this->mustWait($limits);
        }

        // Laravel llama a esta función solo si la contraseña es correcta: nadie más se entera de que la
        // cuenta está desactivada.
        $isActive = function (User $user) use ($limits): bool {
            $limits->forget();

            return $user->is_active ?: throw $this->rejected(__('auth.inactive'));
        };

        if (! $this->guard->attemptWhen($request->validated(), $isActive)) {
            if ($left === 0) {
                $this->logWait($request, $limits);

                throw $this->mustWait($limits);
            }

            // El mismo mensaje si el correo no existe, para no revelar qué cuentas hay.
            throw $this->rejected(__('auth.failed').($left <= self::FEW_LEFT ? ' '.trans_choice('auth.attempts_left', $left) : ''));
        }

        $this->browser->remember($request, $this->guard->user());
    }

    private function mustWait(LoginLimits $limits): ValidationException
    {
        $wait = $this->inWords($limits->secondsToWait());

        return $this->rejected(__($limits->waitsForAddress() ? 'auth.throttle_address' : 'auth.throttle', ['wait' => $wait]));
    }

    /**
     * Sin el correo escrito: alguien pudo poner ahí su contraseña.
     */
    private function logWait(LoginRequest $request, LoginLimits $limits): void
    {
        $this->log->warning('Ingreso en espera por intentos fallidos.', [
            'account' => User::firstWhere('email', $request->validated('email'))?->id,
            'address' => $request->ip(),
            'known_browser' => $limits->isKnownBrowser(),
            'seconds' => $limits->secondsToWait(),
        ]);
    }

    /**
     * Siempre hacia arriba: al volver a la hora que dice, ya se puede entrar.
     */
    private function inWords(int $seconds): string
    {
        return match (true) {
            $seconds < 60 => trans_choice('auth.wait.seconds', $seconds),
            $seconds <= 59 * 60 => trans_choice('auth.wait.minutes', (int) ceil($seconds / 60)),
            default => trans_choice('auth.wait.hours', (int) ceil($seconds / 3600)),
        };
    }

    private function rejected(string $reason): ValidationException
    {
        return ValidationException::withMessages(['email' => $reason]);
    }
}
