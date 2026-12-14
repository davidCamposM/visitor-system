<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;

/**
 * Quién puede administrar las cuentas de usuario (RF-02).
 *
 * Laravel la asocia sola al modelo User por su nombre (UserPolicy → User). Cada acción
 * sobre las cuentas tendrá aquí su método; por ahora solo existe la de entrar al listado.
 */
class UserPolicy
{
    /**
     * Ver las cuentas del sistema: solo el administrador.
     */
    public function viewAny(User $user): bool
    {
        return $user->role === Role::Admin;
    }
}
