<?php

namespace App\Actions;

use App\Domain\VisitData;
use App\Models\Visit;
use App\Models\VisitType;
use Illuminate\Support\Facades\DB;

/**
 * Guarda los cambios de una visita (RF-06): sus datos y sus tipos (RF-08) cambian juntos en una
 * transacción; si algo falla, no queda nada a medias.
 *
 * Quien la registró no cambia nunca, y la persona responsable tampoco al editar: solo con ReassignVisit.
 */
class UpdateVisit
{
    public function handle(Visit $visit, VisitData $data): Visit
    {
        return DB::transaction(function () use ($visit, $data) {
            $visit->fillFrom($data)->save();
            $visit->types()->sync(VisitType::idsOf($data->types));

            return $visit;
        });
    }
}
