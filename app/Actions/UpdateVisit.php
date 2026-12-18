<?php

namespace App\Actions;

use App\Models\Visit;
use App\Models\VisitType;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Guarda los cambios de una visita (RF-06): sus datos y sus tipos (RF-08) cambian juntos en una
 * transacción; si algo falla, no queda nada a medias.
 *
 * Recibe los datos ya validados por UpdateVisitRequest. Quien la registró nunca cambia, y el
 * responsable tampoco al editar: solo el administrador lo reasigna (módulo 6).
 */
class UpdateVisit
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(Visit $visit, array $data): Visit
    {
        return DB::transaction(function () use ($visit, $data) {
            $visit->fill(Arr::except($data, ['types', 'responsible_id']));
            // Sin Postgrado, la validación descarta el programa: se borra el que tenía (RF-08).
            $visit->postgraduate_program = $data['postgraduate_program'] ?? null;
            // Sin "Otro", la validación descarta el cargo escrito: se borra el que tenía.
            $visit->visitor_position_other = $data['visitor_position_other'] ?? null;
            $visit->save();

            // Los tipos llegan por su código (estable), no por su id.
            $visit->types()->sync(VisitType::query()->whereIn('code', $data['types'])->pluck('id'));

            return $visit;
        });
    }
}
