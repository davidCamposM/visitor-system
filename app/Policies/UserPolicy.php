<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Quién puede administrar las cuentas de usuario (RF-02).
 *
 * Laravel la asocia sola al modelo User por su nombre (UserPolicy → User). Cada acción
 * sobre las cuentas tiene aquí su método.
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

    /**
     * Crear cuentas: solo el administrador (no hay registro público).
     */
    public function create(User $user): bool
    {
        return $user->role === Role::Admin;
    }

    /**
     * Editar nombre, correo y rol de una cuenta: solo el administrador. Que no cambie
     * su propio rol lo controla la validación (UpdateUserRequest).
     */
    public function update(User $user, User $account): bool
    {
        return $user->role === Role::Admin;
    }

    /**
     * Desactivar una cuenta: solo el administrador, y nunca la suya. Se quedaría fuera
     * del sistema y, si es el único administrador, nadie podría volver a administrarlo.
     * El mensaje se muestra en la página 403.
     */
    public function deactivate(User $user, User $account): Response
    {
        if ($user->role !== Role::Admin) {
            return Response::deny();
        }

        return $user->is($account)
            ? Response::deny('No puedes desactivar tu propia cuenta.')
            : Response::allow();
    }

    /**
     * Poner una contraseña nueva a una cuenta (la persona la olvidó): solo el
     * administrador, y no para la suya. Para la propia está "Mi contraseña", que pide
     * la actual: así quien encuentre la sesión abierta no puede cambiarla sin saberla.
     */
    public function resetPassword(User $user, User $account): Response
    {
        if ($user->role !== Role::Admin) {
            return Response::deny();
        }

        return $user->is($account)
            ? Response::deny('Para tu propia cuenta usa «Mi contraseña».')
            : Response::allow();
    }

    /**
     * Volver a activar una cuenta: solo el administrador.
     */
    public function activate(User $user, User $account): Response
    {
        return $user->role === Role::Admin ? Response::allow() : Response::deny();
    }
}
