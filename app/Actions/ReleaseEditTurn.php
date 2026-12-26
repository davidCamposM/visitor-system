<?php

namespace App\Actions;

use App\Models\User;
use App\Models\Visit;

/**
 * Suelta el turno al salir del formulario sin guardar (RF-06), para que la visita quede libre en el momento.
 *
 * Solo si sigue siendo de ese formulario: al recargar la página, este aviso puede llegar después de que la
 * nueva ya tomó el turno.
 */
class ReleaseEditTurn
{
    public function handle(User $user, Visit $visit, string $formKey): void
    {
        $visit->editTurn()->whereBelongsTo($user)->where('form_key', $formKey)->delete();
    }
}
