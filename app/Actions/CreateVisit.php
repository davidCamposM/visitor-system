<?php

namespace App\Actions;

use App\Models\User;
use App\Models\Visit;
use App\Models\VisitType;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Registra una visita (RF-04): la visita y sus tipos (RF-08) se guardan juntos en una
 * transacción; si algo falla, no queda nada a medias.
 *
 * Recibe los datos ya validados por StoreVisitRequest, que también revisó que el responsable
 * esté permitido (RF-03). Quien registra queda como creador: ese dato no viene del formulario.
 */
class CreateVisit
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(User $author, array $data): Visit
    {
        return DB::transaction(function () use ($author, $data) {
            // Solo los campos de Visit::$fillable: created_by o deleted_by en los datos se ignoran.
            $visit = new Visit(Arr::except($data, 'types'));
            $visit->created_by = $author->id;
            $visit->save();

            // Los tipos llegan por su código (estable), no por su id.
            $visit->types()->attach(
                VisitType::query()->whereIn('code', $data['types'])->pluck('id')
            );

            return $visit;
        });
    }
}
