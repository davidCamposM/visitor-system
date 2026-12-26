<?php

namespace App\Actions;

use App\Domain\BrokenRule;
use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Desactiva una cuenta (RF-02): no puede iniciar sesión y, si tiene una abierta, se cierra en su
 * siguiente visita (EnsureUserIsActive). No se borra nada.
 *
 * Siempre queda al menos un administrador activo: sin él, nadie podría volver a administrar el sistema.
 */
class DeactivateAccount
{
    public function handle(User $account): void
    {
        DB::transaction(function () use ($account) {
            if ($account->role === Role::Admin) {
                $this->ensureAnotherAdminStaysActive($account);
            }

            $account->is_active = false;
            $account->save();
        });
    }

    /**
     * lockForUpdate: si dos administradores se desactivan entre sí en el mismo momento, la segunda
     * petición espera a que termine la primera y lee lo que esta dejó. Se bloquean todos los activos,
     * también el que se desactiva, para que ambas peticiones esperen por lo mismo.
     */
    private function ensureAnotherAdminStaysActive(User $account): void
    {
        $activeAdmins = User::query()
            ->where('role', Role::Admin)
            ->where('is_active', true)
            ->lockForUpdate()
            ->pluck('id');

        if ($activeAdmins->diff([$account->id])->isEmpty()) {
            throw new BrokenRule('Siempre queda al menos un administrador activo.');
        }
    }
}
