<?php

namespace App\Actions;

use App\Domain\VisitBeingEdited;
use App\Models\EditTurn;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Facades\DB;

/**
 * Toma el turno para editar una visita (RF-06), o lo renueva si ya era de la misma persona: entonces sigue
 * contando desde que empezó.
 */
class TakeEditTurn
{
    /**
     * @param  string  $formKey  el formulario abierto (ReleaseEditTurn)
     *
     * @throws VisitBeingEdited si el turno es de otra persona
     */
    public function handle(User $user, Visit $visit, string $formKey): void
    {
        DB::transaction(function () use ($user, $visit, $formKey) {
            $turn = $visit->reserveFor($user)->editTurn ?? new EditTurn;

            $turn->forceFill([
                'visit_id' => $visit->id,
                'user_id' => $user->id,
                'form_key' => $formKey,
                'started_at' => $turn->isOf($user) ? $turn->started_at : now(),
                'expires_at' => now()->addMinutes(EditTurn::MINUTES),
            ])->save();
        });
    }
}
