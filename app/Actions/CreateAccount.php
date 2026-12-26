<?php

namespace App\Actions;

use App\Domain\AccountData;
use App\Models\User;
use SensitiveParameter;

/**
 * Crea una cuenta activa (RF-02), de cualquier rol. La contraseña se guarda cifrada (cast "hashed").
 *
 * No hay registro público: la crea un administrador, o el primero con `users:create-admin`.
 */
class CreateAccount
{
    public function handle(AccountData $data, #[SensitiveParameter] string $password): User
    {
        $account = (new User)->fillFrom($data);
        $account->password = $password;
        $account->is_active = true;
        $account->save();

        return $account;
    }
}
