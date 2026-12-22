<?php

namespace App\Actions;

use App\Domain\VisitBeingEdited;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Facades\DB;

/**
 * Elimina una visita sin borrarla (RF-06, eliminación recuperable): queda guardada, con quién la
 * eliminó (deleted_by) y cuándo (deleted_at). Las consultas normales ya no la incluyen
 * (SoftDeletes), así que desaparece de los listados, del detalle y de la edición.
 *
 * Laravel marca la fecha con una consulta aparte, que no guarda otros cambios: por eso quién la
 * eliminó se guarda antes, y ambas consultas van juntas en una transacción.
 */
class DeleteVisit
{
    /**
     * @throws VisitBeingEdited si otra persona la está editando
     */
    public function handle(User $deleter, Visit $visit): void
    {
        DB::transaction(function () use ($deleter, $visit) {
            $visit = $visit->reserveFor($deleter);

            $visit->deleted_by = $deleter->id;
            $visit->save();

            $visit->delete();
            $visit->editTurn()->delete();
        });
    }
}
