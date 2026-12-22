<?php

namespace App\Actions;

use App\Domain\VisitData;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitType;
use Illuminate\Support\Facades\DB;

/**
 * Registra una visita (RF-04) a cargo de $responsible. Quien la registra ($author) queda como creador.
 *
 * La visita y sus tipos (RF-08) se guardan juntos en una transacción: si algo falla, no queda nada a
 * medias. Si $author puede asignársela a $responsible (RF-03) lo decide antes VisitPolicy@assign.
 */
class CreateVisit
{
    public function handle(User $author, User $responsible, VisitData $data): Visit
    {
        return DB::transaction(function () use ($author, $responsible, $data) {
            $visit = (new Visit)->fillFrom($data)->assignTo($responsible);
            $visit->created_by = $author->id;
            $visit->save();

            $visit->types()->attach(VisitType::idsOf($data->types));

            return $visit;
        });
    }
}
