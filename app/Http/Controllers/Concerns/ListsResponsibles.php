<?php

namespace App\Http\Controllers\Concerns;

use App\Models\User;
use App\Models\Visit;
use Illuminate\Database\Eloquent\Collection;

/**
 * A quién se puede elegir como responsable de una visita (RF-03), al registrarla y al reasignarla.
 */
trait ListsResponsibles
{
    /**
     * Las cuentas que $user puede elegir, por nombre. Lo decide VisitPolicy@assign: la regla está solo
     * ahí. Pedir las activas evita cargar cuentas que assign() descartaría.
     *
     * @return Collection<int, User>
     */
    private function responsiblesFor(User $user): Collection
    {
        return User::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->filter(fn (User $candidate) => $user->can('assign', [Visit::class, $candidate]))
            ->values();
    }
}
