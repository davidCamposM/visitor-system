<?php

namespace App\Actions;

use App\Domain\OutdatedVisit;
use App\Domain\VisitBeingEdited;
use App\Domain\VisitData;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitType;
use Illuminate\Support\Facades\DB;

/**
 * Guarda los cambios de una visita (RF-06) y termina el turno de quien la editaba. Sus datos y sus tipos
 * (RF-08) cambian juntos en una transacción; si algo falla, no queda nada a medias.
 *
 * Quien la registró no cambia nunca, y la persona responsable tampoco al editar: solo con ReassignVisit.
 */
class UpdateVisit
{
    /**
     * @param  int  $version  la que tenía la visita al abrir el formulario
     *
     * @throws VisitBeingEdited si otra persona la está editando
     * @throws OutdatedVisit si cambió después de abrir el formulario
     */
    public function handle(User $editor, Visit $visit, VisitData $data, int $version): Visit
    {
        return DB::transaction(function () use ($editor, $visit, $data, $version) {
            $visit = $visit->reserveFor($editor);

            // Si ya está guardado lo mismo (doble clic, o nada que cambiar), no hay nada que hacer ni que avisar.
            if ($visit->differencesFrom($data) !== []) {
                if ($visit->version !== $version) {
                    throw new OutdatedVisit;
                }

                $visit->fillFrom($data)->markAsEditedBy($editor)->save();
                $visit->types()->sync(VisitType::idsOf($data->types));
            }

            $visit->editTurn()->delete();

            return $visit;
        });
    }
}
