<?php

namespace Tests\Support;

use App\Enums\Role;
use App\Models\User;
use App\Models\Visit;

/**
 * Las cuentas con más visitas del volumen de prueba (VolumeSeeder): el peor caso al medir el rendimiento.
 */
trait FindsBusiestAccounts
{
    private function busiest(Role $role): User
    {
        $id = Visit::query()
            ->whereRelation('responsible', 'role', $role)
            ->groupBy('responsible_id')
            ->orderByRaw('count(*) desc')
            ->value('responsible_id');

        return User::findOrFail($id);
    }
}
