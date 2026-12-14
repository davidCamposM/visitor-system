<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Datos del formulario de inicio de sesión y el intento de autenticación.
 */
class LoginRequest extends FormRequest
{
    /**
     * Intentos fallidos permitidos por minuto para un mismo correo desde una misma IP.
     */
    private const MAX_ATTEMPTS = 5;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * Intenta iniciar sesión con el correo y la contraseña. Solo entran las cuentas
     * activas. Tras 5 intentos fallidos bloquea el acceso durante un minuto
     * (protección contra fuerza bruta, RNF-01).
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        // attemptWhen funciona como attempt, pero antes de entrar ejecuta la
        // comprobación extra que le pasamos: que la cuenta esté activa.
        if (! Auth::attemptWhen($this->only('email', 'password'), $this->ensureIsActive(...))) {
            RateLimiter::hit($this->throttleKey());

            // El mismo mensaje para correo inexistente o contraseña incorrecta,
            // para no revelar qué cuentas existen.
            throw ValidationException::withMessages([
                'email' => __('auth.failed'),
            ]);
        }

        RateLimiter::clear($this->throttleKey());
    }

    /**
     * Comprobación extra antes de entrar. Laravel la ejecuta solo si la contraseña
     * es correcta, así que únicamente quien la conoce se entera de que la cuenta
     * está desactivada.
     *
     * @throws ValidationException
     */
    private function ensureIsActive(User $user): bool
    {
        if (! $user->is_active) {
            throw ValidationException::withMessages([
                'email' => __('auth.inactive'),
            ]);
        }

        return true;
    }

    /**
     * Detiene el intento si ya se alcanzó el máximo de intentos fallidos.
     *
     * @throws ValidationException
     */
    private function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), self::MAX_ATTEMPTS)) {
            return;
        }

        event(new Lockout($this));

        throw ValidationException::withMessages([
            'email' => __('auth.throttle', [
                'seconds' => RateLimiter::availableIn($this->throttleKey()),
            ]),
        ]);
    }

    /**
     * Clave del contador de intentos: correo en minúsculas + IP.
     */
    private function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('email')).'|'.$this->ip());
    }
}
