<?php

namespace App\Http\Auth;

use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Str;

/**
 * Los intentos de entrar, contra quien prueba contraseñas (RNF-01). Se cuentan por cuenta, vengan de donde
 * vengan, y la espera crece si se insiste. Nunca es para siempre: el correo de un docente es fácil de
 * conseguir, y cualquiera podría dejarlo fuera a propósito.
 */
class LoginAttempts
{
    private const MINUTE = 60;

    private const HOUR = 60 * self::MINUTE;

    private const DAY = 24 * self::HOUR;

    public function __construct(private readonly Repository $cache, private readonly KnownBrowser $browser) {}

    /**
     * Un navegador donde esa persona ya entró lleva su propia cuenta de intentos. Los demás comparten la de la
     * cuenta y, además, la de su dirección: así no se prueba la misma contraseña en muchas cuentas.
     */
    public function limitsFor(LoginRequest $request): LoginLimits
    {
        $email = $request->string('email')->toString();
        $account = User::firstWhere('email', $email);
        $browser = $account === null ? null : $this->browser->idFor($request, $account);

        if ($browser !== null) {
            return new LoginLimits($this->accountLimits("browser:{$browser}"));
        }

        return new LoginLimits(
            $this->accountLimits($account === null ? 'email:'.$this->sameEmail($email) : "account:{$account->id}"),
            new AttemptLimit($this->cache, "login:address:{$request->ip()}", max: 30, period: 10 * self::MINUTE),
        );
    }

    /**
     * Termina la espera de una cuenta: la administración le dio una contraseña nueva. Sus navegadores conocidos
     * dejan de serlo con ese cambio, así que tampoco siguen esperando.
     */
    public function forgetAccount(User $account): void
    {
        foreach ($this->accountLimits("account:{$account->id}") as $limit) {
            $limit->forget();
        }
    }

    /**
     * 5 intentos y un minuto de espera; 15 en una hora, hasta que se complete la hora; 50 en un día, hasta que
     * se complete el día.
     *
     * @return non-empty-list<AttemptLimit>
     */
    private function accountLimits(string $owner): array
    {
        return [
            new AttemptLimit($this->cache, "login:{$owner}:5", max: 5, period: self::HOUR, pause: self::MINUTE),
            new AttemptLimit($this->cache, "login:{$owner}:15", max: 15, period: self::HOUR),
            new AttemptLimit($this->cache, "login:{$owner}:50", max: 50, period: self::DAY),
        ];
    }

    /**
     * Un correo sin cuenta también se limita, para no revelar cuáles existen. La base de datos no distingue
     * mayúsculas, tildes, letras de otro ancho ni marcas invisibles; aquí tampoco. Se guarda resumido: el
     * correo puede ser más largo que la clave de la caché, y alguien pudo escribir ahí su contraseña.
     */
    private function sameEmail(string $email): string
    {
        return hash('sha256', Str::lower(Str::transliterate((string) preg_replace('/[\p{M}\p{Cf}]/u', '', $email))));
    }
}
