<?php

namespace App\Actions;

use App\Domain\AccountData;
use App\Models\User;

/**
 * Cambia el nombre, el correo y el rol de una cuenta (RF-02). La contraseña y el estado no: tienen sus
 * propios casos de uso.
 */
class UpdateAccount
{
    public function handle(User $account, AccountData $data): void
    {
        $account->fillFrom($data)->save();
    }
}
