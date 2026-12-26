<?php

namespace App\Actions;

use App\Models\User;

/**
 * Activa una cuenta (RF-02): puede volver a iniciar sesión, con la contraseña que tenía.
 */
class ActivateAccount
{
    public function handle(User $account): void
    {
        $account->is_active = true;
        $account->save();
    }
}
