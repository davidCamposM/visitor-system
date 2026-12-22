<?php

namespace App\Actions;

use App\Models\User;
use SensitiveParameter;

/**
 * Pone una contraseña nueva a una cuenta: la propia, o la de quien olvidó la suya (RF-02). Se guarda
 * cifrada (cast "hashed").
 *
 * Las sesiones abiertas de esa cuenta en otros equipos se cierran en su siguiente visita
 * (AuthenticateSession).
 */
class SetPassword
{
    public function handle(User $account, #[SensitiveParameter] string $password): void
    {
        $account->password = $password;
        $account->save();
    }
}
